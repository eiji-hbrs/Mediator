# Étape 13 — CI GitHub Actions et préproduction générique

- **Date** : 2026-12-10 11:55
- **Branche** : feature/13-ci-preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | orchestration ; décisions de l'utilisateur notées (CI d'abord, VPS plus tard, paiement factice gardé en préprod, aucune mise en ligne sans permission) ; passage à `RateLimiterFactoryInterface` (dépréciation Symfony 7.3) ; `COMPOSE_PROFILES=mailpit` ; fiche et mémoire |
| devops | sonnet (Sonnet 5.5) | CI (`tests` + `image-preprod`), `compose.preprod.yaml`, `Dockerfile.prod` multi-stage, nginx de préprod, images épinglées ; séquence CI rejouée en local (323 tests), actionlint OK, préprod testée en local puis supprimée |
| auditeur-securite | opus (Claude Opus 5.5) | audit de la CI et de la préprod : 0 haute, 4 moyennes (M1 proxy de confiance `REMOTE_ADDR`, M2 `TRUSTED_PROXIES` vide, M3 préprod publique, M4 paiement factice par défaut dans l'image), 7 basses, 7 infos |
| devops | sonnet | corrections M1–M4, B1–B7, I1, I3–I5 ; vérifiées en local sur 127.0.0.1 uniquement, puis `down -v` ; stack de dev reconstruite |
| redacteur-docs | haiku (Claude Haiku 5.5) | `github-actions.md`, `vps-preprod.md`, mises à jour de `docker-setup.md`, `overview.md`, `README.md` ; écart Mailpit signalé |
| verificateur | haiku (Claude Haiku 5.5) | lints, `schema:validate`, PHPUnit, `compose config` dev et préprod : OK |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `.github/workflows/ci.yaml` — créé
- `compose.preprod.yaml` — créé
- `docker/Dockerfile.prod` — créé
- `docker/php/php.prod.ini` — créé
- `docker/php/php-fpm.prod.conf` — créé
- `docker/nginx/preprod.conf` — créé
- `docker/nginx/security-headers.conf` — créé
- `.env.preprod.dist` — créé
- `.dockerignore` — créé
- `docs/devops/github-actions.md` — créé
- `docs/devops/vps-preprod.md` — créé
- `.gitignore` — modifié
- `.env` — modifié
- `config/packages/framework.yaml` — modifié
- `compose.yaml` — modifié
- `docker/php/Dockerfile` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `docs/devops/docker-setup.md` — modifié
- `docs/architecture/overview.md` — modifié
- `README.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- CI à chaque push et pull request : `composer validate`, `install`, `audit`, lints, migrations sur MariaDB 11.4 éphémère, `schema:validate`, PHPUnit ; construction des images de préprod. Actions épinglées par SHA, `contents: read`, aucun secret.
- Préprod générique : image de production (`--no-dev`, cache préchauffé, opcache, racine non inscriptible, `FAKE_PAYMENT_ENABLED=0` dans l'image, `1` imposé par la préprod), réseau `172.30.0.0/24` et `TRUSTED_PROXIES=172.30.0.1` obligatoire, `trusted_headers` limités, base sans port, pas de phpMyAdmin, Mailpit par défaut via `COMPOSE_PROFILES`, migrations à la demande (profil `deploy`), secrets vides dans le modèle.
- nginx de préprod : en-têtes de sécurité répétés dans les locations, `noindex` + `robots.txt`, HSTS derrière HTTPS, CSP en Report-Only, `/media/cache/` limité aux images.
- Images épinglées (dev et préprod), nginx 1.28.3.
- Documentation : CI, procédure VPS générique (consigne « jamais en ligne sans permission » en tête), premier admin, checklist d'ouverture.

## Raison

Étape 13 de `PLAN.md` (CI et préproduction) et `CLAUDE.md` §5.1 (CI, audit avant préproduction). Pas de VPS : configuration générique, rien n'a été mis en ligne.

## Vérification

`verificateur` : **OK** — `composer validate`, lints conteneur/Twig (19)/YAML (32), `doctrine:schema:validate`, PHPUnit 323 tests, 1585 assertions, 0 ignoré ; `compose config` dev et préprod OK, refus sans variables obligatoires, `mailer` actif via `COMPOSE_PROFILES`. CI GitHub non encore exécutée (premier push).

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, Décisions (étape 13, mise en ligne soumise à permission, notes/avis pour plus tard).

## Message de commit proposé

```
feat: CI GitHub Actions et préproduction Docker générique durcie (image de production, proxy de confiance, en-têtes nginx, migrations à la demande, images épinglées) et documentation (étape 13)
```
