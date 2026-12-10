# Stack Docker de développement

> Étape 3 de `PLAN.md` (devops), complétée pour le worker, les ports, la base de test et les versions d'images épinglées (2026-12-10).
> Source : `compose.yaml`, `docker/nginx/default.conf`, `docker/php/Dockerfile`, `docker/php/php.ini`, `docker/mariadb/docker-entrypoint-initdb.d/01-test-database.sh`.
> Vue applicative : [overview.md](../architecture/overview.md). Préproduction : [vps-preprod.md](vps-preprod.md) (stack `compose.preprod.yaml`, distincte de celle-ci). CI : [github-actions.md](github-actions.md).

Toutes les commandes PHP, Composer et Symfony s'exécutent **dans le conteneur `php`** (`docker compose exec php ...`). Pas de `symfony serve` ni de PHP hôte.

---

## 1. Services

| Service | Image | Rôle | Accès |
| --- | --- | --- | --- |
| `nginx` | `nginx:1.28.3-alpine` | Serveur HTTP. Front controller Symfony, transfert des `.php` vers `php:9000`, sert les uploads produits. Le code est monté en lecture seule. | http://localhost:8000 |
| `php` | `tp-mediator-php:dev` (build de `docker/php`, `php:8.5.13-fpm`) | PHP-FPM, Composer, console Symfony. Extensions : intl, pdo_mysql, gd, zip, opcache, apcu. Port 9000 interne. | `docker compose exec php ...` |
| `worker` | même image que `php` | Consommateur Messenger : `messenger:consume async --time-limit=3600 --memory-limit=128M -vv`. Traite les emails de confirmation de commande et les messages du formulaire de contact. | logs : `docker compose logs -f worker` |
| `tailwind` | même image que `php` | Compile le CSS Tailwind en continu : `docker/tailwind/install.sh v3.4.19` (binaire vérifié par SHA-256) puis `php bin/console tailwind:build --watch`. `tty: true` : le mode `--watch` s'arrête quand l'entrée standard se ferme. Aucun port. | logs : `docker compose logs -f tailwind` |
| `database` | `mariadb:11.4.14` | Base applicative (`app`) et base de test (`app_test`). Volume `database_data`. Healthcheck : `php`, `worker` et `phpmyadmin` ne démarrent qu'une fois la base saine. | aucun port publié, accès via phpMyAdmin ou `docker compose exec database ...` |
| `phpmyadmin` | `phpmyadmin:5.2.3` | Interface SQL de développement, connectée à `database`. | http://localhost:8081 |
| `mailer` | `axllent/mailpit:v1.34.1` | Serveur SMTP de test (port 1025) et boîte de réception web (port 8025). | http://localhost:8025 |

Le worker utilise la même image que `php` (une seule construction), donc le même UID et les mêmes variables d'environnement (ancre YAML `php-env`).

## 2. Ports publiés

Tous les ports sont liés à la boucle locale (`127.0.0.1`) : rien n'est exposé sur le réseau local.

| Port hôte | Service | Port conteneur | Remarque |
| --- | --- | --- | --- |
| `127.0.0.1:8000` | `nginx` | 80 | site |
| `127.0.0.1:8081` (`PMA_PORT`) | `phpmyadmin` | 80 | 8081 par défaut : 8080 est occupé par WampServer sur le poste de développement (décision du 2026-12-09). Écart assumé avec le cahier des charges, qui indique 8080. |
| `127.0.0.1:8025` | `mailer` | 8025 | interface Mailpit |
| `127.0.0.1:1025` | `mailer` | 1025 | SMTP (`MAILER_DSN=smtp://mailer:1025` dans `compose.yaml`) |

Pour changer le port de phpMyAdmin, définir `PMA_PORT` (par exemple dans `.env.local`, voir § 4) puis relancer : `docker compose up -d phpmyadmin`.

## 3. Initialisation de la base de test

Le dossier `docker/mariadb/docker-entrypoint-initdb.d/` est monté dans le conteneur `database`. Le script `01-test-database.sh` crée la base `app_test` (nom de `app` suivi de `_test`, suffixe ajouté par Doctrine en environnement de test) et donne à l'utilisateur applicatif les droits sur le motif `app\_test%` (couvre aussi les suffixes de ParaTest).

- Le script n'est exécuté qu'à la **création** d'un volume vide.
- Sur une base existante (volume conservé), l'appliquer à la main. Il est idempotent et sans perte de données :

```bash
docker compose exec database sh /docker-entrypoint-initdb.d/01-test-database.sh
```

## 4. Configuration

`compose.yaml` fournit des valeurs par défaut de développement, surchargeables par variables d'environnement. Pour les surcharger sans les modifier, utiliser un fichier `.env.local` (non versionné) :

```bash
docker compose --env-file .env.local up -d --build
```

| Variable | Défaut dans `compose.yaml` | Rôle |
| --- | --- | --- |
| `HOST_UID`, `HOST_GID` | `1000` | UID/GID de l'utilisateur hôte (build). Les fichiers créés depuis le conteneur (`vendor/`, `var/`, migrations) lui appartiennent. Sous Linux ou WSL : `HOST_UID=$(id -u) HOST_GID=$(id -g) docker compose up -d --build`. |
| `APP_ENV` | `dev` | environnement Symfony |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | `app`, `app`, `app_dev_password` | identifiants applicatifs MariaDB. `DATABASE_URL` est construite à partir de ces variables, avec `serverVersion=11.4.0-MariaDB`. |
| `DB_ROOT_PASSWORD` | `root_dev_password` | mot de passe root de MariaDB |
| `PMA_PORT` | `8081` | port hôte de phpMyAdmin |

Les valeurs par défaut sont des identifiants de développement jetables. Ne jamais les reprendre hors du poste de développement.

Dans l'application, `.env` fournit le reste : `MESSENGER_TRANSPORT_DSN` (transport `doctrine`, table `messenger_messages`), `FAKE_PAYMENT_ENABLED=1` (page de paiement factice, à mettre à `0` hors bac à sable), `CONTACT_RECIPIENT=boutique@mediator.test` (destinataire des messages du formulaire de contact, lus dans Mailpit), `APP_SECRET` (vide dans `.env`, valeur de dev dans `.env.dev`).

## 5. Premier lancement (clone neuf)

Le dossier `vendor/` n'est pas versionné : il faut l'installer dans le conteneur.

```bash
docker compose up -d --build
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n
docker compose restart worker
```

Le service `tailwind` démarre avant `composer install` : tant que `vendor/` manque, la commande `tailwind:build` échoue et Docker le relance. Si le service reste en échec après l'installation, lancer `docker compose restart tailwind`.

Le service `tailwind` compile le CSS en continu (sortie : `var/tailwind/app.built.css`, servie par AssetMapper). Au démarrage, il exécute `docker/tailwind/install.sh v3.4.19`, qui télécharge le binaire Tailwind s'il manque et **vérifie sa SHA-256** (épinglée dans `docker/tailwind/tailwindcss-v3.4.19-linux-x64.sha256`) avant de lancer `tailwind:build --watch` ; si le binaire est déjà présent et conforme, le script ne fait rien. Sur un clone neuf, aucune commande `tailwind:build` manuelle n'est donc requise pour le navigateur. **Avant PHPUnit**, en revanche, le CSS compilé doit exister : laisser le service finir sa première compilation (`docker compose logs tailwind`), ou lancer `docker compose exec php php bin/console tailwind:build`. Sans ce fichier, le rendu de `importmap('app')` échoue et les pages répondent en erreur. Pour changer de version, aligner `binary_version` (`config/packages/symfonycasts_tailwind.yaml`), l'argument du service, `TAILWIND_VERSION` (CI et `docker/Dockerfile.prod`) et l'empreinte.

Lancements suivants : `docker compose up -d` (sans `--build` si l'image n'a pas changé).

Arrêter sans perdre la base : `docker compose down`. `docker compose down -v` supprime aussi le volume `database_data` (base de dev perdue).

### Données de démo

Chargées par `doctrine:fixtures:load -n` (`AppStory`, partagée avec les tests). Comptes de démonstration, **réservés au développement et aux tests** :

| Compte | Rôle | Mot de passe |
| --- | --- | --- |
| `admin@example.test` | `ROLE_ADMIN` (back-office `/admin`) | `password` |
| `client@example.test` | `ROLE_USER` | `password` |

## 6. Cycle de développement

- **Changement de code PHP** : le worker garde le code en mémoire. Après une modification, lancer `docker compose restart worker`. Il redémarre aussi seul toutes les heures (`--time-limit=3600`).
- **Limites de taille des requêtes** : nginx limite le corps à 1 Mo partout (`client_max_body_size 1M`) ; seule la location `^~ /admin` (back-office, uploads d'images produit et galerie) accepte 16 Mo. PHP accepte `post_max_size` 16M et `upload_max_filesize` 8M (`docker/php/php.ini`). Un corps trop gros sur une page publique répond 413. Une fiche produit peut recevoir jusqu'à 6 images de 2 Mo dans une seule soumission. Même découpage dans `docker/nginx/preprod.conf`, où la location `/admin` réinclut `security-headers.conf`.
- **Édition de `docker/nginx/default.conf`** : le fichier est monté par bind mount ; un remplacement de l'inode (éditeur qui réécrit le fichier) n'est pas suivi. Recréer le conteneur :

```bash
docker compose up -d --force-recreate nginx
```

- **Migrations** : `docker compose exec php php bin/console make:migration` puis `docker compose exec php php bin/console doctrine:migrations:migrate -n`. Jamais `doctrine:schema:update --force`.
- **Uploads produits** : `public/uploads/products/` fait partie de l'arborescence du projet, montée dans `php` (écriture par Vich) et dans `nginx` (lecture seule). nginx ne sert sous `/uploads/products/` que les fichiers `jpg`, `jpeg`, `png` et `webp`, avec `X-Content-Type-Options: nosniff` ; tout autre fichier répond 404 et ne passe jamais par PHP. Les miniatures LiipImagine sont générées à la demande sous `/media/cache/`.

## 7. Commandes utiles

```bash
# Lints (conteneur, Twig, YAML)
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/

# Tests (une seule suite à la fois : des exécutions simultanées vident app_test)
docker compose exec php php bin/phpunit
docker compose exec php php bin/phpunit tests/Chemin/VersTest.php
docker compose exec php php bin/phpunit --filter nomDeLaMethode

# Routes, workflow, dépendances
docker compose exec php php bin/console debug:router
docker compose exec php php bin/console workflow:dump order_process
docker compose exec php php bin/console debug:config framework workflows
docker compose exec php composer require <paquet>

# Journaux
docker compose logs -f nginx php worker
```

`workflow:dump` produit le graphe au format DOT (voir [database-schema.md § 5](../architecture/database-schema.md) pour le rendu Mermaid).

## 8. Windows et WSL

Le dépôt vit dans le système de fichiers Linux de WSL, pas dans `\\wsl.localhost\...`. Depuis Windows, lancer Docker via WSL :

```bash
wsl -d Ubuntu-22.04 --cd '~/TP-mediator' docker compose up -d --build
```

Depuis Git Bash, ne pas écrire `--cd /home/...` : le chemin Linux est converti en chemin Windows et la commande échoue (`WSL/ERROR_PATH_NOT_FOUND`). Dans `bash -c '...'`, utiliser des guillemets simples pour que `$var` et `$(...)` ne soient pas interprétés côté Windows.

## 9. Limites connues

- Pas de HTTPS en dev : les cookies `secure` et le checkout en HTTPS restent à valider en préproduction.
- `FAKE_PAYMENT_ENABLED` doit valoir `0` hors bac à sable.
- La stack est dédiée au développement : pas de configuration de production (volumes, secrets, réseau) dans ce fichier.

## 10. Préproduction

La préproduction n'utilise pas ce fichier. `compose.preprod.yaml` (images de production de `docker/Dockerfile.prod`, code copié dans l'image, secrets obligatoires, réseau fixe `172.30.0.0/24`, profils `deploy` et `mailpit`) est décrit dans [vps-preprod.md](vps-preprod.md). Les images sont construites par la CI : [github-actions.md](github-actions.md).
