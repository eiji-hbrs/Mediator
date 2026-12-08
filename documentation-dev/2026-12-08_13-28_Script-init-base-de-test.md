# Script d'init MariaDB pour la base de test

- **Date** : 2026-12-08 13:28
- **Branche** : main (à déplacer sur une branche avant commit, par ex. `feature/base-de-test`)

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | orchestration, démarrage de Docker Desktop, exécution du script sur le conteneur en place, contrôle des droits, rédaction de la fiche |
| devops | sonnet | écriture du script d'init et du montage dans `compose.yaml` ; non exécuté (Docker arrêté à ce moment) |
| verificateur | haiku | `docker compose config`, migrations `--env=test`, PHPUnit, linters, contrôle LF/exécutable : OK |

**Échecs et reprises** : Docker Desktop était arrêté au début. `devops` a écrit les fichiers sans les exécuter, puis la session principale a démarré Docker Desktop et exécuté le script.

## Fichier(s) modifié(s)

- `docker/mariadb/docker-entrypoint-initdb.d/01-test-database.sh` — créé
- `compose.yaml` — modifié
- `documentation-dev/2026-12-08_13-28_Script-init-base-de-test.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Script `sh` idempotent : crée `<MARIADB_DATABASE>_test` (`app_test`, utf8mb4) et donne à `MARIADB_USER` tous les droits sur le motif `app\_test%`, ce qui couvre aussi les suffixes ParaTest. Les variables sont lues dans l'environnement du conteneur.
- `compose.yaml` : le dossier est monté en lecture seule sur `/docker-entrypoint-initdb.d` du service `database`.
- Exécution automatique uniquement à la création d'un volume vide. Sur un volume existant, il faut lancer `docker compose exec database sh /docker-entrypoint-initdb.d/01-test-database.sh`. Le script a été lancé de cette façon sur le volume de dev, qui a été conservé.

## Raison

La base `app_test` utilisée par PHPUnit (`dbname_suffix: '_test…'`) avait été créée à la main. Elle se recrée maintenant sans intervention, que le poste soit neuf ou que le volume soit recréé.

## Vérification

Verdict de `verificateur` : **OK**. Compose valide ; `app_test` présente et migrée (`Version20261203104808`) ; PHPUnit 30 tests et 523 assertions ; `lint:container`, `lint:twig` (4 fichiers) et `lint:yaml` (32 fichiers) OK ; script en LF, `-rwxr-xr-x`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » réécrit, tâche « base de test reproductible » cochée ; décision ajoutée : les noms de modèles actuels d'`AppStory` sont conservés.

## Message de commit proposé

```
feat: script d'init MariaDB créant la base de test app_test et ses droits
```
