<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Accès à une commande : réservé à son propriétaire (l'administrateur passe par EasyAdmin).
 * ORDER_PAY exige en plus que la commande soit « pending_payment ».
 *
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const VIEW = 'ORDER_VIEW';
    public const PAY = 'ORDER_PAY';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::PAY], true) && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$subject->getCustomer()->getId()->equals($user->getId())) {
            return false;
        }

        return self::PAY !== $attribute || OrderStatus::PendingPayment === $subject->getStatus();
    }
}
