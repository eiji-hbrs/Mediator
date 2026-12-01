# Mise à jour de CLAUDE.md et de la mémoire du projet

- **Date** : 2026-12-01 14:19
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Analyse du dépôt (`/init`), propositions validées par l'utilisateur, modification de `CLAUDE.md` et `.claude/MEMORY.md`, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-01_14-19_Mise-a-jour-CLAUDE-et-memoire.md` — créé

## Résumé des changements

- `CLAUDE.md` §1 : ajout du domaine (instruments à corde pincée) et des documents de cadrage (cahier des charges, `PLAN.md`).
- `CLAUDE.md` §3 : note WSL / Windows pour lancer `docker compose` via `wsl -d Ubuntu-22.04 --cd ...` (non testée).
- `CLAUDE.md` §5.1 : nouvelle section sécurité et qualité reprise du cahier des charges (rôles, CSRF, uploads, audits, tests obligatoires, CI, `/code-review`).
- `.claude/MEMORY.md` : décisions de l'étape 0 (instruments, public cible, langues) déplacées de « Points ouverts » vers « Décisions » ; « Point de reprise » corrigé (branche `main`, état réel) ; tâche de vérification de la note WSL ajoutée ; point ouvert sur l'entité catégorie / type d'instrument.

## Raison

La mémoire contredisait le `README.md` (choix de l'étape 0 marqués « à définir » alors qu'ils sont tranchés depuis le commit `e512d7b`), et le point de reprise citait une branche et des fiches inexistantes. `CLAUDE.md` ne mentionnait ni le domaine, ni le cahier des charges, ni ses exigences de sécurité et de qualité.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions », « Points ouverts ».

## Message de commit proposé

```
docs: compléter CLAUDE.md (domaine, cadrage, WSL, sécurité) et mettre à jour la mémoire
```
