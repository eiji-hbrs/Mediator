<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Product;

/** Ligne de panier calculée (jamais persistée) : montants en centimes. */
final readonly class CartLine
{
    public int $totalInCents;

    /** Quantité maximale commandable pour cette ligne (stock et plafond par ligne). */
    public int $maxQuantity;

    public function __construct(
        public Product $product,
        public int $quantity,
        int $maxQuantity,
    ) {
        $this->totalInCents = $product->getPriceInCents() * $quantity;
        $this->maxQuantity = $maxQuantity;
    }
}
