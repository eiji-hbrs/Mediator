<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Exception\OrderTransitionException;
use App\Message\CancelOrder;
use App\Message\RefundOrder;
use App\Message\ShipOrder;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Workflow\Exception\ExceptionInterface as WorkflowException;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transitions de commande déclenchées depuis le back-office : expédier, annuler, rembourser.
 *
 * Chaque transition est un message du bus « command.bus » (transaction Doctrine) dont le handler
 * applique le workflow « order_process » ; le verrou optimiste (#[ORM\Version] sur Order) protège
 * contre une modification concurrente. « refund » ne remet pas les produits en stock (décision
 * de l'utilisateur). Aucun email n'est envoyé au client pour ces transitions.
 */
final class OrderAdminTransitioner
{
    /** Transitions autorisées depuis l'administration. */
    public const TRANSITIONS = ['ship', 'cancel', 'refund'];

    private const MESSAGES_SUCCES = [
        'ship' => 'La commande %s est marquée comme expédiée.',
        'cancel' => 'La commande %s a été annulée.',
        'refund' => 'La commande %s a été remboursée (les produits ne sont pas remis en stock).',
    ];

    public function __construct(
        private readonly WorkflowInterface $orderProcessStateMachine,
        private readonly MessageBusInterface $messageBus,
    ) {
    }

    public function peutAppliquer(Order $order, string $transition): bool
    {
        return \in_array($transition, self::TRANSITIONS, true)
            && $this->orderProcessStateMachine->can($order, $transition);
    }

    /**
     * @param int $expectedVersion version de la commande vue par l'administrateur (champ caché du formulaire) :
     *                             si la commande a changé depuis, rien n'est appliqué
     *
     * @return string message de succès (avec la référence de la commande)
     *
     * @throws OrderTransitionException transition inconnue, impossible depuis le statut actuel ou conflit de version
     */
    public function appliquer(Order $order, string $transition, int $expectedVersion): string
    {
        if (!\in_array($transition, self::TRANSITIONS, true)) {
            throw new OrderTransitionException('Transition inconnue.');
        }
        // Version vérifiée avant le statut : une page périmée donne le message « modifiée entre-temps ».
        if ($order->getVersion() !== $expectedVersion) {
            throw $this->conflit($order->getReference());
        }
        if (!$this->orderProcessStateMachine->can($order, $transition)) {
            throw new OrderTransitionException(sprintf(
                'La commande %s ne peut pas subir cette action depuis le statut « %s ».',
                $order->getReference(),
                $order->getStatus()->label(),
            ));
        }

        $id = $order->getId()->toRfc4122();
        $reference = $order->getReference();
        $message = match ($transition) {
            'ship' => new ShipOrder($id, $expectedVersion),
            'cancel' => new CancelOrder($id, $expectedVersion),
            'refund' => new RefundOrder($id, $expectedVersion),
        };

        try {
            $this->messageBus->dispatch($message);
        } catch (HandlerFailedException $e) {
            throw $this->traduire($e->getWrappedExceptions(), $reference, $e);
        } catch (OptimisticLockException|WorkflowException|MessengerException $e) {
            throw $this->traduire([$e], $reference, $e);
        }

        return sprintf(self::MESSAGES_SUCCES[$transition], $reference);
    }

    /** @param array<\Throwable> $causes */
    private function traduire(array $causes, string $reference, \Throwable $precedente): OrderTransitionException
    {
        foreach ($causes as $cause) {
            if ($cause instanceof OptimisticLockException) {
                return $this->conflit($reference, $precedente);
            }
        }

        return new OrderTransitionException(sprintf('Action impossible sur la commande %s.', $reference), 0, $precedente);
    }

    private function conflit(string $reference, ?\Throwable $precedente = null): OrderTransitionException
    {
        return new OrderTransitionException(sprintf(
            'La commande %s a été modifiée entre-temps : vérifiez son statut puis réessayez.',
            $reference,
        ), 0, $precedente);
    }
}
