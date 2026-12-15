<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\RefundOrder;
use App\Repository\OrderRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

/** Remboursement : aucune remise en stock (décision de l'utilisateur). Le commit (flush + verrou optimiste) est assuré par le middleware doctrine_transaction. */
#[AsMessageHandler]
final class RefundOrderHandler
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly EntityManagerInterface $entityManager,
        private readonly WorkflowInterface $orderProcessStateMachine,
    ) {
    }

    public function __invoke(RefundOrder $message): void
    {
        $order = $this->orders->find(Uuid::fromString($message->orderId))
            ?? throw new \LogicException('Commande introuvable.');

        // Contrôle optimiste : la commande a changé depuis l'affichage de la page d'administration.
        if (null !== $message->expectedVersion) {
            $this->entityManager->lock($order, LockMode::OPTIMISTIC, $message->expectedVersion);
        }

        $this->orderProcessStateMachine->apply($order, 'refund');
    }
}
