# Étape 7 : authentification et corrections de l'audit de sécurité

- **Date** : 2026-12-08 14:07
- **Branche** : feature/07-authentification

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | orchestration, relecture des diffs, rédaction de la fiche |
| dev-symfony | sonnet | sécurité, connexion, inscription, déconnexion, page compte, 10 tests : 40 tests OK |
| auditeur-securite | opus | audit : 0 critique, 0 haute, 1 moyenne (pas de limitation des tentatives de connexion), 6 basses, 6 infos, 4 points de préprod |
| auditeur-securite (relancé par l'utilisateur) | opus | à la demande de l'utilisateur : corrections M1 (`login_throttling`), B3 (`__serialize`), I4 (`#[IsGranted]`) et I5 (5 tests) |
| dev-symfony (reprise) | sonnet | mêmes corrections demandées en parallèle : constate qu'elles existent déjà, ajoute `tests/Entity/UserTest.php` et vérifie (46 tests OK) |
| verificateur | haiku | verdict OK |

**Échecs et reprises** : l'auditeur relancé par l'utilisateur et `dev-symfony` ont travaillé en même temps sur les mêmes fichiers. Aucun doublon n'est apparu, mais deux exécutions PHPUnit simultanées ont vidé `app_test` en cours de route (« Unknown database 'app_test' »). Relancer seul a suffi. Leçon : un seul agent écrit et lance PHPUnit à la fois.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `config/reference.php` — modifié (régénéré)
- `config/packages/security.yaml` — modifié
- `config/packages/cache.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `src/Entity/User.php` — modifié
- `src/Controller/SecurityController.php` — créé
- `src/Controller/RegistrationController.php` — créé
- `src/Controller/AccountController.php` — créé
- `src/Dto/RegistrationData.php` — créé
- `src/Form/RegistrationFormType.php` — créé
- `src/Service/UserRegistration.php` — créé
- `templates/base.html.twig` — modifié
- `templates/security/login.html.twig` — créé
- `templates/security/register.html.twig` — créé
- `templates/account/index.html.twig` — créé
- `tests/Controller/SecurityTest.php` — créé
- `tests/Entity/UserTest.php` — créé
- `documentation-dev/2026-12-08_14-07_Authentification.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Sécurité** : provider entity sur `User::email`. `form_login` avec CSRF (`authenticate`). `logout` avec CSRF. `role_hierarchy` : `ROLE_ADMIN` hérite de `ROLE_USER`. `access_control` : `^/admin` réservé à `ROLE_ADMIN`, `^/compte` à `ROLE_USER`.
- **Routes** : `/connexion`, `/deconnexion`, `/inscription` et `/compte`. Un utilisateur déjà connecté qui ouvre la connexion ou l'inscription est renvoyé au catalogue.
- **Inscription** : FormType sur le DTO validé `RegistrationData` (non `readonly`, car le composant Form l'hydrate). Le service `UserRegistration` hache le mot de passe et impose `ROLE_USER`. Le compte est ensuite connecté automatiquement par `Security::login()`.
- **Mot de passe** : 12 caractères minimum, confirmation par `RepeatedType`.
- **Locale** : `default_locale` passe à `fr`, ce qui traduit les messages de sécurité et de validation.
- **Corrections d'audit** :
  - `symfony/rate-limiter` et `login_throttling` : 5 échecs en 15 minutes, dans le pool `cache.login_throttling`, que les tests vident par `creerClient()`.
  - `User::__serialize()` ne met en session que l'empreinte `crc32c` du mot de passe.
  - `eraseCredentials()` est marquée `#[\Deprecated]`.
  - `#[IsGranted('ROLE_USER')]` est ajouté sur `AccountController`.
  - Nouveaux tests : connexion bloquée après 5 échecs, requêtes venant d'un autre site refusées, `_target_path` externe ignoré, session régénérée, sérialisation de `User`.
- **Comptes de démo** (dev et test uniquement) : `admin@example.test` et `client@example.test`, mot de passe `password`.
- **Points d'audit reportés** :
  - B1 (énumération des emails par l'inscription) : **choix assumé** pour une boutique de démonstration.
  - Reportés à plus tard : B2 (mots de passe compromis), B4 (inscriptions simultanées), B5 (vérification de l'email), B6 (ports Docker sur 127.0.0.1), I1 (déconnexion en POST).
  - Préproduction : P1 à P4 (cookies `secure`, `trusted_proxies` et `trusted_hosts`, `APP_SECRET`, en-têtes nginx).
  - Le test de `/admin` vérifie la règle d'accès sans requête : la route n'existe pas encore et renverrait 404. Il faudra le remplacer par un vrai test 403/200 quand EasyAdmin sera installé.

## Raison

Module Comptes du cahier des charges (inscription, connexion, déconnexion, rôles, mots de passe hachés, CSRF), étape 7 du `PLAN.md`, et audit « après l'authentification » exigé par le cahier des charges (§5).

## Vérification

Verdict de `verificateur` : **OK**.
- PHPUnit : 46 tests et 579 assertions, OK deux fois de suite, ce qui montre que le limiteur ne bloque pas une seconde exécution.
- `composer validate` et `composer audit` : OK, aucune vulnérabilité.
- Migrations à jour, `schema:validate` OK, aucune migration nécessaire.
- `lint:container`, `lint:twig` (7 fichiers) et `lint:yaml` (32 fichiers) : OK.
- Les routes d'authentification sont présentes.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » réécrit ; « À faire » complété (points d'audit reportés, test `/admin` à refaire) ; décision B1 ajoutée.

## Message de commit proposé

```
feat: authentification (connexion, inscription, déconnexion, rôles), limitation des tentatives et tests de sécurité
```
