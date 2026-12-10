<?php

declare(strict_types=1);

namespace App\Exception;

/** Un compte existe déjà avec cet email (contrainte unique violée à l'enregistrement, inscriptions simultanées). */
final class EmailAlreadyUsedException extends \DomainException
{
    public const MESSAGE = 'Un compte existe déjà avec cet email.';

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(self::MESSAGE, 0, $previous);
    }
}
