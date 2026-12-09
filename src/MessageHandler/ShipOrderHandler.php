<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ShipOrder;
use App\Repository\OrderRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

/** Expédition d'une commande payée. Le commit (flush + verrou optimiste) est assuré par le middleware doctrine_transaction. */
#[AsMessageHandler]
final class ShipOrderHandler
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly WorkflowInterface $orderProcessStateMachine,
    ) {
    }

    public function __invoke(ShipOrder $message): void
    {
        $order = $this->orders->find(Uuid::fromString($message->orderId))
            ?? throw new \LogicException('Commande introuvable.');

        $this->orderProcessStateMachine->apply($order, 'ship');
    }
}
