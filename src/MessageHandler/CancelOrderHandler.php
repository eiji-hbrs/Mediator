<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\CancelOrder;
use App\Repository\OrderRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

#[AsMessageHandler]
final class CancelOrderHandler
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly WorkflowInterface $orderProcessStateMachine,
    ) {
    }

    public function __invoke(CancelOrder $message): void
    {
        $order = $this->orders->find(Uuid::fromString($message->orderId))
            ?? throw new \LogicException('Commande introuvable.');

        $this->orderProcessStateMachine->apply($order, 'cancel');
    }
}
