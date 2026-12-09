<?php

declare(strict_types=1);

namespace App\Payment;

/** Destination du client pour payer (page factice, session Stripe Checkout…). */
final readonly class PaymentRedirect
{
    public function __construct(public string $url)
    {
    }
}
