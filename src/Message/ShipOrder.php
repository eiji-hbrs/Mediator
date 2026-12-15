<?php

declare(strict_types=1);

namespace App\Message;

/** Expédition d'une commande payée (transition « ship »), depuis le back-office. */
final readonly class ShipOrder
{
    /**
     * @param int|null $expectedVersion version de la commande vue par l'administrateur (contrôle optimiste) ;
     *                                  null pour les envois internes (ex. annulation par le paiement), sans contrôle
     */
    public function __construct(public string $orderId, public ?int $expectedVersion = null)
    {
    }
}
