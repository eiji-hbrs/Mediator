<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Exception métier dont le message est destiné à l'internaute : en plus du message technique (français,
 * pour les journaux), elle porte une clé de traduction et ses paramètres, traduits à l'affichage
 * dans la langue de la requête (ADR 0005 D14).
 */
interface TranslatableExceptionInterface extends \Throwable
{
    public function getTranslatableMessage(): TranslatableMessage;
}
