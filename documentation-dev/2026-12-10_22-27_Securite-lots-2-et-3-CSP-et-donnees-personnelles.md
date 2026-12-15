# Sécurité avant production — lots 2 (CSP à nonce) et 3 (données personnelles)

- **Date** : 2026-12-10 22:27
- **Branche** : feature/15-securite-prod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| dev-symfony | sonnet (Sonnet 5.5) | lot 2 : CSP à nonce via NelmioSecurityBundle, `CspModeSubscriber` (`CSP_REPORT_ONLY`), nonce sur l'importmap, CSP Report-Only retirée de nginx, tests — 711 tests OK |
| verificateur | haiku (Claude Haiku 5.5) | lot 2 : composer validate/audit, lints, schéma, PHPUnit seul, un seul en-tête CSP par page, nonces cohérents — OK (interrompu par la limite d'usage, repris) |
| dev-symfony | sonnet | lot 3 : `EmailMaskingProcessor` (Monolog), `app:messenger:purge-failed` (7 j) + `App\Schedule` (Scheduler), worker sur `async scheduler_default`, texte de la page contact — 723 tests OK |
| session principale | opus (Claude Opus 5.5) | recréation de nginx et du worker, cache vidé, contrôle des en-têtes et de `debug:scheduler` ; procédure de recette CSP transmise ; mémoire ; fiche |
| verificateur | haiku | lot 3 : lancé en fin de séance — résultat à relire à la reprise |

**Échecs et reprises** : limite d'usage atteinte pendant la vérification du lot 2 ; agent repris après réinitialisation.

## Fichier(s) modifié(s)

- Lot 2 : `composer.json`, `composer.lock`, `symfony.lock`, `config/bundles.php`, `config/reference.php` — modifiés ; `config/packages/nelmio_security.yaml`, `src/EventSubscriber/CspModeSubscriber.php`, `tests/Controller/CspTest.php`, `tests/Architecture/CspTemplatesTest.php` — créés ; `templates/base.html.twig`, `.env`, `.env.dev`, `.env.test`, `docker/nginx/security-headers.conf` — modifiés
- Lot 3 : `src/Log/EmailMaskingProcessor.php`, `src/Service/FailedMessagesPurger.php`, `src/Command/PurgeFailedMessagesCommand.php`, `src/Message/PurgeFailedMessages.php`, `src/MessageHandler/PurgeFailedMessagesHandler.php`, `src/Schedule.php`, `tests/Log/EmailMaskingProcessorTest.php`, `tests/Command/PurgeFailedMessagesCommandTest.php`, `tests/Scheduler/MainScheduleTest.php` — créés ; `config/services.yaml`, `compose.yaml`, `compose.preprod.yaml`, `templates/contact/index.html.twig`, `src/Message/SendContactMessage.php` — modifiés
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- CSP : `script-src 'self' 'nonce-…'` (sans `unsafe-inline`/`unsafe-eval` hors profiler de dev), `frame-ancestors 'none'`, `form-action 'self'`, `object-src 'none'` ; rapport seul en dev (`CSP_REPORT_ONLY=1`), bloquante en test, préprod et prod.
- Emails masqués dans tous les journaux (message, contexte, exceptions ; trace retirée).
- Purge quotidienne des messages `failed` de plus de 7 jours, exécutée par le worker.

## Raison

ADR 0005 lots 2 et 3 (audit 13 CSP, audit 14 I6 et I2, audit 10 B6) ; choix Q2 et Q3 de l'utilisateur.

## Vérification

Lot 2 : `verificateur` **OK** (711 tests, 4225 assertions). Lot 3 : 723 tests verts chez `dev-symfony` ; `verificateur` en cours à la fin de la séance. Recette navigateur de la CSP : en attente.

## Message de commit proposé

```
feat: sécurité lots 2 et 3 (ADR 0005) — CSP à nonce (rapport en dev, bloquante ailleurs), emails masqués dans les journaux, purge planifiée des messages en échec
```
