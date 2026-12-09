<?php

declare(strict_types=1);

namespace App\Payment;

/** Issue d'une tentative de paiement, indépendante de la passerelle (factice ou Stripe via webhook). */
enum PaymentOutcome: string
{
    case Succeeded = 'success';
    case Failed = 'failure';
    case Abandoned = 'abandon';
}
