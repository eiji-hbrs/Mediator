<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Places du workflow « order_process ». Les valeurs correspondent exactement
 * aux noms de places déclarés dans la configuration du workflow.
 */
enum OrderStatus: string implements TranslatableInterface
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /** Libellé traduit dans la langue courante (clé « enum.order_status.<valeur> », ADR 0005 D14). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.order_status.'.$this->value, [], null, $locale);
    }

    /** Libellé français : conservé pour le back-office, les validations de saisie admin et l'objet de l'email de contact. */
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
