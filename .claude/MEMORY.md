# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-01** — Branche `main` (2 commits : `06aadf5` initialisation, `e512d7b` choix dans le README). Dépôt toujours en pré-installation : documentation et configuration uniquement (`README.md`, `CLAUDE.md`, `PLAN.md`, `RESUME.md`, `PREREQUIS.md`, cahier des charges, `.gitattributes`, `.gitignore`, `.claude/`, `documentation-dev/`). Décisions de l'étape 0 reportées depuis le `README.md` (voir « Décisions »). `CLAUDE.md` complété (domaine, documents de cadrage, note WSL, §5.1 sécurité et qualité). Aucun squelette Symfony, aucun `compose.yaml`, aucun test. Prochaine étape : étape 1 (stack Docker, agent `devops`) de `PLAN.md`, sur une branche dédiée.

## À faire

- [ ] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [ ] Vérifier la note WSL de `CLAUDE.md` §3 (commandes `docker compose` lancées via `wsl -d Ubuntu-22.04 --cd ...` depuis Windows) dès que `compose.yaml` existe
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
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
