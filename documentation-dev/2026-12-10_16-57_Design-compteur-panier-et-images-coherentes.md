# Étape 14 — Compteur du panier au retour arrière, vignettes, images cohérentes, cartes sans recadrage

- **Date** : 2026-12-10 16:57
- **Branche** : feature/14-design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | analyse des journaux nginx, questions à l'utilisateur ; filtre Liip `product_card` (inset 600×600) et cartes en `object-contain` ; mémoire ; fiche |
| debogueur | opus (Opus 5.5) | compteur faux = pages restaurées par « Précédent » (bfcache / cache HTTP) → contrôleur Stimulus `live-refresh` ; vignettes dans le panier, le checkout et le détail de commande ; 653 tests OK |
| testeur | sonnet (Sonnet 5.5) | images principales cohérentes pour tous les produits (plus de vignette générée ni de produit sans image), appliqué en base de dev par SQL sans recharger les fixtures ; tests du repli « aucune image » ; 654 tests OK |
| verificateur | haiku (Claude Haiku 5.5) | `tailwind:build`, lints, schéma, PHPUnit seul, images `product_card` en 200, contrôleur servi — OK |

**Échecs et reprises** : aucun. Le serveur renvoyait déjà le bon compteur (rejeu HTTP) ; la cause est côté navigateur, le correctif n'a pas pu être testé en navigateur headless — recette faite par l'utilisateur (« c'est bon j'ai vérifié »).

## Fichier(s) modifié(s)

- `assets/controllers/live_refresh_controller.js` — créé
- `templates/components/CartCounter.html.twig` — modifié
- `templates/components/CartLive.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `templates/catalog/_card.html.twig` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `src/Story/AppStory.php` — modifié
- `tests/Twig/CartCompteurEtVignettesTest.php` — créé
- `tests/Story/AppStoryTest.php` — modifié
- `tests/Controller/PagesPubliquesTest.php` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Compteur du panier** : `live-refresh` relance le rendu de `CartCounter` et `CartLive` quand la page revient de l'historique (`pageshow` persisted ou navigation `back_forward`).
- **Vignettes** : panier, récapitulatif du checkout et détail de commande (snapshot `productImage`), avec repli ♪.
- **Images de démo** : guitare classique, luth renaissance, ukulélé concert → vue `detail` de leur sous-type ; ukulélé baryton → `ukulele_tenor-face2` ; Rivage → `guitare_electrique-face` ; plus aucun produit sans image (`PRODUIT_SANS_IMAGE` supprimée). Base de dev mise à jour par SQL (UUID inchangés).
- **Cartes** : filtre `product_card` (inset, instrument entier) affiché en `object-contain` sur fond blanc.
- Inutilisés mais conservés : vignettes générées `fixtures/images/<famille>-<n>.jpg`, `fixtures/generate-demo-images.php` (encore copiées par `AppStory::copierImages()`).

## Raison

Recette navigateur de l'utilisateur : compteur faux hors des fiches, images manquantes ; demandes « remplace les images qui n'apparaissent pas par des images cohérentes » et accord pour afficher l'instrument entier sur les cartes.

## Vérification

`verificateur` : **OK** — `tailwind:build`, `lint:container`, `lint:twig` (31), `lint:yaml` (33), schéma dev et test, PHPUnit 654 tests, 3856 assertions, 16 images de `/instruments` en `product_card` 200, `live_refresh_controller` servi. Recette navigateur de l'utilisateur : OK.

## Message de commit proposé

```
fix: compteur du panier rafraîchi au retour arrière, vignettes dans le panier, le checkout et la commande, images de démo cohérentes pour tous les produits, cartes sans recadrage
```
