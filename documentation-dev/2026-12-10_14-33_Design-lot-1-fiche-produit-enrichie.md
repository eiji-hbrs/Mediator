# Étape 14 — Lot 1 : modèle de la fiche produit enrichie (et images du design)

- **Date** : 2026-12-10 14:33
- **Branche** : feature/14-design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | images de l'export Stitch réencodées (hero, familles) ; `.gitignore` des `code.html` ; décisions notées (galeries de démo, ordre des lots 4–5 avant 2–3) ; `Assert\NotNull` sur les éléments de `highlights`/`specifications` ; fiche |
| dev-symfony | sonnet | `ProductImage`, contrainte partagée `ProductImageFile`, champs `reference`/`summary`/`origin`/`highlights`/`specifications`, `InstrumentGroup`, méthodes du dépôt, factory, champ `reference` au back-office |
| migrations | sonnet (Sonnet 5.5) | `Version20261210132104` non destructive (backfill des références et JSON), aller-retour OK, dev et test migrés |
| testeur | sonnet (Sonnet 5.5) | tests du lot 1 ; 452 tests OK ; faiblesse signalée (élément `null` accepté) |
| verificateur | haiku (Claude Haiku 5.5) | lints, `schema:validate` dev et test, migrations à jour, PHPUnit : OK |

**Échecs et reprises** : 2 tests de `ProductTest` en échec après la migration (référence absente du produit de test), corrigés par `testeur` ; élément `null` accepté dans les listes, corrigé par la session principale.

## Fichier(s) modifié(s)

- `src/Entity/ProductImage.php` — créé
- `src/Repository/ProductImageRepository.php` — créé
- `src/Validator/ProductImageFile.php` — créé
- `src/Enum/InstrumentGroup.php` — créé
- `src/Entity/Product.php` — modifié
- `src/Enum/InstrumentFamily.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Factory/ProductFactory.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `migrations/Version20261210132104.php` — créé
- `tests/Entity/ProductTest.php` — modifié
- `tests/Controller/Admin/ProductCrudTest.php` — modifié
- `tests/Support/FichiersImageTrait.php` — créé
- `tests/Validator/ProductImageFileTest.php` — créé
- `tests/Entity/ProductImageTest.php` — créé
- `tests/Entity/ProductFicheEnrichieTest.php` — créé
- `tests/Entity/ProductPersistanceTest.php` — créé
- `tests/Enum/InstrumentGroupTest.php` — créé
- `tests/Repository/ProductRepositoryTest.php` — créé
- `assets/images/accueil/hero.jpg` — créé
- `assets/images/familles/lyre.jpg` — créé
- `assets/images/familles/ukulele.jpg` — créé
- `assets/images/familles/luth.jpg` — créé
- `assets/images/familles/guitare.jpg` — créé
- `assets/images/familles/harpe.jpg` — créé
- `.gitignore` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Galerie `ProductImage` (≤ 5 par produit, ordonnée, mêmes contrôles d'upload que l'image principale, suppression en cascade).
- `Product` : référence unique normalisée, résumé, origine, points forts (≤ 6) et caractéristiques (≤ 20) en JSON validé.
- `InstrumentGroup` (5 groupes pour 7 familles) ; requêtes catalogue, produits similaires, marques par famille.
- Migration non destructive ; références provisoires `HEX(id)` jusqu'aux fixtures du lot 3.
- Images hero et familles issues de l'export Stitch de l'utilisateur, réencodées sans métadonnées ; pages `code.html` non versionnées.

## Raison

ADR 0004 (D1–D4, D8, D9) : fiche produit du design, choix de l'utilisateur « ajouter les champs ».

## Vérification

`verificateur` : **OK** — `tailwind:build`, lints, `schema:validate` dev et test, 0 migration en attente, PHPUnit 454 tests, 1782 assertions.

## Mémoire

`.claude/MEMORY.md` : images du design, ordre des lots, point de reprise.

## Message de commit proposé

```
feat: fiche produit enrichie — galerie ProductImage, référence unique, résumé, origine, points forts, caractéristiques, groupes d'instruments, migration et tests (étape 14, lot 1)
```
