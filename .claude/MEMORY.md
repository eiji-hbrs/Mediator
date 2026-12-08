# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-08 13:28** — Branche `main` (modifs non committées, à déplacer sur une branche, par ex. `feature/base-de-test`).
  - Étapes 1 à 6 dans `main` (`aa669aa` = PR #4, harpe chromatique Camac comprise ; 38 produits, 30 tests PHPUnit).
  - Base de test reproductible : `docker/mariadb/docker-entrypoint-initdb.d/01-test-database.sh` + montage dans `compose.yaml`, exécuté sur le volume existant, `verificateur` OK. Fiche `2026-12-08_13-28`.
  - Noms de modèles (« Aurore », « Mélusine »…) : vrais selon l'utilisateur, **conservés tels quels** (décision du 2026-12-08).
  - Prochaine étape : committer/PR la base de test, puis étape 7 (authentification, `dev-symfony` → `auditeur-securite`). Ne rien lancer sans demande explicite de l'utilisateur.

## À faire

- [x] Créer la stack Docker de dev — agent `devops` (2026-12-01)
- [x] Corriger la note WSL de `CLAUDE.md` §3 (`--cd '~/TP-mediator'`) (2026-12-01)
- [ ] Ne pas committer `.claude/settings.local.json` ni le fichier parasite `nul` à la racine
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-12-01)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, `ux-twig-component`, `ux-live-component`, `workflow`, fixtures + Foundry) — agent `dev-symfony` (2026-12-03)
- [x] Pousser `feature/03-DevOps-Install-Docker`, la fusionner dans `main` (étapes 1 à 3) et retirer `assets/vendor/` du suivi (2026-12-03)
- [x] Étape 4 : modèle de données (ADR 0001, entités, migration initiale) — `architecte`, `dev-symfony`, `migrations`, `verificateur` OK (2026-12-03)
- [x] Étape 5 : données de démo (factories, `AppStory`, images, premier test) — `testeur`, `verificateur` OK (2026-12-03)
- [x] Étape 6 : catalogue public + marque et sous-type (ADR 0002) d'après `Projet  Mediator (TI Mika).txt` — `dev-symfony`, `architecte`, `migrations`, `testeur`, `verificateur` OK (2026-12-03)
- [ ] Copier la marque dans le snapshot `OrderItem` ? — à trancher à l'étape 9 (ADR 0002)
- [x] Rendre la base de test reproductible : script d'init MariaDB (`docker/mariadb/`) qui crée `app_test` et donne les droits à `app` — agent `devops` (2026-12-08)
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
- Marque et sous-type (ADR 0002) : `Product::brand` texte `VARCHAR(80)` non nul (casse conservée, pas d'entité `Brand`) ; enum `InstrumentType` (16 cas, `family()`, un cas unique par famille de guitare), colonne `instrument_type` non nulle ; `instrument_family` conservée, écrite par `setInstrumentType()`, cohérence par `Assert\Callback` ; marques réelles, modèles inventés (2026-12-03). Noms de modèles actuels d'`AppStory` (« Aurore », « Mélusine »…) validés et conservés par l'utilisateur (2026-12-08).
- Modèle de données (ADR 0001, `docs/architecture/database-schema.md`) : UUIDv7 affecté au constructeur pour toutes les entités (BINARY(16) sur MariaDB 11.4) ; montants `int` unsigned en centimes ; `OrderItem` readOnly (snapshot) ; table `customer_order` ; statut écrit seulement par le workflow via `setWorkflowMarking()` (pas de `setStatus()`) ; stock par UPDATE atomique conditionnel dans la transaction de `pay` + `#[ORM\Version]` sur `Order` (2026-12-03).
- Options du modèle validées (ADR 0001, 2026-12-03) : Q1 enum `InstrumentFamily` (pas d'entité `Category`) ; Q2 adresse `ShippingAddress` embarquée dans `Order` ; Q3 URL `/produit/{uuid}/{slug}` (slug décoratif, 301) ; Q4 référence `CMD-AAAAMMJJ-XXXXXX` ; Q5 Vich `delete_on_update`/`delete_on_remove` à false ; Q6 prix TTC sans TVA ventilée ; Q7 compte obligatoire pour commander.

## Points ouverts

