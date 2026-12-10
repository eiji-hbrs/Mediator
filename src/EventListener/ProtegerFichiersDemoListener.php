<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vich\UploaderBundle\Event\Event;
use Vich\UploaderBundle\Event\Events;

/**
 * Les fichiers de démo (`demo-*`) sont partagés entre plusieurs produits (galeries par sous-type) : on ne les
 * supprime jamais du disque, même quand une image de galerie est retirée, remplacée ou son produit supprimé.
 */
final class ProtegerFichiersDemoListener
{
    #[AsEventListener(event: Events::PRE_REMOVE)]
    public function __invoke(Event $event): void
    {
        $nom = $event->getMapping()->getFileName($event->getObject());

        if (\is_string($nom) && str_starts_with($nom, 'demo-')) {
            $event->cancel();
        }
    }
}
