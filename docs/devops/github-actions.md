# Intégration continue (GitHub Actions)

> Étape 13 de `PLAN.md`, rédigé par `redacteur-docs` (2026-12-10) à partir de `.github/workflows/ci.yaml`.
> Vue d'ensemble : [overview.md](../architecture/overview.md). Préproduction : [vps-preprod.md](vps-preprod.md). Images : [docker-setup.md](docker-setup.md).

Le workflow `CI` (`.github/workflows/ci.yaml`) contrôle chaque push et chaque pull request : installation, audit, lints, migrations sur une base jetable, PHPUnit, puis construction (sans publication) des images de préproduction.

**Statut : premier passage réel vert le 2026-12-10** (commit `a575450`, run 48531452629 : jobs `tests` et `image-preprod` réussis). Les points du § 9 sont donc validés.

---

## 1. Déclencheurs

```yaml
on:
  push:          # toutes les branches, sans filtre
  pull_request:  # toutes les pull requests
```

Aucun filtre de branche : chaque branche poussée et chaque PR déclenchent le workflow.

## 2. Droits et concurrence

- `permissions: contents: read` au niveau du workflow : le jeton `GITHUB_TOKEN` ne peut que lire le dépôt. Aucun job n'écrit de statut, de paquet ni de release.
- `persist-credentials: false` sur `actions/checkout` : le jeton Git n'est pas laissé dans `.git/config` pendant les étapes suivantes.
- `concurrency` : un groupe par workflow et par référence. Sur une branche autre que `main`, une nouvelle exécution annule la précédente (`cancel-in-progress`). Sur `main`, aucune annulation : l'historique reste complet.

## 3. Secrets

**Aucun secret du dépôt n'est requis.** Le mot de passe root MariaDB du job (`ci_root_password`) n'est pas un secret : le service disparaît avec le job. Les dépendances sans secret :

| Réglage | Fichier | Effet en test |
| --- | --- | --- |
| `MAILER_DSN` | `config/packages/mailer.yaml` (`when@test`) | `null://null` : aucun email réel |
| transport `async` et `failed` | `config/packages/messenger.yaml` (`when@test`) | `in-memory://` : pas de table, pas de worker |
| `not_compromised_password` | `config/packages/validator.yaml` (`when@test`) | désactivé : pas d'appel réseau vers le service de mots de passe compromis |
| `schema_filter` | `config/packages/doctrine.yaml` (`when@test`) | exclut `messenger_messages` de la validation du schéma |

Si un secret devient nécessaire un jour (par exemple une clé de service externe), le déclarer dans **Settings > Secrets and variables > Actions** et ne jamais le mettre dans le fichier.

## 4. Job `tests` : lints, migrations, PHPUnit

Runner `ubuntu-24.04`, délai de 20 minutes. Variables d'environnement du job : `APP_ENV=test` et `DATABASE_URL=mysql://root:ci_root_password@127.0.0.1:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4`.

### Service MariaDB

Service `database` : `mariadb:11.4.14` (même version que `compose.yaml`), port `3306` publié sur l'hôte du runner, healthcheck `healthcheck.sh --connect --innodb_initialized` (intervalle 5 s, 20 tentatives). Les étapes suivantes ne démarrent qu'à la base saine.

### Base de test

Doctrine ajoute `_test` au nom de la base en environnement de test (`dbname_suffix`, `config/packages/doctrine.yaml`). La `DATABASE_URL` pointe donc sur `app` et les commandes travaillent sur `app_test`. Le compte `root` crée la base ; pas besoin de l'utilisateur `app` du script `docker/mariadb/` (qui ne sert qu'en dev).

### Étapes

| Étape | Commande | Pourquoi |
| --- | --- | --- |
| Récupérer le code | `actions/checkout` | source |
| Installer PHP 8.5 | `shivammathur/setup-php`, `php-version: '8.5'`, extensions `intl pdo_mysql gd zip apcu mbstring ctype iconv`, `coverage: none` | même version mineure et mêmes extensions que `docker/php/Dockerfile` ; installation plus rapide que la construction d'une image. `tools: composer:2.11.3` fixe Composer. `memory_limit=512M`. |
| Repérer le cache Composer | `composer config cache-files-dir` | chemin à mettre en cache |
| Cache Composer | `actions/cache`, clé `composer-<OS>-<hash de composer.lock>` | évite de retélécharger les paquets à chaque run |
| Valider `composer.json` | `composer validate --strict` | détecte un `composer.lock` désynchronisé ou un `composer.json` incohérent |
| Installer les dépendances | `composer install --prefer-dist --no-progress --no-interaction` | les scripts Composer téléchargent aussi les paquets JavaScript d'AssetMapper dans `assets/vendor/` (non versionné) : accès réseau requis |
| Cache du binaire Tailwind | `actions/cache`, chemin `var/tailwind/<version>`, clé `tailwind-<OS>-<version>` | évite de retélécharger le binaire (environ 40 Mo) ; un cache altéré est rejeté par la vérification suivante |
| Installer et vérifier Tailwind | `docker/tailwind/install.sh "$TAILWIND_VERSION"` (`TAILWIND_VERSION: v3.4.19`) | télécharge le binaire si absent, **vérifie sa SHA-256** (empreinte épinglée dans `docker/tailwind/`) avant toute exécution |
| Compiler le CSS | `php bin/console tailwind:build` | produit `var/tailwind/app.built.css`. Indispensable avant les lints et PHPUnit : sans CSS compilé, le rendu des pages échoue (`importmap('app')`). |
| Audit | `composer audit` | vulnérabilités connues des dépendances. Un nouvel avis de sécurité peut faire échouer le job sans modification du code. |
| Lint conteneur | `php bin/console lint:container` | services et injections cohérents |
| Lint Twig | `php bin/console lint:twig templates/` | syntaxe des gabarits |
| Lint YAML | `php bin/console lint:yaml config/ --parse-tags` | syntaxe de la configuration ; `--parse-tags` accepte les tags personnalisés (`!tagged_iterator`, `!service`…) |
| Créer la base de test | `php bin/console doctrine:database:create --if-not-exists` | crée `app_test` |
| Migrations | `php bin/console doctrine:migrations:migrate -n` | le schéma se construit uniquement par migrations (jamais `schema:update`) |
| Valider le schéma | `php bin/console doctrine:schema:validate` | le mapping Doctrine correspond à la base migrée |
| PHPUnit | `php bin/phpunit` | tests (panier, commande, paiement, stock…) |

Chaque étape échoue le job au premier code de retour non nul. L'ordre compte : les migrations précèdent la validation du schéma, qui précède PHPUnit.

## 5. Job `image-preprod` : construction des images

Runner `ubuntu-24.04`, délai de 20 minutes, indépendant du job `tests` (les deux tournent en parallèle).

```bash
docker build --target php   --file docker/Dockerfile.prod --tag mediator-php:ci .
docker build --target nginx --file docker/Dockerfile.prod --tag mediator-nginx:ci .
```

Le job ne publie rien : il vérifie que `docker/Dockerfile.prod` se construit, c'est-à-dire que `composer install --no-dev`, la vérification du binaire Tailwind (`docker/tailwind/install.sh`), `importmap:install`, `tailwind:build --minify`, `asset-map:compile` et `cache:warmup` réussissent sans les dépendances de dev. Le binaire Tailwind est supprimé de l'image (`rm -rf var/tailwind`) : seul le CSS compilé y reste, dans `public/assets/`. La construction échoue aussi si une étape `RUN` échoue. Pour la construction locale, voir [vps-preprod.md](vps-preprod.md).

## 6. Actions épinglées par SHA

Les actions sont référencées par leur SHA de commit complet, avec la version en commentaire :

| Action | Version (commentaire) | SHA |
| --- | --- | --- |
| `actions/checkout` | v7.0.1 | `3d3c42e5aac5ba805825da76410c181273ba90b1` |
| `shivammathur/setup-php` | 2.40.0 | `eb7c497e18156a6bbabfef1d3a82760b9eda3962` |
| `actions/cache` | v6.1.0 | `55cc8345863c7cc4c66a329aec7e433d2d1c52a9` |

Ces SHA ont été relevés via l'API GitHub le 2026-12-10 (indication du fichier). Le premier passage réel (2026-12-10) a confirmé qu'ils existent. Pour mettre à jour une action :

```bash
# SHA du commit d'un tag (avec gh authentifié)
gh api repos/actions/checkout/commits/v7.0.1 --jq .sha
```

Remplacer le SHA et le commentaire de version dans le même commit. Un tag déplacé par son éditeur ne change pas le SHA épinglé : c'est l'intérêt de l'épinglage.

## 7. Composer 2.11.3

Version figée à trois endroits, à changer ensemble : `tools: composer:2.11.3` dans `ci.yaml`, `COPY --from=composer:2.11.3` dans `docker/php/Dockerfile` et `docker/Dockerfile.prod`.

## 8. Reproduire la CI en local

Le conteneur `php` de dev joue le rôle du runner. Les commandes de test passent en environnement `test` (`-e APP_ENV=test`) pour utiliser `app_test` :

```bash
docker compose up -d --build
docker compose exec php composer validate --strict
docker compose exec php composer audit
docker compose exec php sh docker/tailwind/install.sh v3.4.19 .
docker compose exec php php bin/console tailwind:build
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/ --parse-tags
docker compose exec -e APP_ENV=test php php bin/console doctrine:database:create --if-not-exists
docker compose exec -e APP_ENV=test php php bin/console doctrine:migrations:migrate -n
docker compose exec -e APP_ENV=test php php bin/console doctrine:schema:validate
docker compose exec php php bin/phpunit
```

Construction des images de préproduction (même commande que le job) :

```bash
docker build --target php   --file docker/Dockerfile.prod --tag mediator-php:ci .
docker build --target nginx --file docker/Dockerfile.prod --tag mediator-nginx:ci .
```

Écarts avec le runner : la base de dev a les droits de l'utilisateur `app` (le script `docker/mariadb/` crée `app_test`) ; la version de PHP vient de l'image `php:8.5.13-fpm`. Le job CI, lui, installe PHP 8.5 avec `setup-php`.

## 9. Validé au premier push (2026-12-10)

Le premier passage vert (`a575450`) ne contient **pas** les étapes Tailwind (§ 4, « Cache du binaire Tailwind », « Installer et vérifier Tailwind », « Compiler le CSS ») : elles sont ajoutées par l'étape 14 et **restent à valider** par un nouveau run GitHub après la prochaine poussée.


Ces points ne pouvaient être vérifiés qu'en exécution réelle sur GitHub ; tous sont passés au premier run :

- les trois SHA d'actions existent et correspondent aux versions annotées ;
- `setup-php` installe bien PHP 8.5 avec les extensions listées ;
- le service `database` devient sain dans le délai du healthcheck ;
- `composer install` télécharge les paquets JavaScript (accès réseau) ;
- `composer audit` passe (l'avis d'une dépendance peut le faire échouer) ;
- le job `image-preprod` se construit en entier ;
- la durée reste sous les 20 minutes de chaque job.

Pistes non mises en place : Dependabot pour les actions GitHub (`.github/dependabot.yml` absent), publication des images vers un registre, environnement `production`.
