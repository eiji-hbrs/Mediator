<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Exception\InsufficientStockException;
use App\Message\CancelOrder;
use App\Message\PayOrder;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\DelayedMessageHandlingException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;

/**
 * Applique le résultat d'un paiement à une commande, quelle que soit la passerelle.
 * Toute transition passe par le workflow « order_process » (via les messages PayOrder / CancelOrder,
 * exécutés dans une transaction par le middleware doctrine_transaction du bus).
 */
final class PaymentProcessor
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly ManagerRegistry $managerRegistry,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function process(Order $order, PaymentResult $result): PaymentFeedback
    {
        $orderId = $order->getId()->toRfc4122();

        return match ($result->outcome) {
            PaymentOutcome::Failed => $this->decline($order, $result),
            PaymentOutcome::Abandoned => $this->abandon($orderId),
            PaymentOutcome::Succeeded => $this->pay($orderId, $result),
        };
    }

    private function decline(Order $order, PaymentResult $result): PaymentFeedback
    {
        // Pas de transition : la commande reste « pending_payment » (ADR 0003 D1).
        $this->logger->info('Paiement refusé.', ['reference' => $order->getReference(), 'provider' => $result->provider]);

        return PaymentFeedback::Declined;
    }

    private function abandon(string $orderId): PaymentFeedback
    {
        try {
            $this->messageBus->dispatch(new CancelOrder($orderId));
        } catch (\Throwable $e) {
            return $this->recoverFromConflict($e, PaymentFeedback::AbandonTemporaryFailure);
        }

        return PaymentFeedback::Abandoned;
    }

    private function pay(string $orderId, PaymentResult $result): PaymentFeedback
    {
        try {
            $this->messageBus->dispatch(new PayOrder($orderId, $result->provider, $result->reference));
        } catch (DelayedMessageHandlingException $e) {
            // Le paiement est validé (commit fait) : seule la mise en file de l'email a échoué (transport
            // indisponible). L'envoi lui-même est asynchrone et réessayé par le worker, il ne passe plus ici.
            $this->logger->error('Paiement validé, mais la confirmation par email n\'a pas pu être mise en file.', [
                'order' => $orderId,
                'erreur' => $e->getMessage(),
            ]);

            return PaymentFeedback::Paid;
        } catch (\Throwable $e) {
            foreach ($this->causes($e) as $cause) {
                if ($cause instanceof InsufficientStockException) {
                    return $this->cancelAfterStockShortage($orderId, $cause);
                }
            }

            return $this->recoverFromConflict($e);
        }

        return PaymentFeedback::Paid;
    }

    /** Rupture de stock : la transaction est annulée ; la commande est annulée dans une nouvelle transaction. */
    private function cancelAfterStockShortage(string $orderId, InsufficientStockException $cause): PaymentFeedback
    {
        // L'EntityManager est peut-être fermé et la commande modifiée en mémoire : on repart d'un état propre.
        $this->managerRegistry->resetManager();

        try {
            $this->messageBus->dispatch(new CancelOrder($orderId));
        } catch (\Throwable $e) {
            // Commande payée ou annulée entre-temps par une autre requête : on ne l'annule pas.
            return $this->recoverFromConflict($e);
        }

        $this->logger->warning('Rupture de stock au paiement : commande annulée.', ['order' => $orderId, 'message' => $cause->getMessage()]);

        return PaymentFeedback::OutOfStock;
    }

    /** Verrou optimiste, transition devenue impossible (double clic) ou interblocage : pas d'erreur 500. */
    private function recoverFromConflict(\Throwable $e, PaymentFeedback $onLockFailure = PaymentFeedback::TemporaryFailure): PaymentFeedback
    {
        foreach ($this->causes($e) as $cause) {
            if ($cause instanceof OptimisticLockException || $cause instanceof NotEnabledTransitionException) {
                $this->logger->notice('Paiement concurrent ignoré.', ['exception' => $cause]);
                $this->managerRegistry->resetManager();

                return PaymentFeedback::AlreadyProcessed;
            }

            if ($cause instanceof DeadlockException || $cause instanceof LockWaitTimeoutException) {
                // Transaction annulée par la base : rien n'a été débité, le client peut réessayer.
                $this->logger->warning('Paiement interrompu par un verrou de base de données.', ['exception' => $cause]);
                $this->managerRegistry->resetManager();

                return $onLockFailure;
            }
        }

        throw $e;
    }

    /** @return list<\Throwable> */
    private function causes(\Throwable $e): array
    {
        return $e instanceof HandlerFailedException ? array_values($e->getWrappedExceptions()) : [$e];
    }
}
