<?php

declare(strict_types=1);

namespace App\Dto;

/** Résultat d'une modification du panier : quantité retenue et indication de plafonnement. */
final readonly class CartChange
{
    public function __construct(
        /** Quantité de la ligne après modification (0 = ligne supprimée). */
        public int $quantity,
        /** Vrai si la quantité demandée a dû être réduite (stock ou plafond par ligne). */
        public bool $capped,
    ) {
    }
}
