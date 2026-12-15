<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Complète la CSP émise par NelmioSecurityBundle (ADR 0005 D1) :
 *  - ajoute `style-src-attr 'unsafe-inline'` (EasyAdmin pose un nonce de style, ce qui neutralise 'unsafe-inline'
 *    de `style-src`, y compris pour les attributs `style=""`) ;
 *  - si CSP_REPORT_ONLY est vrai, transforme l'en-tête bloquant en `Content-Security-Policy-Report-Only`
 *    (recette navigateur : les violations s'affichent dans la console sans rien bloquer).
 *
 * Passer à la CSP bloquante : CSP_REPORT_ONLY=0.
 */
final class CspModeSubscriber implements EventSubscriberInterface
{
    private const ENTETE = 'Content-Security-Policy';
    private const ENTETE_RAPPORT = 'Content-Security-Policy-Report-Only';

    public function __construct(
        #[Autowire('%env(bool:CSP_REPORT_ONLY)%')]
        private readonly bool $rapportSeul,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Après le listener de Nelmio (priorité 0), qui pose l'en-tête.
        return [KernelEvents::RESPONSE => ['onKernelResponse', -10]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $headers = $event->getResponse()->headers;
        $politique = $headers->get(self::ENTETE);
        if (null === $politique || '' === $politique) {
            return;
        }

        $politique .= "; style-src-attr 'unsafe-inline'";

        if ($this->rapportSeul) {
            $headers->remove(self::ENTETE);
            $headers->set(self::ENTETE_RAPPORT, $politique);

            return;
        }

        $headers->set(self::ENTETE, $politique);
    }
}
