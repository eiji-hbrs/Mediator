# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-01 15:43** — Branche `feature/03-DevOps-Install-Docker`. Étapes 1 et 2 faites et vérifiées OK, rien de commité.
  - Étape 1 : stack Docker (`compose.yaml`, `docker/`), démarrée.
  - Étape 2 : squelette Symfony 7.4.25 LTS avec les paquets webapp (Flex Docker désactivé). Doctrine est connecté à MariaDB. `http://localhost:8000` affiche « Welcome to Symfony! » (404 faute de route).
  - Prochaine étape : installer les bundles de la stack (Vich, Liip, EasyAdmin 5, `ux-twig-component`, `ux-live-component`, fixtures + Foundry) selon `PLAN.md`.

## À faire

- [x] Créer la stack Docker de dev — agent `devops` (2026-12-01)
- [x] Corriger la note WSL de `CLAUDE.md` §3 (`--cd '~/TP-mediator'`) (2026-12-01)
- [ ] Ne pas committer `.claude/settings.local.json` ni le fichier parasite `nul` à la racine
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-12-01)
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, `ux-twig-component`, `ux-live-component`, fixtures + Foundry) ; `ux-turbo` est déjà installé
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

## Points ouverts

- Catégorie ou type d'instrument comme entité à part : **à décider** à l'étape 4 (`architecte`) — ne pas inventer.
