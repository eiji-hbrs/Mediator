<?php

declare(strict_types=1);

namespace App\Message;

/** Expédition d'une commande payée (transition « ship »), depuis le back-office. */
final readonly class ShipOrder
{
    public function __construct(public string $orderId)
    {
    }
}
