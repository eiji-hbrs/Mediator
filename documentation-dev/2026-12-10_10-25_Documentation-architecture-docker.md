# Étape 12 — Documentation d'architecture, Docker et schéma BDD

- **Date** : 2026-12-10 10:25
- **Branche** : feature/12-qualite

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | orchestration ; correction du nombre de services dans `README.md` ; rédaction de la fiche et de la mémoire |
| redacteur-docs | haiku (Claude Haiku 5.5) | création de `overview.md` et `docker-setup.md`, mise à jour de `database-schema.md` (graphe du workflow vérifié par `workflow:dump`), section « Documentation » du README ; 10 écarts signalés |
| session principale | opus (Claude Opus 5.5) | correction des écarts à la demande de l'utilisateur : `CLAUDE.md` (§1, §2.1, note WSL §3, §9), `composer.json` `php >=8.5` + `composer update --lock` |
| verificateur | haiku (Claude Haiku 5.5) | `composer validate`, `check-platform-reqs`, lints, PHPUnit 307 tests : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/overview.md` — créé
- `docs/devops/docker-setup.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `README.md` — modifié
- `CLAUDE.md` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `overview.md` : modules, découpage de `src/`, parcours d'une commande (diagramme Mermaid), sécurité, liens vers les ADR.
- `docker-setup.md` : 6 services, ports sur `127.0.0.1`, `PMA_PORT`, init MariaDB, premier lancement sur un clone neuf, worker, recréation de nginx, uploads, commandes, note WSL.
- `database-schema.md` : aligné sur le code (`shipping_in_cents`, `product_brand`, `messenger_messages`, plafonds, transitions réelles, graphe `stateDiagram-v2`, liste des 4 migrations).
- `README.md` : section « Documentation » ; « 6 services » (ajout de `worker`).
- Écarts corrigés ensuite : `CLAUDE.md` (état du dépôt, « Six services », chemin WSL actuel `/home/usawa/Mediator`, §9) ; `composer.json` `"php": ">=8.5"` (lock : seuls `content-hash` et `platform.php` changent).
- Écarts signalés, laissés tels quels (la documentation suit le code) : `cancel` seulement depuis `pending_payment` (l'ancien schéma l'autorisait depuis `cart`) ; pas de `Count(min: 1)` sur `Order::items` ni de plafond 99 sur `OrderItem::quantity` ; `docs/devops/github-actions.md` et `vps-preprod.md` à rédiger à l'étape 13.

## Raison

Étape 12 du `PLAN.md` : documentation de référence (`CLAUDE.md` §9).

## Vérification

`verificateur` : **OK** après la correction de `composer.json` — `composer validate`, `check-platform-reqs` (PHP 8.5.13), lints conteneur/Twig/YAML, PHPUnit 307 tests, 1453 assertions. Documentation : graphe comparé à `workflow:dump order_process`, liens relatifs vérifiés par `redacteur-docs`.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire (tâches de documentation cochées, écarts à trancher).

## Message de commit proposé

```
docs: documentation d'architecture, Docker et schéma BDD (étape 12), CLAUDE.md à jour et PHP 8.5 minimum dans composer.json
```
