# Création de la base de dev et chargement des fixtures

- **Date** : 2026-12-26 07:23
- **Branche** : main

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | migrations, fixtures, contrôles, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Base `app` : elle existait déjà mais était vide ; 6 migrations appliquées (jusqu'à `Version20261214143823`).
- Fixtures chargées : 38 produits, 49 images de galerie, 12 utilisateurs, aucune commande.
- Le site répondait 500 (CSS Tailwind non compilé) car `docker/tailwind/install.sh` n'était pas exécutable sur ce poste : `chmod +x` puis `docker compose restart tailwind` (rien à committer, `core.fileMode=false`).

## Raison

Nouveau clone : base de dev vide.

## Vérification

Sans objet (aucun code modifié). `doctrine:schema:validate` : OK ; `/`, `/instruments`, `/en/`, `/es/`, `/connexion` : 200.

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise).

## Message de commit proposé

```
docs: fiche de création de la base de dev et des fixtures
```
