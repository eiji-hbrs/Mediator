<?php

declare(strict_types=1);

namespace App\Exception;

/** Création de commande refusée ; le message est destiné à l'internaute (français). */
final class OrderPlacementException extends \DomainException implements TranslatableExceptionInterface
{
    use TranslatableExceptionTrait;
}
