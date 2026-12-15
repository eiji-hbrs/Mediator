<?php

declare(strict_types=1);

namespace App\Exception;

/** Rétrogradation refusée : il ne resterait plus aucun administrateur. */
final class LastAdminException extends \DomainException
{
}
