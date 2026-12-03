# 0002 — Marque et sous-type des instruments

- **Date :** 2026-12-03
- **Statut :** acceptée (2026-12-03) — D1 à D3 décidées par l'utilisateur, D4 à D9 par l'agent `architecte`
- **Auteur :** agent `architecte`
- **Complète :** [ADR 0001 — Modèle de données](0001-modele-de-donnees.md) (Q1 : enum `InstrumentFamily`)
- **Détail du schéma :** [database-schema.md](../database-schema.md) (§ 4.2, § 4.8, § 7 à § 10)

## Contexte

L'utilisateur a fourni le fichier `Projet  Mediator (TI Mika).txt` (racine du dépôt) qui liste,
pour chaque famille d'instrument à corde pincée, ses **sous-types** et ses **marques** :

| Famille (fichier) | Sous-types | Marques |
| --- | --- | --- |
| Lyre | 4 cordes, 7 cordes, 8 cordes | Choroi, Auris, Gartner |
| Ukulélé | soprano, concert, ténor, baryton | Kala, Ohana, Flight |
| Luth | médiéval, renaissance, baroque | Muzikkon, Roosebeck, Le Luth Doré |
| Guitare | classique, électrique, basse | classique : Alhambra, Ortega, Hanika — électrique : Fender, Gibson, Schecter — basse : Fender, Music Man |
| Harpe | classique, celtique, chromatique | classique : Camac, Salvi Harps — celtique : Camac, Dusty Strings — chromatique : Camac, Pleyel |

Le modèle actuel (ADR 0001, Q1) ne porte que la famille, par l'enum `App\Enum\InstrumentFamily`
(colonne `product.instrument_family`, `VARCHAR(30)`), dans laquelle la « guitare » est **déjà
éclatée** en trois familles : `guitare_classique`, `guitare_electrique`, `basse` (regroupées pour
la navigation par `InstrumentFamily::group()`). Le catalogue public (étape 6) filtre par
`?famille=` à l'aide de l'index `idx_product_active_family (is_active, instrument_family)`.

Décisions déjà prises par l'utilisateur (2026-12-03) :

- **D1 — Marque** : champ texte `brand` sur `Product`, pas d'entité `Brand`.
- **D2 — Sous-type** : BackedEnum `App\Enum\InstrumentType` avec une méthode
  `family(): InstrumentFamily`, et une validation garantissant la cohérence entre
  `instrumentType` et `instrumentFamily`.
- **D3 — Données de démo** : marques réelles du fichier ; noms de modèles **inventés** (aucun
  nom de modèle commercial réel, par ex. ni « Stratocaster », ni « Les Paul », ni « StingRay »).

## Décisions

**D4 — Guitares : un cas `InstrumentType` unique par famille de guitare ; `instrumentType`
toujours renseigné.** Les sous-types « classique / électrique / basse » du fichier sont déjà des
familles. Plutôt qu'un sous-type nullable réservé aux familles « sans sous-type », chaque famille
de guitare reçoit **un seul cas** d'`InstrumentType`, de même valeur que la famille
(`guitare_classique`, `guitare_electrique`, `basse`). Conséquences :

- la relation type → famille est **totale** (tout produit a un type, tout type a une famille) :
  aucune branche `null` dans la validation, les templates, EasyAdmin ou les requêtes ;
- la règle de cohérence est unique : `instrumentFamily === instrumentType->family()` ;
- un futur sous-type de guitare (ex. « folk », « 12 cordes ») s'ajoute comme un cas de plus, sans
  migration (colonne `VARCHAR`) ;
- `InstrumentFamily::hasSubtypes()` (vrai si la famille a plus d'un type) permet de ne pas
  afficher un sous-type redondant (« Guitare classique › Guitare classique »).

**D5 — Liste exhaustive des cas de `App\Enum\InstrumentType`** (16 cas). La valeur est préfixée
par la famille : elle reste unique (« classique » existe pour la guitare **et** la harpe) et
lisible dans phpMyAdmin, dans les URL et dans les clés de traduction futures
(`instrument_type.<value>`). Le libellé est complet (il contient le nom de la famille) pour
pouvoir être affiché seul.

| Cas PHP | Valeur (`value`) | Libellé français (`label()`) | Famille (`family()`) |
| --- | --- | --- | --- |
| `Lyre4Cordes` | `lyre_4_cordes` | Lyre 4 cordes | `InstrumentFamily::Lyre` |
| `Lyre7Cordes` | `lyre_7_cordes` | Lyre 7 cordes | `InstrumentFamily::Lyre` |
| `Lyre8Cordes` | `lyre_8_cordes` | Lyre 8 cordes | `InstrumentFamily::Lyre` |
| `UkuleleSoprano` | `ukulele_soprano` | Ukulélé soprano | `InstrumentFamily::Ukulele` |
| `UkuleleConcert` | `ukulele_concert` | Ukulélé concert | `InstrumentFamily::Ukulele` |
| `UkuleleTenor` | `ukulele_tenor` | Ukulélé ténor | `InstrumentFamily::Ukulele` |
| `UkuleleBaryton` | `ukulele_baryton` | Ukulélé baryton | `InstrumentFamily::Ukulele` |
| `LuthMedieval` | `luth_medieval` | Luth médiéval | `InstrumentFamily::Luth` |
| `LuthRenaissance` | `luth_renaissance` | Luth renaissance | `InstrumentFamily::Luth` |
| `LuthBaroque` | `luth_baroque` | Luth baroque | `InstrumentFamily::Luth` |
| `GuitareClassique` | `guitare_classique` | Guitare classique | `InstrumentFamily::GuitareClassique` |
| `GuitareElectrique` | `guitare_electrique` | Guitare électrique | `InstrumentFamily::GuitareElectrique` |
| `Basse` | `basse` | Basse | `InstrumentFamily::Basse` |
| `HarpeClassique` | `harpe_classique` | Harpe classique | `InstrumentFamily::Harpe` |
| `HarpeCeltique` | `harpe_celtique` | Harpe celtique | `InstrumentFamily::Harpe` |
| `HarpeChromatique` | `harpe_chromatique` | Harpe chromatique | `InstrumentFamily::Harpe` |

Valeur la plus longue : `guitare_electrique` (18 caractères) → colonne `VARCHAR(30)`, comme
`instrument_family`. Méthodes : `label(): string`, `family(): InstrumentFamily` (`match`
exhaustif), et statique `forFamily(InstrumentFamily $family): list<self>` (cas de la famille,
dans l'ordre de déclaration — sert à EasyAdmin, aux tests et à `hasSubtypes()`).

**D6 — `instrumentFamily` reste une colonne, dénormalisée et dérivée du type.**
`Product::setInstrumentType(InstrumentType $type)` affecte aussi
`instrumentFamily = $type->family()` ; **`setInstrumentFamily()` est supprimé** (la famille ne se
saisit plus indépendamment). La colonne est conservée parce que :

- le filtre `?famille=` du catalogue, `ProductRepository::createActiveQueryBuilder()` et l'index
  `idx_product_active_family` existent et restent inchangés (égalité simple, index utilisé) ;
- sans la colonne, filtrer une famille imposerait `instrument_type IN (:types)` calculé par
  `forFamily()` : requêtes couplées à l'enum, index à refaire, filtre EasyAdmin moins direct ;
- la migration éventuelle vers une entité `Category` (ADR 0001, Q1) reste possible depuis
  `instrument_family`.

Le coût (redondance) est maîtrisé par le setter qui synchronise et par la contrainte D8.

**D7 — `brand` : `VARCHAR(80)`, non nul, sans index pour l'instant, casse conservée.**

- **Non nul**, `Assert\NotBlank` + `Assert\Length(max: 80)` : toutes les entrées du fichier ont
  une marque ; un instrument de luthier indépendant prendra le nom du luthier ou de l'atelier.
- **Longueur 80** : les marques connues font moins de 20 caractères (« Le Luth Doré »,
  « Salvi Harps ») ; 80 laisse de la marge (noms d'ateliers) sans coût réel en `VARCHAR`.
- **Normalisation** : le setter applique `trim()` et réduit les espaces multiples à un seul
  (`preg_replace('/\s+/u', ' ', …)`). **La casse n'est pas modifiée** : les marques ont une
  graphie propre (« Music Man », « Le Luth Doré », « Dusty Strings ») qu'une mise en
  minuscules/majuscules abîmerait. La collation de la table (utf8mb4, `_ci`) est insensible à la
  casse : « fender » et « Fender » sont égales pour un futur `WHERE brand = :b` ou un
  `SELECT DISTINCT`. Le risque de graphies divergentes en saisie sera traité dans EasyAdmin
  (étape 11) par des suggestions issues des marques existantes, pas par une entité.
- **Pas d'index maintenant** : aucun filtre par marque n'existe et le catalogue compte une
  quarantaine de produits. Quand un filtre `?marque=` sera ajouté, sa migration créera
  `idx_product_active_brand (is_active, brand)`.

**D8 — `instrumentType` : non nul, `VARCHAR(30)`, `enumType`, sans index pour l'instant.**
Propriété PHP `?InstrumentType $instrumentType = null` (comme `instrumentFamily`, pour un produit
neuf non encore renseigné), colonne **non nulle**, `Assert\NotNull`. Pas d'index : aucun filtre
par type n'existe. Si un filtre `?type=` est ajouté, le dépôt filtrera sur la famille **et** le
type (`family = type->family()`, `type = :type`) et l'index `idx_product_active_family` sera
remplacé par `(is_active, instrument_family, instrument_type)`, qui sert les deux filtres.

**D9 — Validation de cohérence : `#[Assert\Callback]` sur `Product`.** Méthode
`validateInstrumentType(ExecutionContextInterface $context): void` : si `instrumentType` et
`instrumentFamily` sont tous deux non nuls et que
`$this->instrumentFamily !== $this->instrumentType->family()`, violation attachée au chemin
`instrumentType`, message « Le type « {{ type }} » n'appartient pas à la famille « {{ famille }} ». »
(libellés français). Les valeurs nulles sont laissées aux `NotNull` des deux propriétés. Avec
D6, la contrainte ne peut échouer que si l'état a été écrit en contournant le setter
(réflexion, hydratation forcée par Foundry, données SQL) : c'est un filet de sécurité testable,
exigé par D2.

## Conséquences

- **Schéma** : une migration ajoute `product.brand VARCHAR(80) NOT NULL` et
  `product.instrument_type VARCHAR(30) NOT NULL`, avec remplissage des lignes existantes avant
  le passage en `NOT NULL` (voir `database-schema.md` § 10) ; aucun index ajouté ou supprimé.
- **`OrderItem` inchangé** : ni la marque ni le type ne sont copiés dans le snapshot. Le besoin
  d'afficher la marque dans l'email de confirmation et l'historique sera tranché à l'étape 9
  (`architecte`) ; un snapshot `product_brand VARCHAR(80)` nullable pourrait alors s'ajouter.
- **Catalogue public** : le filtre `?famille=` est inchangé ; les trois familles de guitare
  restent trois entrées de navigation. La carte affiche le libellé du type (qui contient la
  famille) et la marque ; la fiche ajoute le type au fil d'Ariane seulement si
  `instrumentFamily.hasSubtypes`.
- **EasyAdmin (étape 11)** : un seul champ éditable, `instrumentType` (`ChoiceField` dont les
  choix sont groupés par libellé de famille via `InstrumentType::forFamily()`) ; `instrumentFamily`
  affiché en lecture seule (`hideOnForm()`) ; filtres `ChoiceFilter` sur famille et type,
  `TextFilter` sur marque.
- **Fixtures** : `ProductFactory` et `AppStory` renseignent `instrumentType` et `brand` (plus
  `instrumentFamily`) ; le catalogue de démo est réécrit d'après le fichier (chaque type et
  chaque marque au moins une fois).
- **Traduction future** : clés `instrument_type.<value>` à côté de `instrument_family.<value>`.
- Les marques étant du texte libre, une liste de marques « officielle » n'existe qu'en données
  de démo (fixtures), pas dans le domaine.

## Alternatives écartées

- **Entité `Brand`** (table, FK, CRUD) : écartée par l'utilisateur (D1) ; pas de contenu propre à
  la marque à gérer. Migration possible plus tard depuis les valeurs distinctes de `brand`.
- **Sous-type nullable pour les familles « sans sous-type »** (guitares) : introduit des `null`
  partout (validation conditionnelle « nul si et seulement si famille de guitare », templates,
  filtres EasyAdmin) pour un gain nul ; la règle de cohérence devient double.
- **Famille unique « guitare » + types classique / électrique / basse** (fidèle au fichier) :
  remet en cause l'ADR 0001 (valeurs de `instrument_family`, URL `?famille=` publiées, images de
  démo nommées par famille, index) ; le regroupement est déjà assuré par
  `InstrumentFamily::group()`.
- **Supprimer la colonne `instrument_family`** et la déduire du type : voir D6 (requêtes
  `IN (…)`, index et filtre du catalogue à refaire).
- **Valeurs courtes sans préfixe** (`soprano`, `classique`…) : collision « classique »
  guitare/harpe, valeurs ambiguës hors contexte.
- **Contrainte de classe personnalisée** (`InstrumentTypeMatchesFamily` + validateur) : deux
  fichiers pour une règle propre à une seule entité ; `Assert\Callback` suffit et reste lisible.
- **Normaliser la casse de la marque** (minuscules, `ucwords`) : abîme les graphies réelles ;
  la collation `_ci` suffit pour comparer.
- **Index sur `brand` et `instrument_type` dès maintenant** : aucun filtre ne les utilise ;
  ajoutés avec le filtre correspondant.
