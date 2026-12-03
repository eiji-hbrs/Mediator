<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\InstrumentFamily;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la liste du catalogue (?famille=...&page=...).
 * Une valeur invalide fait échouer la validation : Symfony répond alors 404.
 */
final readonly class CatalogQuery
{
    public function __construct(
        public ?InstrumentFamily $famille = null,
        #[Assert\Positive]
        public int $page = 1,
    ) {
    }
}
