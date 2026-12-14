<?php

declare(strict_types=1);

namespace App\Exception;

/** Opération de panier refusée ; le message est destiné à l'internaute (français). */
final class CartException extends \DomainException implements TranslatableExceptionInterface
{
    use TranslatableExceptionTrait;
}
