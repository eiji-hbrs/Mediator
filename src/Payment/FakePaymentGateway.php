<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Passerelle de simulation : renvoie vers la fausse page bancaire (FakePaymentController). */
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public const NAME = 'fake';

    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function start(Order $order): PaymentRedirect
    {
        return new PaymentRedirect($this->urlGenerator->generate('app_fake_payment', [
            'id' => $order->getId()->toRfc4122(),
        ]));
    }

    /** Fabrique le résultat d'un clic sur l'un des boutons de la page factice. */
    public function createResult(PaymentOutcome $outcome): PaymentResult
    {
        return new PaymentResult($outcome, self::NAME, 'FAKE-'.strtoupper(bin2hex(random_bytes(6))));
    }
}
