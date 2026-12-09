<?php

declare(strict_types=1);

namespace App\Message;

/** Email de confirmation ; dispatché avec DispatchAfterCurrentBusStamp, donc envoyé après le commit du paiement. */
final readonly class SendOrderConfirmation
{
    public function __construct(public string $orderId)
    {
    }
}
