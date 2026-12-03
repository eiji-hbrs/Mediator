<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Product;

/** Une page de résultats du catalogue. */
final readonly class ProductPage
{
    /**
     * @param list<Product> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $pages,
        public int $total,
    ) {
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pages;
    }
}
