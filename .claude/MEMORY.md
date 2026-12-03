# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-03 10:10** — Branche `feature/03-DevOps-Install-Docker`. Étapes 1 et 2 commitées (`a2ebb37`, poussé) ; étape 3 vérifiée OK et commitée sur la même branche (`e3850ad`, **pas encore poussé** ; message à corriger avant le push : il parle de « docker » au lieu des bundles).
  - Étapes 1 et 2 : stack Docker et squelette Symfony 7.4.25 LTS (PHP 8.5.13), voir fiches du 2026-12-01.
  - Étape 3 : bundles installés (Vich 3, Liip 2.19 en `gd`, EasyAdmin 5.10, UX Twig/Live 3.8, Workflow 7.4, fixtures + Foundry en dev). Vich et Liip configurés à la main (recettes contrib ignorées). Voir `documentation-dev/2026-12-03_10-05_Installation-bundles.md`.
  - Branches : `main` (`75d2ffc`) n'a encore reçu ni `featured/02-repare-with-doctor` ni `feature/03-DevOps-Install-Docker` (`03` contient `02`). `75d2ffc` versionne `assets/vendor/` par erreur : à retirer du suivi (`git rm -r --cached assets/vendor`) lors de la fusion.
  - Base `app` (MariaDB, volume `tp-mediator_database_data`) : vide, aucune migration — normal avant l'étape 4.
  - Prochaine étape : pousser `feature/03-DevOps-Install-Docker`, la fusionner dans `main` (avec `git rm -r --cached assets/vendor`), puis étape 4 (modèle de données, `architecte`).

## À faire

- [x] Créer la stack Docker de dev — agent `devops` (2026-12-01)
- [x] Corriger la note WSL de `CLAUDE.md` §3 (`--cd '~/TP-mediator'`) (2026-12-01)
- [ ] Ne pas committer `.claude/settings.local.json` ni le fichier parasite `nul` à la racine
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-12-01)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, `ux-twig-component`, `ux-live-component`, `workflow`, fixtures + Foundry) — agent `dev-symfony` (2026-12-03)
- [ ] Pousser `feature/03-DevOps-Install-Docker`, la fusionner dans `main` (étapes 1 à 3) et retirer `assets/vendor/` du suivi
- [ ] Étape 4 : décider du sort des squelettes vides `src/DataFixtures/AppFixtures.php` et `src/Story/AppStory.php`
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
