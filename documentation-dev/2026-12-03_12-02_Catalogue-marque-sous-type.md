# Étape 6 — Catalogue public, puis marque et sous-type des instruments (ADR 0002)

- **Date** : 2026-12-03 12:02
- **Branche** : feature/05-donnees-demo

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration ; lecture de `Projet  Mediator (TI Mika).txt` fourni par l'utilisateur et choix des options (marque, sous-type, ordre) avec lui ; contrôle de `InstrumentType` et `ProductFactory::brandsFor()` par rapport au fichier ; contrôle SQL des données chargées ; rédaction de la fiche et du point de reprise |
| dev-symfony | sonnet (Sonnet 5.5) | catalogue public (layout, liste filtrée et paginée, fiche produit, miniatures, 8 tests fonctionnels) — terminé |
| architecte | opus (Opus 5.5) | ADR 0002 marque et sous-type, mise à jour de `database-schema.md`, ligne « Décisions » de `MEMORY.md` — terminé |
| dev-symfony | sonnet (Sonnet 5.5) | enum `InstrumentType`, `brand` et `instrumentType` sur `Product`, affichage, `ProductFactory` — terminé |
| migrations | sonnet (Sonnet 5.5) | migration `Version20261203104808` (remplissage des lignes existantes), `down()` testé, base de test migrée — terminé |
| testeur | sonnet (Sonnet 5.5) | `AppStory` réécrite d'après le fichier (37 produits), tests `InstrumentType`, `Product`, story et catalogue — terminé |
| verificateur | haiku (Haiku 5.5) | contrôle de l'étape complète : OK |

**Échecs et reprises** : aucun. Le fichier source a été fourni pendant le premier passage de `dev-symfony` : l'utilisateur a choisi de laisser finir le catalogue puis d'ajouter marque et sous-type dans la même étape.

## Fichier(s) modifié(s)

- `src/Controller/CatalogController.php` — créé
- `src/Dto/CatalogQuery.php` — créé
- `src/Dto/ProductPage.php` — créé
- `src/Twig/CatalogExtension.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Enum/InstrumentType.php` — créé
- `src/Enum/InstrumentFamily.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Factory/ProductFactory.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/catalog/index.html.twig` — créé
- `templates/catalog/_card.html.twig` — créé
- `templates/catalog/show.html.twig` — créé
- `assets/styles/app.css` — modifié
- `migrations/Version20261203104808.php` — créé
- `tests/Controller/CatalogControllerTest.php` — créé
- `tests/Enum/InstrumentTypeTest.php` — créé
- `tests/Entity/ProductTest.php` — créé
- `tests/Story/AppStoryTest.php` — modifié
- `docs/architecture/decisions/0002-marque-et-sous-type.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_12-02_Catalogue-marque-sous-type.md` — créé

## Résumé des changements

- **Catalogue public** :
  - `/` (`app_catalog`) :
    - produits actifs seulement ;
    - filtre `?famille=` via `#[MapQueryString]` et DTO `readonly` (famille invalide → 404) ;
    - 12 produits par page, tri par nouveautés ;
    - badge « Rupture de stock ».
  - `/produit/{uuid}/{slug}` (`app_product_show`) :
    - chargement par UUID (`#[MapEntity]`) ;
    - 404 si inactif ou inconnu ;
    - 301 si le slug diffère.
  - Prix formatés par un filtre Twig, en arithmétique entière.
  - Layout AssetMapper sans CDN : bloc FrankenPHP/CDN retiré de `base.html.twig`.
  - Miniatures LiipImagine servies par Nginx, sans modifier sa configuration.
- **Marque et sous-type (ADR 0002)**, d'après le fichier `Projet  Mediator (TI Mika).txt` :
  - `brand` en `VARCHAR(80)`, obligatoire, casse conservée ;
  - enum `InstrumentType` (16 cas, `family()`, `forFamily()`), avec un cas unique par famille de guitare ;
  - `instrument_family` conservée, écrite par `setInstrumentType()` ; `setInstrumentFamily()` supprimé ;
  - cohérence vérifiée par `Assert\Callback` ;
  - affichage du sous-type et de la marque sur la carte et la fiche.
- **Migration** : colonnes ajoutées nullables, lignes existantes remplies (marque provisoire, sous-type par famille), puis passage en `NOT NULL`.
- **Données de démo** :
  - 37 produits, chaque sous-type avec les marques du fichier ;
  - marques réelles, noms de modèles inventés ;
  - 0 marque provisoire et 0 incohérence entre famille et sous-type.

## Raison

Étape 6 de `PLAN.md` (catalogue public), complétée par la demande de l'utilisateur : utiliser `Projet  Mediator (TI Mika).txt` comme référence des sous-types et des marques.

## Vérification

Verdict de `verificateur` : **OK**.
- `lint:container`, `lint:twig` (4 fichiers), `lint:yaml` (32 fichiers) : OK.
- `php bin/phpunit` : 29 tests, 434 assertions, tous verts.
- `doctrine:schema:validate` : OK en `dev` et en `test`.
- Migrations : 2 exécutées, 0 nouvelle.
- `php -l` et `declare(strict_types=1);` : OK sur les 15 fichiers PHP.
- Règles de `CLAUDE.md` :
  - aucun `float` ;
  - aucun `setStatus` ;
  - aucun appel à `setWorkflowMarking()` ;
  - contrôleur maigre ;
  - aucun `fetch(` ;
  - aucun CDN.
- HTTP :
  - `/` : 200 ;
  - `/?famille=harpe` : 200 ;
  - `/?famille=trompette` : 404 ;
  - fiche produit : 200 ;
  - mauvais slug : 301 ;
  - miniature : 302 puis 200 ;
  - `/uploads/products/…` : 200.

Contrôle de la session principale, par rapport au fichier :
- **Sous-types** : les 16 cas de `InstrumentType` correspondent au fichier. Lyre 4, 7 et 8 cordes ; ukulélé soprano, concert, ténor et baryton ; luth médiéval, renaissance et baroque ; guitare classique, électrique et basse ; harpe classique, celtique et chromatique.
- **`ProductFactory::brandsFor()`** : reprend exactement les marques du fichier pour chaque sous-type.
- **En base (SQL)** : toutes les marques du fichier sont présentes, chacune dans sa famille. **Un seul couple du fichier est absent des données** : Camac en harpe chromatique. Seul Pleyel y figure, Camac étant utilisé en harpe classique et celtique.

## Mémoire

`.claude/MEMORY.md` mis à jour :
- « Décisions » (par `architecte`) : ADR 0002 ;
- « Point de reprise » et « À faire » (par la session principale).

## Message de commit proposé

```
feat: catalogue public, marque et sous-type des instruments (ADR 0002) et données de démo d'après le fichier projet
```
