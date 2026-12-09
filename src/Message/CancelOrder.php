<?php

declare(strict_types=1);

namespace App\Message;

/** Annulation d'une commande en attente de paiement (transition « cancel »). */
final readonly class CancelOrder
{
    public function __construct(public string $orderId)
    {
    }
}
