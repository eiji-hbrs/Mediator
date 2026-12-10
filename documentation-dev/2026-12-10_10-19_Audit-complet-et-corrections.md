# Étape 12 — Audit de sécurité complet et corrections

- **Date** : 2026-12-10 10:19
- **Branche** : feature/12-qualite

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | orchestration ; `composer install` (vendor/ absent), migrations, fixtures, redémarrage du worker ; rédaction de la fiche et de la mémoire |
| auditeur-securite | opus | audit complet en lecture seule : 0 critique, 0 haute, 1 moyenne (M1), 3 basses (B1–B3), 5 infos (I1–I5) ; tri des points reportés des audits 7, 10 et 11 |
| dev-symfony | sonnet | correction de M1, B1, B2, B3, audit 7 B2 et B4, audit 10 B3, audit 11 I5 ; lints OK ; adaptation de 2 fichiers de tests |
| testeur | sonnet (Sonnet 5.5) | 10 fichiers de tests ; suite complète 307 tests, 1453 assertions, 0 notice ; aucun bug trouvé |
| verificateur | haiku (Claude Haiku 5.5) | lints, `doctrine:schema:validate`, PHPUnit : OK |

**Échecs et reprises** : aucun. Incident d'environnement : `vendor/` absent au départ (worker en boucle de redémarrage), résolu par `composer install`.

## Fichier(s) modifié(s)

- `config/services.yaml` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/cache.yaml` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Service/StockManager.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `templates/security/register.html.twig` — modifié
- `src/Service/UserRegistration.php` — modifié
- `src/Exception/EmailAlreadyUsedException.php` — créé
- `src/Dto/RegistrationData.php` — modifié
- `src/Payment/PaymentFeedback.php` — modifié
- `src/Payment/PaymentProcessor.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Service/OrderPlacer.php` — modifié
- `src/Twig/AdminExtension.php` — créé
- `templates/admin/action/order_transition.html.twig` — modifié
- `tests/Controller/Admin/ProductCrudTest.php` — modifié
- `tests/Controller/SecurityTest.php` — modifié
- `tests/Service/StockManagerAjustementTest.php` — créé
- `tests/Controller/Admin/ProductStockAdminTest.php` — créé
- `tests/Controller/SecuriteSessionEtLiveTest.php` — créé
- `tests/Controller/InscriptionLimiteTest.php` — créé
- `tests/Service/UserRegistrationDoublonTest.php` — créé
- `tests/Payment/InterblocagePaiementTest.php` — créé
- `tests/Controller/FakePaymentInterblocageTest.php` — créé
- `tests/Service/OrderPlacerPlafondTest.php` — créé
- `tests/Dto/RegistrationDataTest.php` — créé
- `tests/Twig/AdminExtensionTest.php` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **M1** : en édition EasyAdmin, `stock` en affichage seul + champ non mappé « Ajustement de stock (+/−) » appliqué par `StockManager::adjust()` (UPDATE atomique conditionnel, bornes 0 et 100 000) ; saisie directe conservée à la création. Corrige l'écrasement du stock par un formulaire périmé.
- **B1** : `rate_limiter.registration` (5 inscriptions par heure et par IP), 429 au-delà sans création de compte.
- **B2** : plafond `app.order_max_total_in_cents` = 10 000 000 (100 000 €, frais compris) dans `OrderPlacer` ; panier conservé.
- **B3** : cookies de session explicites (`samesite: lax`, `httponly`, `secure: auto`).
- **Audit 7 B2** : `NotCompromisedPassword(skipOnError: true)` à l'inscription (désactivé en test).
- **Audit 7 B4** : doublon d'email concurrent → erreur de formulaire au lieu d'un 500 ; contrainte unique en base vérifiée (casse comprise).
- **Audit 10 B3** : interblocage / délai de verrou au paiement → `TemporaryFailure`, flash « réessayez, rien n'a été débité ».
- **Audit 11 I5** : identifiant du jeton CSRF des transitions admin à source unique (fonction Twig `admin_transition_token_id`).
- Limite connue : la garde d'en-têtes des LiveActions est désactivée par le bundle en environnement de test ; testée isolément, pas de bout en bout.

## Raison

Étape 12 du `PLAN.md` : audit de sécurité « avant la préproduction » exigé par `CLAUDE.md` §5.1, corrections validées par l'utilisateur (option (a) pour M1, plafond de 100 000 € pour B2).

## Vérification

`verificateur` : **OK** — lints conteneur, Twig (19 fichiers), YAML (32 fichiers) ; `doctrine:schema:validate` OK ; PHPUnit 307 tests, 1453 assertions, 0 notice, 0 deprecation.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire (points d'audit corrigés ou reportés), Décisions (PHPStan, plafond, stock admin).

## Message de commit proposé

```
fix: audit de sécurité complet de l'étape 12 (stock admin par ajustement atomique, limite d'inscription, plafond de commande, interblocages au paiement, cookies de session, mots de passe compromis) et tests associés
```
