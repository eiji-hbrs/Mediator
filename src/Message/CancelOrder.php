<?php

declare(strict_types=1);

namespace App\Message;

/** Annulation d'une commande en attente de paiement (transition « cancel »). */
final readonly class CancelOrder
{
    /**
     * @param int|null $expectedVersion version de la commande vue par l'administrateur (contrôle optimiste) ;
     *                                  null pour les envois internes (ex. annulation par le paiement), sans contrôle
     */
    public function __construct(public string $orderId, public ?int $expectedVersion = null)
    {
    }
}
