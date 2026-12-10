# Étape 14 — Lot 2 : back-office de la fiche produit enrichie

- **Date** : 2026-12-10 15:11
- **Branche** : feature/14-design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| admin-crud | haiku (Claude Haiku 5.5) | formulaire produit à onglets (Général, Fiche, Galerie, Stock), `LabelValueType`, `ProductImageType`, 9 tests — OK |
| session principale | opus (Claude Opus 5.5) | essai puis retrait, à la demande de l'utilisateur, d'un classement de `/maisons` par type (« remets comme avant ») ; correction des 2 bugs signalés par `testeur` ; test de non-régression ; fiche |
| testeur | sonnet (Sonnet 5.5) | 20 tests (galerie, bornes, uploads refusés, stock, accès, rendu public) ; 2 bugs signalés |
| verificateur | haiku (Claude Haiku 5.5) | lints, `schema:validate` dev et test, PHPUnit 554 tests, 3 passages stables de la galerie, aucun fichier résiduel — OK |

**Échecs et reprises** :
- Bug 1 : position de galerie vide refusée (422) — `empty_data` entier au lieu de `'0'` dans `ProductImageType`. Corrigé.
- Bug 2 : remplacement d'une image dans la même seconde que la dernière modification non enregistré (colonne `updated_at` à la seconde : Doctrine ne voyait aucun changement, Vich n'écrivait pas le fichier, succès apparent). `setImageFile()` de `Product` et `ProductImage` avance désormais `updatedAt` d'au moins 1 s. Contournement retiré du test, test unitaire ajouté.
- `/maisons` : classement par type d'instrument ajouté puis retiré à la demande de l'utilisateur ; page revenue à l'identique.

## Fichier(s) modifié(s)

- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Form/Admin/LabelValueType.php` — créé
- `src/Form/Admin/ProductImageType.php` — créé
- `src/Entity/Product.php` — modifié
- `src/Entity/ProductImage.php` — modifié
- `tests/Controller/Admin/ProductFicheAdminTest.php` — créé
- `tests/Controller/Admin/ProductGalerieAdminTest.php` — créé
- `tests/Entity/ProductImageTest.php` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Back-office produit en onglets : Général (nom, marque, type, prix en centimes, image principale), Fiche (référence, origine, résumé, description, points forts ≤ 6, caractéristiques ≤ 20 en paires libellé/valeur), Galerie (≤ 5 images, texte alternatif, position), Stock (ajustement +/− à jeton inchangé).
- Galerie soumise aux mêmes contrôles d'upload que l'image principale.
- Limites connues : en liste et en détail, points forts, caractéristiques et galerie n'affichent qu'un nombre ; une image retirée de la galerie laisse son fichier sur disque (ADR 0001 Q5).

## Raison

ADR 0004, § Conséquences « Back-office ».

## Vérification

`verificateur` : **OK** — `tailwind:build`, lints (26 Twig, 33 YAML), `schema:validate` dev et test, PHPUnit 554 tests, 2206 assertions, `ProductGalerieAdminTest` stable sur 3 passages, aucun fichier de test résiduel, `/`, `/instruments`, `/maisons` en 200.

## Message de commit proposé

```
feat: back-office de la fiche produit enrichie (onglets, points forts, caractéristiques, galerie) et correctifs (position vide, remplacement d'image dans la même seconde) (étape 14, lot 2)
```
