<?php

declare(strict_types=1);

namespace App\Message;

/** Commande de paiement : applique la transition « pay » dans une transaction (middleware doctrine_transaction). */
final readonly class PayOrder
{
    public function __construct(
        public string $orderId,
        public string $provider,
        public string $paymentReference,
    ) {
    }
}
