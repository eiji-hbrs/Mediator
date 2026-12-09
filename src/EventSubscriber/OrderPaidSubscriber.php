<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Message\SendOrderConfirmation;
use App\Service\StockManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Effets du paiement, sur « workflow.order_process.completed.pay » (CLAUDE.md §4.3, ADR 0003 D7).
 *
 * S'exécute pendant la transaction du paiement : une rupture de stock lève InsufficientStockException
 * et annule la transition. L'email n'est pas envoyé ici mais dispatché « après le bus courant » :
 * il ne part qu'après le commit, et jamais si la transaction est annulée.
 */
final class OrderPaidSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly StockManager $stockManager,
        private readonly MessageBusInterface $messageBus,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.completed.pay' => 'onOrderPaid'];
    }

    public function onOrderPaid(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        // Hors transaction, le stock serait décrémenté en autocommit et l'email partirait avant le commit.
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('La transition « pay » doit être appliquée via PayOrder (transaction requise).');
        }

        $this->stockManager->decrementFor($order);
        $order->markAsPaid();

        $this->messageBus->dispatch(new Envelope(
            new SendOrderConfirmation($order->getId()->toRfc4122()),
            [new DispatchAfterCurrentBusStamp()],
        ));
    }
}
