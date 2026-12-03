# Étape 1 — Stack Docker de développement

- **Date** : 2026-12-01 15:30
- **Branche** : feature/03-DevOps-Install-Docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, rédaction de la fiche et de la mémoire |
| devops | sonnet (Sonnet 5.5) | création de la stack (`compose.yaml`, `docker/`), build et démarrage, contrôle de la note WSL — terminé |
| verificateur | haiku (Haiku 5.5) | contrôle de la stack : CONFORME |
| devops | sonnet (Sonnet 5.5) | relancé par l'utilisateur : n'a pas pu lancer `dev-symfony` (pas d'outil de délégation) ; notes de préparation de l'étape 2, aucune modification |

**Échecs et reprises** : le premier rapport de `verificateur` ne m'est pas parvenu ; je le lui ai redemandé et il me l'a renvoyé sans relancer les vérifications.

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/php.ini` — créé
- `docker/nginx/default.conf` — créé

## Résumé des changements

- `compose.yaml` (projet `tp-mediator`), 5 services :
  - `nginx` (1.27-alpine, port 8000) ;
  - `php` (8.5-fpm, construit depuis `docker/php`) ;
  - `database` (MariaDB 11.4, volume `database_data`, healthcheck) ;
  - `phpmyadmin` (port 8080) ;
  - `mailer` (Mailpit, 8025 pour l'interface, 1025 pour le SMTP).
- Image `php` :
  - Composer 2 et les extensions `intl`, `pdo_mysql`, `gd`, `zip`, `opcache`, `apcu` ; pas de Node.js ;
  - utilisateur `app` 1000:1000, surchargeable par `HOST_UID`/`HOST_GID`, pour que les fichiers créés depuis le conteneur appartiennent à `webdev`.
- Nginx :
  - front controller `public/index.php` ;
  - `/uploads/products/` servi directement ;
  - les autres `.php` et les fichiers cachés sont refusés.
- `DATABASE_URL` et `MAILER_DSN` sont injectées dans `php`. Les identifiants sont des valeurs de dev jetables, surchargeables via `.env.local` (fichier ignoré par git).
- La stack est laissée démarrée.

## Raison

Étape 1 de `PLAN.md` : la stack Docker est le préalable au squelette Symfony (étape 2).

## Vérification

Verdict `verificateur` : **OK (conforme)**.
- `docker compose config -q` : OK.
- Services : les 5 sont Up, `database` et `mailer` sont healthy.
- PHP 8.5.13, extensions présentes.
- Connexion PDO à MariaDB 11.4.14 : OK.
- Ports : 8080 et 8025 répondent 200 ; 8000 répond 404, ce qui est attendu tant que `public/` n'existe pas.

Lints Symfony et PHPUnit : non exécutables, faute de squelette Symfony ; à lancer après l'étape 2.

Points relevés :
- Note WSL de `CLAUDE.md` §3 : depuis Git Bash, `--cd /home/...` est converti en chemin Windows et échoue ; `--cd '~/TP-mediator'` fonctionne. Correction de `CLAUDE.md` à valider.
- `verificateur` a affiché par `env` le mot de passe de dev de la base dans sa sortie : à changer si les journaux sont partagés.
- `axllent/mailpit:latest` n'est pas épinglé.
- `.claude/settings.local.json` et un fichier `nul` (sans doute une redirection Windows vers `NUL`) sont non suivis : ils ne viennent pas de cette étape et ne sont pas à committer.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire ».

## Message de commit proposé

```
feat: stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)
```
