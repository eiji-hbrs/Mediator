# Étape 2 — Squelette Symfony 7.4 LTS (webapp) et note WSL

- **Date** : 2026-12-01 15:43
- **Branche** : feature/03-DevOps-Install-Docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, correction de la note WSL de `CLAUDE.md` §3 (validée par l'utilisateur), rédaction de la fiche et de la mémoire |
| dev-symfony | sonnet (Sonnet 5.5) | génération du squelette Symfony 7.4 LTS webapp — terminé |
| verificateur | haiku (Haiku 5.5) | contrôle du squelette : OK |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié (note WSL §3)
- `.gitignore` — modifié (fusion avec les règles Symfony)
- `composer.json` — créé
- `composer.lock` — créé
- `symfony.lock` — créé
- `.env` — créé
- `.env.dev` — créé
- `.env.test` — créé
- `.editorconfig` — créé
- `phpunit.dist.xml` — créé
- `importmap.php` — créé
- `bin/console` — créé
- `bin/phpunit` — créé
- `config/` (bundles, routes, `config/packages/*.yaml`, `reference.php`, `preload.php`, `services.yaml`) — créé
- `public/index.php` — créé
- `public/.htaccess` — créé
- `src/Kernel.php` — créé
- `src/Controller/`, `src/Entity/`, `src/Repository/` — créés (vides)
- `templates/base.html.twig` — créé
- `tests/bootstrap.php` — créé
- `assets/` (`app.js`, `controllers/`, `styles/`) — créé
- `migrations/`, `translations/` — créés (vides)

## Résumé des changements

- **Génération** : squelette `symfony/skeleton` 7.4 créé dans `/tmp` du conteneur `php`, puis copié dans le dépôt sans écraser les fichiers existants. Les recettes Docker de Flex sont désactivées (`extra.symfony.docker false`) : notre `compose.yaml` reste le seul fichier Docker Compose.
- **Paquets** : ceux de `symfony/website-skeleton`, installés un par un en 7.4.* (Doctrine ORM et migrations, security, form, validator, mailer, messenger, notifier, serializer, translation, Twig, AssetMapper, Stimulus, ux-turbo, monolog…). En dev : maker, profiler, debug et PHPUnit 13.4.
- **`.env`** : MariaDB (`serverVersion=11.4.0-MariaDB`, utf8mb4) et Mailpit (`smtp://mailer:1025`), avec les valeurs de dev jetables de `compose.yaml`.
- **`declare(strict_types=1);`** : ajouté dans `src/Kernel.php`, `tests/bootstrap.php`, `public/index.php`, `bin/console` et `bin/phpunit`.
- **Note WSL de `CLAUDE.md` §3** : la commande devient `--cd '~/TP-mediator'`, avec deux mises en garde : pas de `--cd /home/...` depuis Git Bash, et des guillemets simples dans `bash -c`.

## Raison

Étape 2 de `PLAN.md`. La correction de la note WSL fait suite au constat de l'étape 1.

## Vérification

Verdict de `verificateur` : **OK**.
- `about` : Symfony 7.4.25 LTS, PHP 8.5.13.
- Lints :
  - `lint:container` : OK ;
  - `lint:twig` : OK (1 fichier) ;
  - `lint:yaml` : OK (24 fichiers).
- PHPUnit 13.4.8 s'exécute (aucun test).
- `dbal:run-sql "SELECT 1"` : OK.
- `http://localhost:8000/` : page « Welcome to Symfony! » servie par Symfony (en-têtes du profiler), code 404 attendu faute de route `/`.
- `declare(strict_types=1);` : présent dans les 5 fichiers.
- `compose.yaml` et `docker/` : intacts, aucun fichier override.

Points ouverts :
- `.claude/settings.local.json` et le fichier `nul` sont non suivis et ne doivent pas être commités. Ajouter `.claude/settings.local.json` à `.gitignore` est proposé.
- `.env.dev` contient un `APP_SECRET` de dev qui sera versionné : acceptable en dev uniquement.
- La recette `symfony/security-csrf` a été ignorée par Flex (conflit de versions) ; `config/packages/csrf.yaml` est tout de même présent.
- `ux-turbo` est déjà installé : il reste `ux-twig-component` et `ux-live-component`.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » et « À faire ».

## Message de commit proposé

```
feat: squelette Symfony 7.4 LTS (webapp) connecté à MariaDB et Mailpit
```
