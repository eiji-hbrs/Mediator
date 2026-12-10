# Étape 14 — Lot 3 : données de démo enrichies (références, fiches, galeries)

- **Date** : 2026-12-10 15:21
- **Branche** : feature/14-design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| testeur | sonnet (Sonnet 5.5) | script de réencodage des photos Stitch, 42 images de galerie, `AppStory` enrichie, 6 tests ; suite 560 tests OK |
| verificateur | haiku (Claude Haiku 5.5) | lints, `schema:validate`, fixtures, PHPUnit, base (références, fichiers), HTTP (pages, 42 URL d'images) — OK |
| session principale | opus (Claude Opus 5.5) | consignes (photos Stitch pour les galeries, choix de l'utilisateur), contrôle, nettoyage d'un fichier `/tmp` laissé par `verificateur`, fiche |

**Échecs et reprises** : premier passage de `AppStoryTest` en échec (5 produits à 4 caractéristiques au lieu de 5 à 8) ; données corrigées dans `AppStory`.

## Fichier(s) modifié(s)

- `fixtures/generate-gallery-images.php` — créé
- `fixtures/images/galerie/*.jpg` (42 fichiers, ~3,9 Mo) — créé
- `src/Story/AppStory.php` — modifié
- `tests/Story/AppStoryTest.php` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- 38 produits inchangés (noms, marques, prix, stocks, descriptions) et enrichis : référence `MED-<CODE>-<NNN>`, résumé, origine (pays seul ; absente pour Kala, Ortega, Roosebeck, Muzikkon par doute), 4 points forts, 5 à 8 caractéristiques, galerie de 0 à 3 photos Stitch du même type (66 lignes `product_image`).
- États vides conservés : « Guitare classique 3/4 Élève » et « Guitare électrique Rivage Pack Débutant » (ni points forts ni caractéristiques) ; « Ukulélé baryton Récif » sans galerie (pas de photo de baryton) ; pas de galerie sans image principale.
- Écarts avec D16 (choix de l'utilisateur) : photos Stitch par type et par vue au lieu des variantes `demo-<famille>-1/2.jpg`, jusqu'à 3 images au lieu de 2.

## Raison

ADR 0004 D16, modifiée par la décision de l'utilisateur d'utiliser les photos d'instruments de l'export Stitch.

## Vérification

`verificateur` : **OK** — `tailwind:build`, lints, `schema:validate` dev et test, `fixtures:load` OK, PHPUnit 560 tests, 3209 assertions ; 42 JPEG ≤ 1200 px ; 38 références uniques ; tous les fichiers de galerie présents ; pages et 42 URL d'images en 200.

## Message de commit proposé

```
feat: données de démo enrichies — références MED, résumés, origines, points forts, caractéristiques et galeries issues de l'export Stitch (étape 14, lot 3)
```
