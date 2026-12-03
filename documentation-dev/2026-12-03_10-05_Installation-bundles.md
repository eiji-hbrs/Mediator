# Étape 3 — Installation des bundles de la stack

- **Date** : 2026-12-03 10:05
- **Branche** : feature/03-DevOps-Install-Docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | état du dépôt et des branches, simulation des fusions (`git merge-tree`, sans conflit), orchestration, rédaction de la fiche et de la mémoire |
| dev-symfony | sonnet (Sonnet 5.5) | installation et configuration des bundles — terminé |
| verificateur | haiku (Haiku 5.5) | contrôle de l'installation : OK |

**Échecs et reprises** :
- `dev-symfony` s'est arrêté une première fois sans rendre son compte rendu ; relancé par la session principale, il a terminé et rendu son compte rendu.
- `dev-symfony` a abîmé `config/bundles.php` avec un `sed` en cours de route, puis l'a corrigé ; `verificateur` a confirmé la syntaxe (`php -l`) et l'absence de doublon.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié (recettes)
- `importmap.php` — modifié (recettes)
- `assets/controllers.json` — modifié (recettes)
- `phpunit.dist.xml` — modifié (recettes)
- `config/packages/vich_uploader.yaml` — créé (à la main)
- `config/packages/liip_imagine.yaml` — créé (à la main)
- `config/routes/liip_imagine.yaml` — créé (à la main)
- `config/packages/twig_component.yaml` — créé (recette)
- `config/packages/workflow.yaml` — créé (recette)
- `config/packages/zenstruck_foundry.yaml` — créé (recette)
- `config/routes/easyadmin.yaml` — créé (recette)
- `config/routes/ux_live_component.yaml` — créé (recette)
- `src/DataFixtures/AppFixtures.php` — créé (recette, `declare(strict_types=1);` ajouté)
- `src/Story/AppStory.php` — créé (recette, `declare(strict_types=1);` ajouté)

## Résumé des changements

- **Paquets** (deux `composer require` dans le conteneur `php`) :
  - `vich/uploader-bundle` 3.0.0, `liip/imagine-bundle` 2.19.0 ;
  - `easycorp/easyadmin-bundle` 5.10.4 ;
  - `symfony/ux-twig-component` 3.8.0, `symfony/ux-live-component` 3.8.1 ;
  - `symfony/workflow` 7.4.24 ;
  - en `--dev` : `doctrine/doctrine-fixtures-bundle` 4.3.1, `zenstruck/foundry` 2.17.1.
- **Vich** : driver `orm`, mapping `products` → `public/uploads/products`, URI `/uploads/products`, `SmartUniqueNamer`.
- **Liip** : driver `gd` (imagick absent du conteneur), filtres `product_thumb` (300×300) et `product_detail` (800×800).
- **Workflow** : paquet seul, pas de définition `order_process` (étape 9).
- **EasyAdmin** : recette seule, pas de Dashboard (étape 11).
- **Recettes ignorées** : celles de Vich et Liip (dépôt `recipes-contrib`, `allow-contrib` à `false`), d'où leur configuration écrite à la main ; celle de `symfony/security-csrf` (conflit de versions, déjà signalé à l'étape 2).
- `.env`, `compose.yaml` et `docker/php/Dockerfile` inchangés, pas de `compose.override.yaml`.

## Raison

Étape 3 de `PLAN.md`, préalable au modèle de données (étape 4).

## Vérification

Verdict de `verificateur` : **OK**.
- `composer validate` : OK ; fixtures et Foundry dans `require-dev`, et en `dev`/`test` seulement dans `bundles.php`.
- `cache:clear`, `lint:container`, `lint:twig` (1 fichier), `lint:yaml` (32 fichiers) : OK.
- Routes `liip_imagine_filter`, `liip_imagine_filter_runtime` et `ux_live_component` présentes ; `debug:config` de Vich et Liip conforme.
- `php bin/phpunit` : exit 0, aucun test (tests à écrire aux étapes suivantes).

Points ouverts :
- Les fusions dans `main` (branches `02` et `03`) ne sont pas faites : `main` est toujours sur `75d2ffc`.
- `.claude/settings.local.json` : non suivi, à exclure du commit.
- `AppFixtures` et `AppStory` sont des squelettes vides : à garder ou supprimer à l'étape 4/5.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » et « À faire ».

## Message de commit proposé

```
feat: installer les bundles de la stack (Vich, Liip, EasyAdmin 5, UX, Workflow, Foundry)
```
