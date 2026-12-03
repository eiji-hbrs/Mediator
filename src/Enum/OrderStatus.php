<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Places du workflow « order_process ». Les valeurs correspondent exactement
 * aux noms de places déclarés dans la configuration du workflow.
 */
enum OrderStatus: string
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Cart => 'Panier',
            self::PendingPayment => 'En attente de paiement',
            self::Paid => 'Payée',
            self::Shipped => 'Expédiée',
            self::Cancelled => 'Annulée',
            self::Refunded => 'Remboursée',
        };
    }

    /** Un statut final n'admet plus aucune transition du parcours normal. */
    public function isFinal(): bool
    {
        return match ($this) {
            self::Cancelled, self::Refunded => true,
            default => false,
        };
    }
}
