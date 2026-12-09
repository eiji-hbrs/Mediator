<?php

declare(strict_types=1);

namespace App\Exception;

/** Transition de commande refusée par l'administration ; le message est destiné à l'administrateur (français). */
final class OrderTransitionException extends \DomainException
{
}
