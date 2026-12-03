# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-03 10:55** — Branche `feature/04-modele-donnees`. Étape 4 faite et vérifiée OK, **rien de commité**.
  - Étapes 1 à 3 fusionnées dans `main` et poussées (`956eb4a`, puis `0cc2672` qui retire `assets/vendor/` du suivi).
  - Étape 4 : ADR 0001 acceptée, `docs/architecture/database-schema.md`, enums `OrderStatus`/`InstrumentFamily`, entités `User`, `Product`, `Order` (table `customer_order`), `OrderItem`, embarquable `ShippingAddress`, repositories, migration unique `Version20261203093730` appliquée (`down()` testé). Voir `documentation-dev/2026-12-03_10-55_Modele-de-donnees.md`.
  - Base `app` : 4 tables + `doctrine_migration_versions`, vides (pas encore de fixtures).
  - Prochaine étape : committer l'étape 4 (sans `.claude/settings.local.json`), puis étape 5 (factories et données de démo, agent `testeur`). Ne rien lancer sans demande explicite de l'utilisateur.

## À faire

- [x] Créer la stack Docker de dev — agent `devops` (2026-12-01)
- [x] Corriger la note WSL de `CLAUDE.md` §3 (`--cd '~/TP-mediator'`) (2026-12-01)
- [ ] Ne pas committer `.claude/settings.local.json` ni le fichier parasite `nul` à la racine
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-12-01)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, `ux-twig-component`, `ux-live-component`, `workflow`, fixtures + Foundry) — agent `dev-symfony` (2026-12-03)
- [x] Pousser `feature/03-DevOps-Install-Docker`, la fusionner dans `main` (étapes 1 à 3) et retirer `assets/vendor/` du suivi (2026-12-03)
- [x] Étape 4 : modèle de données (ADR 0001, entités, migration initiale) — `architecte`, `dev-symfony`, `migrations`, `verificateur` OK (2026-12-03)
- [ ] Étape 5 : décider du sort des squelettes vides `src/DataFixtures/AppFixtures.php` et `src/Story/AppStory.php`
- [ ] Tests à écrire (`testeur`) : total de `Order`, snapshot `OrderItem`, `addItem()` refusé hors `cart`, enum ↔ places du workflow, unicité de l'email, seul le workflow appelle `setWorkflowMarking()`
- [ ] Ajouter `.claude/settings.local.json` à `.gitignore` (à valider)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **instruments à corde pincée** — lyre, ukulélé, luth, guitare (classique, électrique, basse), harpe (source : `README.md`, commit `e512d7b`).
- Public cible : passionnés de musique et connaisseurs (source : `README.md`).
- Langues de la future traduction : anglais, néerlandais, espagnol (source : `README.md`).
- Modèle de données (ADR 0001, `docs/architecture/database-schema.md`) : UUIDv7 affecté au constructeur pour toutes les entités (BINARY(16) sur MariaDB 11.4) ; montants `int` unsigned en centimes ; `OrderItem` readOnly (snapshot) ; table `customer_order` ; statut écrit seulement par le workflow via `setWorkflowMarking()` (pas de `setStatus()`) ; stock par UPDATE atomique conditionnel dans la transaction de `pay` + `#[ORM\Version]` sur `Order` (2026-12-03).
- Options du modèle validées (ADR 0001, 2026-12-03) : Q1 enum `InstrumentFamily` (pas d'entité `Category`) ; Q2 adresse `ShippingAddress` embarquée dans `Order` ; Q3 URL `/produit/{uuid}/{slug}` (slug décoratif, 301) ; Q4 référence `CMD-AAAAMMJJ-XXXXXX` ; Q5 Vich `delete_on_update`/`delete_on_remove` à false ; Q6 prix TTC sans TVA ventilée ; Q7 compte obligatoire pour commander.

## Points ouverts

