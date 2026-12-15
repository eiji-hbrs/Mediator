<?php

declare(strict_types=1);

namespace App\Message;

/** Remboursement d'une commande payée ou expédiée (transition « refund »), sans remise en stock. */
final readonly class RefundOrder
{
    /**
     * @param int|null $expectedVersion version de la commande vue par l'administrateur (contrôle optimiste) ;
     *                                  null pour les envois internes (ex. annulation par le paiement), sans contrôle
     */
    public function __construct(public string $orderId, public ?int $expectedVersion = null)
    {
    }
}
