<?php

declare(strict_types=1);

namespace App\Message;

/** Remboursement d'une commande payée ou expédiée (transition « refund »), sans remise en stock. */
final readonly class RefundOrder
{
    public function __construct(public string $orderId)
    {
    }
}
