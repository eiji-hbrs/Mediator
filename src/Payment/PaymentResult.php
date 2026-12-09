<?php

declare(strict_types=1);

namespace App\Payment;

/** Résultat transmis par une passerelle au PaymentProcessor. */
final readonly class PaymentResult
{
    public function __construct(
        public PaymentOutcome $outcome,
        public string $provider,
        public string $reference,
    ) {
    }
}
