<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Passerelle de paiement (CLAUDE.md §4.4). Les contrôleurs ne connaissent que cette interface :
 * un StripePaymentGateway (mode test, composant Webhook) la remplacera par simple changement d'alias,
 * en transmettant ses résultats au PaymentProcessor.
 */
interface PaymentGatewayInterface
{
    /** Identifiant stocké dans Order::paymentProvider (« fake », « stripe »…). */
    public function getName(): string;

    /** Démarre le paiement d'une commande « pending_payment » et indique où envoyer le client. */
    public function start(Order $order): PaymentRedirect;
}
