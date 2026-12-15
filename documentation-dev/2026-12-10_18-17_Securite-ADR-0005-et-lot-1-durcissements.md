# Sécurité avant production — ADR 0005 et lot 1 (durcissements sans schéma)

- **Date** : 2026-12-10 18:17
- **Branche** : feature/15-securite-prod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | ordre des chantiers et questions Q1–Q4 soumis à l'utilisateur ; branche créée à sa demande ; mémoire ; fiche |
| architecte | opus (Opus 5.5) | ADR 0005 « proposée » : état vérifié de chaque point reporté, décisions D1–D15, 7 lots, points rattachés à Stripe, 4 questions — OK |
| dev-symfony | sonnet | lot 1 : déconnexion POST (site + EasyAdmin), version attendue des transitions admin, `app:user:promote`/`demote` + `AdminRoleGuard`, clé de limiteur /64, limiteurs `contact_global` et `checkout`, `.gitignore`, tests — 705 tests OK |
| verificateur | haiku (Claude Haiku 5.5) | lints, schéma, PHPUnit seul, contrôles statiques, `/deconnexion` en GET → 405 — OK |

**Échecs et reprises** : l'écriture de `.claude/MEMORY.md` par `architecte` a été refusée (consigne « n'écrire que l'ADR ») ; ligne ajoutée par la session principale.

## Choix de l'utilisateur

Ordre : sécurité → Stripe → traduction (interface + fiches, URL préfixées). Q1 vérification d'email obligatoire pour commander seulement ; Q2 CSP en rapport puis bloquante ; Q3 purge de `failed` après 7 jours ; Q4 archive Stitch aux URL `googleusercontent` neutralisées (dépôt public).

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0005-securite-avant-production.md` — créé
- Créés : `src/Security/ClientRateLimitKey.php`, `src/Exception/LastAdminException.php`, `src/Service/AdminRoleGuard.php`, `src/Command/UserPromoteCommand.php`, `src/Command/UserDemoteCommand.php`, `templates/admin/layout.html.twig`, `tests/Security/ClientRateLimitKeyTest.php`, `tests/Controller/ContactLimiteurTest.php`, `tests/Controller/CheckoutLimiteTest.php`, `tests/Controller/Admin/{OrderTransitionVersionTest,UserCrudDernierAdminTest,UiKitHorsDebugTest,DeconnexionAdminTest}.php`, `tests/MessageHandler/TransitionsAdminVersionHandlerTest.php`, `tests/Command/{UserPromoteCommandTest,UserDemoteCommandTest}.php`
- Modifiés : `src/Controller/{SecurityController,ContactController,RegistrationController,CheckoutController}.php`, `src/Controller/Admin/{OrderTransitionController,UserCrudController,DashboardController}.php`, `src/Service/OrderAdminTransitioner.php`, `src/Repository/UserRepository.php`, `src/Message/{ShipOrder,CancelOrder,RefundOrder}.php`, `src/MessageHandler/{ShipOrderHandler,CancelOrderHandler,RefundOrderHandler}.php`, `templates/_partials/header.html.twig`, `templates/admin/action/order_transition.html.twig`, `templates/checkout/index.html.twig`, `config/packages/{framework,cache}.yaml`, `.gitignore`, `tests/Controller/SecurityTest.php`, `tests/Controller/Admin/OrderTransitionTest.php`, `.claude/MEMORY.md`

## Résumé des changements

- Déconnexion en POST + CSRF (en-tête bureau/mobile, menu EasyAdmin via layout surchargé) ; GET → 405.
- `expectedVersion` (`?int`) dans `ShipOrder`/`CancelOrder`/`RefundOrder`, obligatoire côté back-office, contrôle optimiste dans le transitioner et les handlers.
- `app:user:promote`/`app:user:demote` (idempotentes) et garde « au moins un admin » (`SELECT … FOR UPDATE`), aussi dans le back-office (422 / 409).
- Clé de limiteur IPv6 /64 ; limiteur global de contact 50/h ; limiteur `checkout` 10/h par utilisateur.
- `.claude/settings.local.json` ignoré.
- Écart à l'ADR : le limiteur de connexion de Symfony 7.4 tronque déjà l'IPv6 au /64 (rien à faire).

## Raison

Points d'audit reportés « avant la production » (audits 7, 11, 12, 13, 14), choix de l'utilisateur.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig` (32), `lint:yaml` (33), schéma dev et test, PHPUnit 705 tests, 4026 assertions, `/deconnexion` en GET → 405.

## Message de commit proposé

```
feat: sécurité lot 1 (ADR 0005) — déconnexion POST, version des transitions admin, promotion/rétrogradation admin avec garde du dernier admin, limiteurs IPv6/contact/commande
```
