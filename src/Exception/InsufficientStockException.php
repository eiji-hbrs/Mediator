<?php

declare(strict_types=1);

namespace App\Exception;

/** Le stock d'un article est insuffisant au moment du paiement (le décrément atomique n'a affecté aucune ligne). */
final class InsufficientStockException extends \RuntimeException implements TranslatableExceptionInterface
{
    use TranslatableExceptionTrait;
}
