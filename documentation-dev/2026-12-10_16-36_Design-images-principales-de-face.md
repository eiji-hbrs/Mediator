# Étape 14 — Images principales des produits de démo : photos Stitch de face

- **Date** : 2026-12-10 16:36
- **Branche** : feature/14-design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | diagnostic (« le site dit qu'il y a une erreur » : onglet `/instruments` périmé après rechargement des fixtures ; « les images ne sont pas intégrées » : images principales restées en vignettes générées) ; consigne « photos de face » relayée ; choix soumis à l'utilisateur (option C) ; mémoire ; fiche |
| testeur | sonnet (Sonnet 5.5) | `AppStory` : image principale = vue `face` Stitch du sous-type, galerie = autres vues ; test ajouté ; suite 649 tests OK ; fixtures rechargées |
| verificateur | haiku (Claude Haiku 5.5) | `lint:container`, schéma dev et test, PHPUnit seul, 18 URL d'images en 200, aucun fichier de test dans `uploads/` — OK |

**Échecs et reprises** : une première passe (« première vue disponible ») a été remplacée par la règle « toujours la vue de face » demandée par l'utilisateur en cours de travail.

## Fichier(s) modifié(s)

- `src/Story/AppStory.php` — modifié
- `tests/Story/AppStoryTest.php` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Image principale des produits de démo = photo Stitch **de face** du sous-type (`demo-galerie-<type>-face.jpg`) ; harpe celtique : vue `profil` (trois-quarts face) ; jamais de vue de dos.
- Sous-types sans vue de face (guitare classique, luth renaissance, ukulélé concert) et ukulélé baryton : vignette générée conservée (choix C de l'utilisateur).
- Galerie = autres vues, sans doublon avec la principale.
- Un seul produit actif sans image : « Guitare électrique Rivage Pack Débutant » (`AppStory::PRODUIT_SANS_IMAGE`).
- Vignettes générées `lyre-*`, `basse-*`, `guitare_electrique-*`, `harpe-*` désormais inutilisées (conservées, inoffensives).

## Raison

Demande de l'utilisateur : intégrer les photos comme images principales, toujours de face.

## Vérification

`verificateur` : **OK** — `lint:container`, schéma dev et test, PHPUnit 649 tests, 3760 assertions, `/instruments` et ses 18 URL d'images en 200, `uploads/` sans fichier de test. Fixtures de dev rechargées par `testeur` (nouveaux UUID : l'utilisateur doit recharger ses pages et vider son panier).

## Message de commit proposé

```
feat: images principales des produits de démo issues des photos Stitch de face (vignettes générées pour les sous-types sans vue de face)
```
