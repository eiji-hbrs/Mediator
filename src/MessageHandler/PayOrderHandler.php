<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PayOrder;
use App\Repository\OrderRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique « pay ». Le stock et l'email sont gérés par OrderPaidSubscriber (completed.pay) ;
 * le commit (flush + verrou optimiste) est assuré par le middleware doctrine_transaction.
 */
#[AsMessageHandler]
final class PayOrderHandler
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly WorkflowInterface $orderProcessStateMachine,
    ) {
    }

    public function __invoke(PayOrder $message): void
    {
        $order = $this->orders->find(Uuid::fromString($message->orderId))
            ?? throw new \LogicException('Commande introuvable.');

        $order->recordPayment($message->provider, $message->paymentReference);
        $this->orderProcessStateMachine->apply($order, 'pay');
    }
}
