# 0004 — Design Mediator (Tailwind) et fiche produit enrichie

- **Date :** 2026-12-10
- **Statut :** **acceptée** (2026-12-10, décision de l'utilisateur) ; proposée le même jour. Les choix de
  l'utilisateur (ligne « Design Stitch » de `.claude/MEMORY.md`) sont repris tels quels ; D1 à D16 sont des
  décisions de l'agent `architecte`, laissées dans leur rédaction d'origine. Les réponses aux questions et les
  écarts entre cette rédaction et le code livré sont consignés dans la section finale « Écarts
  d'implémentation », qui prévaut en cas de contradiction.
- **Auteur :** agent `architecte`
- **Branche :** `feature/14-design`
- **Complète :** [ADR 0001](0001-modele-de-donnees.md) (Q3 URL produit, Q5 fichiers Vich conservés, Q6 prix TTC),
  [ADR 0002](0002-marque-et-sous-type.md) (marque en texte libre, `InstrumentFamily::group()`),
  [ADR 0003](0003-commande-et-workflow-order-process.md) (snapshot `OrderItem`, forfait de livraison)

## Contexte

L'utilisateur fournit un design généré par Google Stitch puis nettoyé (`design/stitch/mediator-symfony.zip`) :
jetons Tailwind v3 (`tailwind.config.js`), templates Twig (accueil, instruments, fiche, maisons, contact,
connexion, inscription, panier), modules JavaScript, logo, et un socle autonome (`Catalog.php` qui lit
`config/catalog.yaml`, contrôleurs de démonstration). Il décide (2026-12-10) d'appliquer ce style à **notre**
application, sans reprendre le socle autonome ni ses JS de démonstration (`demo-forms.js`, `cart-page.js`, panier
de `product-page.js`), d'enrichir `Product` des champs de la fiche du design, d'ajouter les pages Accueil, Maisons
et Contact, des mentions légales « démo », et de servir localement polices et images.

Constats faits dans le dépôt :

- **Stimulus n'a jamais démarré.** `assets/stimulus_bootstrap.js` ne contient que des commentaires (pas de
  `startStimulusApp()`) et `assets/app.js` ne l'importe pas. Les composants Live (`CartLive`,
  `AddToCartButton`, `CartCounter`) ne fonctionnent donc qu'en rendu serveur : leurs actions
  (`data-action="live#action"`) sont inertes dans un navigateur. Les tests PHPUnit (rendu et actions côté
  serveur) ne pouvaient pas le voir ; c'est le point « Valider le panier dans un vrai navigateur » de la
  mémoire. Démarrer Stimulus active aussi `csrf_protection_controller.js` (jeton CSRF stateless en
  double soumission) et, tel que `assets/controllers.json` est réglé, Turbo Drive.
- Le catalogue est sur `/` (`app_catalog`, pagination de 12, filtre `?famille=` sur les 7 familles).
  Le design regroupe les guitares : 5 familles d'affichage (lyre, ukulélé, luth, guitare, harpe), ce qui
  correspond à `InstrumentFamily::group()` (inutilisé aujourd'hui).
- Le design contient des contenus incompatibles avec une démo honnête : société « Mediator SRL » avec n° BCE et
  TVA, adresse et téléphone à Bruxelles, éditeur responsable nommé, hébergeur réel, « salon d'écoute »,
  TVA belge 21 % ventilée (contraire à ADR 0001 Q6), garanties juridiques citées article par article, marques
  réelles présentées comme « partenaires » avec des descriptions inventées, et une citation attribuée à Andrés
  Segovia dont la formulation est inventée.
- Les limites d'upload actuelles (préprod : `post_max_size` 4 Mo, `client_max_body_size` 4M ; dev : 10 Mo)
  ne permettent pas d'envoyer plusieurs images de 2 Mo dans un seul formulaire.
- Le bundle Tailwind lit le CSS compilé dans `var/tailwind/` : si le fichier n'existe pas, le rendu de
  `importmap('app')` échoue. Les tests fonctionnels et l'image de préproduction en dépendent.

## Décisions

### Modèle de données

**D1 — Galerie : entité `App\Entity\ProductImage`** (table `product_image`).

| Champ | Type | Règle |
| --- | --- | --- |
| `id` | UUIDv7 (`BINARY(16)`) | affecté au constructeur (ADR 0001) |
| `product` | `ManyToOne` → `Product`, non nul | FK `ON DELETE CASCADE` ; côté `Product` : `OneToMany`, `cascade: ['persist']`, `orphanRemoval: true`, `#[ORM\OrderBy(['position' => 'ASC'])]` |
| `imageFilename` | `VARCHAR(255)` non nul | nom de fichier seul (CLAUDE.md §4.1) |
| `imageFile` | non mappé, `#[Vich\UploadableField(mapping: 'products')]` | même mapping, même dossier `public/uploads/products/`, même namer `UniqidNamer` |
| `alt` | `VARCHAR(150)` nullable | texte alternatif ; à défaut « {nom} — vue n » |
| `position` | `SMALLINT UNSIGNED` non nul | 0 à 99, ordre d'affichage |
| `updatedAt` | `DATETIME_IMMUTABLE` | touché par `setImageFile()` (détection Vich) |

Index `(product_id, position)`. L'image principale reste `Product::imageFilename` (carte, première vue de la
fiche, snapshot `OrderItem::productImage`) ; la galerie affiche l'image principale **puis** les
`ProductImage`. `Product` porte `#[Assert\Count(max: 5)]` et `#[Assert\Valid]` sur `images` (6 photos au plus
par fiche) et une méthode `getGalleryFilenames(): list<string>` (principale puis galerie, sans doublon).
Les fichiers d'une image retirée restent sur le disque (`delete_on_remove: false`, ADR 0001 Q5) : les images
de démo sont **partagées** entre produits, les supprimer casserait d'autres fiches.

**D2 — Points forts et caractéristiques : deux colonnes JSON de paires libellé / valeur.**
`Product::highlights` (colonne `highlights`) et `Product::specifications` (colonne `specifications`), type
Doctrine `json`, non nulles, contenant une **liste ordonnée** `list<array{label: string, value: string}>`
(pas un objet indexé par libellé : l'ordre est explicite, deux libellés identiques ne s'écrasent pas, et les
libellés ne deviennent jamais des clés). Le setter normalise (espaces superflus retirés, paires vides
supprimées, réindexation). Validation :

| Champ | Nombre max | `label` | `value` |
| --- | --- | --- | --- |
| `highlights` | 6 | non vide, 40 car. max | non vide, 120 car. max |
| `specifications` | 20 | non vide, 60 car. max | non vide, 255 car. max |

(`Assert\Count` + `Assert\All` de `Assert\Collection` stricte avec `Assert\Type('string')`, sans champ en trop
ni manquant). Affichage toujours échappé par Twig (jamais `|raw`).

**D3 — Référence, origine, résumé.**

- `reference` : `VARCHAR(32)` **non nul, unique** (`uniq_product_reference`) + `#[UniqueEntity('reference')]` ;
  format `^[A-Z0-9]+(?:-[A-Z0-9]+)*$`, 3 à 32 caractères ; le setter met en majuscules et retire les espaces.
  Saisie par l'administrateur (convention de démo `MED-<FAMILLE>-<NNN>`, ex. `MED-LYR-007`), non dérivée de
  l'identifiant, modifiable. Les produits existants reçoivent `UPPER(HEX(id))` dans la migration (32
  caractères, unique par construction) ; les fixtures posent des références lisibles.
- `origin` : `VARCHAR(120)` nullable (texte libre, ex. « Allemagne »), masqué s'il est vide.
- `summary` : `VARCHAR(200)` nullable, accroche de la carte catalogue ; sans résumé, la carte n'affiche pas de
  texte (pas de troncature automatique de la description).

**D4 — Contrainte d'image partagée et limites d'upload.** Les règles de `Product::imageFile` (JPEG, PNG,
WebP, 2 Mo, 4000 × 4000 px, 16 Mpx, fichier corrompu refusé) passent dans une contrainte composée
`App\Validator\ProductImageFile` (`Symfony\Component\Validator\Constraints\Compound`) appliquée à
`Product::imageFile` et `ProductImage::imageFile` : une seule définition. Une `ProductImage` sans fichier
(ni nouveau, ni existant) est refusée (`Assert\Callback`). Pour envoyer jusqu'à 6 images de 2 Mo en une
soumission : `post_max_size` = 16M et `client_max_body_size` = 16M (dev et préprod) ; `upload_max_filesize`
reste à 3M en préprod. nginx préprod ne change pas : le dossier est le même et seules les images y sont servies.

**D5 — Aucun impact sur le snapshot `OrderItem` ni sur le workflow.** `OrderItem` continue de copier nom,
marque, image principale et prix ; la référence produit n'est **pas** copiée (pas demandé ; ajout possible
plus tard par migration, sans rétroactivité). `order_process`, ses transitions et ses événements sont
inchangés. Aucun montant nouveau.

### Pages et routes

**D6 — Routes.**

| Nom | URL | Rôle |
| --- | --- | --- |
| `app_home` | `/` | accueil (nouveau `HomeController`) |
| `app_catalog` | `/instruments` | catalogue (nom de route **conservé** ; seule l'URL change) |
| `app_product_show` | `/produit/{id}/{slug}` | fiche, **inchangée** (ADR 0001 Q3 : UUID, slug décoratif, 301) |
| `app_brands` | `/maisons` | maisons par famille (nouveau `BrandController`) |
| `app_contact` | `/contact` (GET, POST) | formulaire de contact (nouveau `ContactController`) |

Pas de redirection 301 de l'ancien `/` vers `/instruments` (site jamais publié). Après connexion, déconnexion
et inscription, la cible devient `app_home` (`security.yaml` : `default_target_path`, `logout.target` ;
`RegistrationController`, `SecurityController`) : les tests qui attendent une redirection vers `/` restent
valides. Le lien « Retour au site » d'EasyAdmin pointe vers `app_home`.

**D7 — Catalogue `/instruments` sans pagination, en sections par groupe.** Tous les produits actifs, en
5 sections (ancres `#lyre`, `#ukulele`, `#luth`, `#guitare`, `#harpe`) dans l'ordre de l'enum, produits triés
par type puis nouveauté. Filtre par section **côté navigateur** (contrôleur Stimulus `catalog-filter`, qui lit
et met à jour l'ancre de l'URL) ; sans JavaScript, toutes les sections s'affichent et les ancres font défiler.
Les paramètres `?famille=` et `?page=` disparaissent (`CatalogQuery`, `ProductPage`, `findActivePage()`
supprimés), remplacés par `ProductRepository::findActiveForCatalog()` (garde-fou : 500 produits au plus) et un
service de présentation `App\Service\CatalogOverview`. Adapté à un catalogue de démo (< 100 produits actifs) ;
au-delà, revenir à une pagination serveur par groupe (`/instruments/{groupe}`).

**D8 — Enum `App\Enum\InstrumentGroup`** (`lyre`, `ukulele`, `luth`, `guitare`, `harpe`) avec `label()`,
`tagline()` (« 4, 7 et 8 cordes »…) et `families()`. `InstrumentFamily::group()` renvoie désormais
`InstrumentGroup` (méthode inutilisée jusqu'ici). Aucune colonne : le groupe se déduit de la famille. Les
images de groupe suivent une convention de nom (`assets/images/familles/<groupe>.jpg`).

**D9 — Maisons dérivées des produits actifs, sans texte de marque.** `/maisons` et le menu « Maisons »
listent les marques distinctes des produits **actifs**, par groupe (une requête `SELECT DISTINCT brand,
instrumentFamily`, mémorisée pour la requête HTTP par `CatalogOverview`). Chaque maison montre les types
couverts et les instruments du catalogue (liens vers leurs fiches). Ancre = slug ASCII de la marque. Pas de
liste fixe, pas de descriptions : la source reste unique (ADR 0002 : pas d'entité `Brand`) et on n'attribue
aucune affirmation inventée à des entreprises réelles. Une marque dont tous les produits sont désactivés
disparaît. Accueil : un aperçu de 6 maisons au plus, une par groupe d'abord.

**D10 — Contact : vrai formulaire, envoi asynchrone, rien en base.**

- Formulaire `ContactFormType` sur `App\Dto\ContactData` (classe **mutable**, comme `RegistrationData` :
  le composant Form hydrate les propriétés) ; le message transporté est immuable :
  `App\Message\SendContactMessage` (`final readonly`).
- Champs : prénom, nom (100 car.), email (`Assert\Email` strict, 180), téléphone facultatif (30, chiffres,
  espaces, `+().-`), objet (enum `App\Enum\ContactSubject` : conseil par groupe ×5, suivi de commande, autre),
  message (10 à 3000 car.), consentement (`Assert\IsTrue`), champ piège caché (`website`, non mappé à la
  vue, s'il est rempli : réponse de succès sans envoi).
- CSRF (jeton `submit` stateless existant) ; limiteur `contact` : 5 messages **valides** par heure et par IP
  (`sliding_window`, pool `cache.contact_limiter`), consommé seulement après validation, comme l'inscription ;
  dépassement : 429 et message d'erreur.
- Contrôleur maigre : il valide puis délègue à `App\Service\ContactRequestSender` qui dispatche
  `SendContactMessage` (routage `async`). `SendContactMessageHandler` envoie un `TemplatedEmail` de
  `%app.mailer_from%` vers `%app.contact_recipient%` (`CONTACT_RECIPIENT`, défaut `boutique@mediator.test`),
  `Reply-To` = adresse du visiteur, objet construit **seulement** depuis le libellé de l'enum. Aucun accusé
  de réception envoyé au visiteur (le formulaire servirait de relais de spam vers des adresses arbitraires).
  Aucune donnée personnelle dans les journaux.
- PRG : succès → message flash et redirection vers `/contact` ; invalide → 422.
- Rien n'est stocké en base par l'application. Le message transite par la table `messenger_messages`
  jusqu'à son envoi et reste dans le transport `failed` après échec définitif : point déjà ouvert (audit 10 B6).

**D11 — Contenus éditoriaux « démo ».** Globales Twig ajoutées dans `config/packages/twig.yaml` :
`demo_notice: 'Projet de démonstration — TP-WEB2026'` et `shipping_flat_fee_in_cents:
'%app.shipping_flat_fee_in_cents%'` (pas de globale `company`). Les textes légaux sont dans un partiel Twig
(`templates/_partials/legal_dialogs.html.twig`) : « Mentions légales (démo) », « Conditions de vente (démo) »,
« Données personnelles (démo) ». Ils disent qu'il s'agit d'un projet pédagogique, qu'aucune vente ni aucun
paiement réel n'a lieu, quelles données sont saisies (compte, commandes, messages de contact) et qu'elles
peuvent être effacées à tout moment. Sont supprimés : n° BCE/TVA, adresse, téléphone, horaires, éditeur,
hébergeur, « salon d'écoute », médiation Belmed, articles de loi, TVA ventilée (prix TTC seuls, Q6),
« expédié depuis Bruxelles », vocabulaire « partenaires » pour les marques réelles, citation attribuée.
La fiche produit remplace « Engagements » par un encart factuel : forfait de livraison (globale), pays
livrés (BE, FR, LU, NL, ES), paiement de démonstration.

### Front-end

**D12 — Tailwind CSS v3 par `symfonycasts/tailwind-bundle`.** Binaire autonome (pas de Node), version
épinglée `binary_version: 'v3.4.17'` (dernière 3.4.x à confirmer à l'installation), `config_file:
'tailwind.config.js'` = jetons du design (couleurs `light-*`/`dark-*`, rayons, espacements, typographie,
durées) avec `content` : `templates/**/*.html.twig`, `assets/**/*.js`, `src/Twig/**/*.php`. Plugins `forms`
et `container-queries` fournis par le binaire. `assets/styles/app.css` = directives Tailwind + règles propres
(`.material-symbols-outlined`, `[hidden]`). Classes toujours écrites en entier (jamais concaténées) pour la
détection.

- **Empreinte du binaire vérifiée** (SHA-256 épinglé dans le dépôt) en CI et dans `Dockerfile.prod` ;
  le téléchargement depuis GitHub échoue proprement si l'empreinte diffère.
- **CI** : `php bin/console tailwind:build` après `composer install` et **avant** les lints et PHPUnit
  (sans fichier compilé, toutes les pages échouent au rendu) ; binaire mis en cache (`actions/cache`, clé =
  version).
- **`Dockerfile.prod`** (étape `build`) : `tailwind:build --minify` avant `asset-map:compile`, puis
  suppression du binaire (`var/tailwind/`) de l'image.
- **Dev** : service Compose `tailwind` (image `tp-mediator-php:dev`, `php bin/console tailwind:build
  --watch`, `tty: true` car le mode `--watch` de la CLI v3 s'arrête quand l'entrée standard se ferme ;
  `--poll` si les modifications ne sont pas détectées).
- `.gitignore` : `var/tailwind/` est déjà couvert par `/var/`. Ajouter `*:Zone.Identifier` (fichier parasite
  Windows trouvé à côté du zip).
- Pas de mode sombre (jetons `dark-*` conservés, non utilisés).

**D13 — Ressources servies localement, aucun hôte tiers.**

- Polices dans `assets/fonts/` (AssetMapper, noms versionnés), déclarées par `@font-face` dans
  `assets/styles/fonts.css`, importé par `assets/app.js` (fichier séparé, non traité par Tailwind, pour que
  AssetMapper réécrive les `url()`) : Cormorant Upright 400/500/600, Raleway 400/500/600/700 (ou variable),
  Source Code Pro 500, sous-ensembles `latin` + `latin-ext` (français, puis anglais, néerlandais, espagnol),
  `font-display: swap`. Material Symbols Outlined : **sous-ensemble** limité aux icônes utilisées (paramètre
  `icon_names` de l'API Google Fonts, téléchargé une fois), `font-display: block` ; la liste des icônes est
  tenue dans `assets/fonts/README.md` (une icône absente s'afficherait en texte). Licences (OFL 1.1,
  Apache 2.0) copiées dans `assets/fonts/LICENSES/`.
- Images du design dans `assets/images/` : `logo-mediator.png` (du zip), `accueil/hero.jpg`,
  `familles/{lyre,ukulele,luth,guitare,harpe}.jpg` (URL `site.hero.src` et `families.*.image` du
  `catalog.yaml` du design), redimensionnées (≤ 1600 px pour le héros, ≤ 800 px pour les familles).
- Téléchargement : une seule fois, par la session principale ou `dev-symfony`, hors conteneur, dans un dossier
  vide du scratchpad ; vérification du type réel (`file`) ; copie ensuite dans `assets/`. Aucun script de
  téléchargement versionné (le `tools/localize-images.php` du design n'est pas repris).
- Les produits gardent leurs propres photos (`public/uploads/products/`, LiipImagine).

**D14 — JavaScript : Stimulus démarré, contrôleurs dédiés, pas de script inline.**

- `assets/stimulus_bootstrap.js` appelle `startStimulusApp()` ; `assets/app.js` l'importe (et perd son
  `console.log`). `hello_controller.js` est supprimé.
- **Turbo Drive désactivé** (`"turbo-core": {"enabled": false}` dans `assets/controllers.json`) : il change
  la navigation et la soumission de tous les formulaires (checkout, paiement factice, connexion, `confirm()`)
  et demanderait `check_header` pour le CSRF. Le paquet `symfony/ux-turbo` reste installé ; son activation
  sera un lot à part, testé dans un navigateur.
- Contrôleurs dans `assets/controllers/` : `dropdown` (menus Instruments / Maisons et menu mobile ; Échap,
  clic extérieur, `aria-expanded`), `dialog` (modales légales sur l'élément natif `<dialog>` :
  `showModal()`, fermeture par bouton, fond et Échap), `catalog-filter`, `password-toggle` (type du champ,
  icône, `aria-pressed`), `gallery` (vue principale, URL LiipImagine passées en paramètres d'action,
  `aria-pressed` sur la vignette active). Chargement `lazy` sauf `dropdown` (en-tête).
- Aucun `<script>` inline ajouté, aucun attribut `on*=`, aucun `style=""` : compatible avec la CSP stricte
  visée (seuls restent le `importmap` et le module d'entrée d'AssetMapper, point déjà ouvert).
- Panier, ajout au panier et compteur restent les **composants Live** existants, seulement habillés.
  Aucun bouton « Ajouter » sur les cartes du catalogue (chaque carte serait un composant Live qui recharge son
  produit : N requêtes) ; la carte mène à la fiche.

**D15 — Habillage des pages existantes.** `base.html.twig` reprend l'en-tête (responsive : menu mobile sous
`lg`), le pied de page et les dialogues du design ; il garde le lien d'évitement, la zone des messages flash
et le bloc `body` (les pages gèrent leurs conteneurs). L'en-tête affiche Connexion / Inscription, ou Mon
compte / Mes commandes / Déconnexion, plus Administration pour `ROLE_ADMIN`. Les formulaires réels (connexion
`form_login` avec `_username`/`_password`/`_csrf_token`, inscription, checkout, paiement factice, compte,
commandes) sont habillés **sans** changer noms de champs, routes ni libellés de boutons ; les champs du design
absents de notre modèle ne sont pas ajoutés (téléphone, confirmation, consentement à l'inscription ;
« Se souvenir de moi » ; « Mot de passe oublié » devient un lien vers `/contact`). Les classes sémantiques
dont dépendent les tests (`card`, `card-family`, `card-brand`, `product-price`, `badge-in`, `badge-out`,
`breadcrumb`, `flash`, `flash-*`, `cart-total`, `cart-shipping`, `cart-table`, `cart-count`, `empty`,
`account-nav`, `add-to-cart`, `btn`) sont conservées comme crochets, sans règle CSS. Emails : gabarit commun
`templates/email/_layout.html.twig` en styles en ligne (palette du design, polices système), logo intégré
via un espace de noms Twig `images` (`email.image('@images/logo-mediator.png')`). EasyAdmin garde son thème.

**D16 — Fixtures.** `AppStory` garde ses 38 produits, noms et marques ; elle ajoute référence
`MED-<CODE>-<NNN>` (codes `LYR`, `UKU`, `LUT`, `GCL`, `GEL`, `BAS`, `HAR`), résumé, origine (pays seul),
4 points forts et 5 à 8 caractéristiques cohérents avec la description existante, et 1 à 2 images de galerie
réutilisant les variantes de démo de la famille (`demo-<famille>-1/2.jpg`). Les produits sans image n'ont pas
de galerie ; au moins un produit actif n'a ni points forts ni caractéristiques (état vide). `ProductFactory`
génère une référence unique (`TST-` + 10 caractères hexadécimaux aléatoires) et des listes vides par défaut.

## Alternatives écartées

- **Reprendre `Catalog.php` / `catalog.yaml`** : doublon de la base, prix en euros flottants, slugs comme
  identifiants ; écarté par l'utilisateur.
- **Galerie en JSON de noms de fichiers** ou **colonnes `image2`, `image3`** : pas de contrainte par fichier,
  upload multiple à écrire à la main hors Vich, nombre figé ; l'entité réutilise Vich, LiipImagine et nginx tels
  quels.
- **Entités `ProductSpecification` / `ProductHighlight`** : jointures et CRUD imbriqués pour des données jamais
  filtrées ni triées ; le JSON validé suffit. À reconsidérer si un filtre par caractéristique apparaît.
- **Points forts en liste de chaînes simples** : le design affiche des paires libellé / valeur.
- **Objet JSON `{libellé: valeur}`** : ordre implicite, libellés en clés, doublons écrasés.
- **Référence dérivée de l'UUID ou séquence automatique** : illisible ou dépendante d'un compteur ; la saisie
  admin avec unicité garantie en base est plus simple. Le remplissage `UPPER(HEX(id))` ne sert qu'à la
  migration des lignes existantes.
- **URL produit `/instruments/{slug}` du design** : slug non unique et instable (dérivé du nom), contraire à
  ADR 0001 Q3.
- **Garder pagination et `?famille=` serveur** : contraire à la page du design (sections et filtre) ; deux
  mécanismes de filtre à maintenir. Choix réversible (D7).
- **Liste de maisons fixe (fichier TI Mika ou YAML) avec descriptions** : seconde source de vérité, textes
  inventés sur des entreprises réelles.
- **Contact enregistré en base (entité `ContactMessage`)** : pas de besoin de back-office ni d'historique ;
  données personnelles à conserver et à purger. **Envoi synchrone** : une panne SMTP ferait échouer la page.
- **Accusé de réception au visiteur** : relais de spam (D10).
- **`#[MapRequestPayload]` + DTO `readonly` pour le contact** : pas de réaffichage du formulaire avec ses
  erreurs (exception 422) ; le précédent `RegistrationData` est suivi.
- **Globale `company` du design** : elle n'a de sens qu'avec une vraie société.
- **Modales `div[hidden]` du design** : `<dialog>` apporte gestion du focus, Échap et fond nativement.
- **Polices Google en ligne** : appel tiers (RGPD), contraire au choix de l'utilisateur et à `font-src 'self'`.
- **Police Material Symbols complète** (plusieurs Mo) : sous-ensemble choisi. **Icônes SVG via
  `symfony/ux-icons`** : plus robuste (pas d'icône manquante en texte), mais l'utilisateur a choisi la police.
- **Tailwind v4** : ignore `tailwind.config.js` (configuration en CSS) ; il faudrait réécrire les jetons.
- **Node / npm** : interdit par `CLAUDE.md` (AssetMapper, zéro Node).
- **Compiler le CSS seulement au démarrage du conteneur de préprod** : image non reproductible et binaire
  présent en production.
- **Activer Turbo Drive dans ce lot** : effets transverses non testés (D14).
- **Inliner le CSS des emails par `twig/cssinliner-extra`** : dépendance de plus pour deux gabarits.
- **Limite d'upload plus grande pour `/admin` seulement** : la limite nginx s'applique à la location finale
  (`index.php`) ; configuration fragile pour un gain faible.

## Conséquences

- **Migration non destructive** (une seule) : création de `product_image` ; ajout à `product` de `reference`
  (nullable → remplissage `UPPER(HEX(id))` → `NOT NULL` + index unique), `summary`, `origin`, `highlights` et
  `specifications` (JSON, nullable → remplissage `'[]'` → `NOT NULL`, sans valeur par défaut dans le
  mapping). `down()` symétrique. MariaDB stocke le JSON en `LONGTEXT` + `CHECK (json_valid())` :
  `doctrine:schema:validate` et `make:migration` (aucune différence résiduelle) sont à vérifier.
- **Back-office** : `ProductCrudController` gagne `reference` (index, recherche), `summary`, `origin`, deux
  `CollectionField` (type de formulaire `LabelValueType`) et une `CollectionField` d'images
  (`ProductImageType` : `VichImageType`, `position`, `alt` ; `by_reference: false`). Les tests de création
  doivent fournir `reference`.
- **Tests à adapter** : `CatalogControllerTest` (URL `/instruments`, plus de pagination ni de `?famille=`),
  `AppStoryTest`, `ProductTest`, `ProductCrudTest`, `ProductUploadTest`, tests du panier et du checkout si le
  balisage change (crochets conservés, D15). Les redirections vers `/` restent vraies (D6).
- **Navigateur** : Stimulus et Live deviennent réellement actifs ; le CSRF stateless passe en double
  soumission (cookie) dans le navigateur. Recette manuelle obligatoire (panier, ajout, compteur, filtres,
  galerie, dialogues, menus, connexion, inscription, checkout, paiement factice, contact, aucune requête vers
  un hôte tiers, console CSP).
- **CI et images** : une étape et un téléchargement de plus (binaire Tailwind, ~40 Mo, mis en cache) ;
  limites d'upload portées à 16 Mo (dev et préprod).
- **Documentation** : `database-schema.md` (§ 4.2, nouvelle table, § 7, § 10), `overview.md` (pages, routes,
  front), `docker-setup.md` (service `tailwind`), `github-actions.md` (étape Tailwind), `README.md`.
- **Traduction future** (anglais, néerlandais, espagnol) : les textes de produit (nom, description, résumé,
  points forts, caractéristiques) restent monolingues ; la traduction du contenu produit demandera un modèle
  dédié, hors de cet ADR. Les libellés d'enum restent traduisibles par clés.

## Questions soumises à l'utilisateur

1. **Turbo Drive** désactivé dans ce lot (recommandé) ou activé tout de suite ?
2. **Accroche de l'accueil** : phrase neutre sans attribution (recommandé) ou citation **vérifiée** avec sa source ?
3. **Catalogue sur une seule page** (D7, recommandé pour la démo) ou pagination serveur par famille ?
4. **Archive `design/stitch/mediator-symfony.zip`** (236 Ko) : la versionner comme source du design
   (recommandé, sans le fichier `:Zone.Identifier`) ou la laisser hors du dépôt ?

## Écarts d'implémentation

Section ajoutée à l'acceptation (2026-12-10). Les décisions D1 à D16 ci-dessus ne sont pas réécrites : chaque
écart ci-dessous a été vérifié dans le code de la branche `feature/14-design` et l'emporte sur la rédaction
d'origine. Sources : fiches `documentation-dev/2026-12-10_14-16_*` à `2026-12-10_16-09_*` et section
« Décisions » de `.claude/MEMORY.md` (étape 14).

### Réponses de l'utilisateur aux questions

1. **Turbo Drive** : désactivé (`"turbo-core": {"enabled": false}` dans `assets/controllers.json`), comme
   recommandé.
2. **Accroche de l'accueil** : une citation **authentique**, et non la phrase neutre recommandée : « Ce qu'il y a
   de merveilleux quand on apprend, c'est que personne ne peut vous le retirer. » — B.B. King (traduction
   fidèle de « The beautiful thing about learning is nobody can take it away from you », auteur seul, aucune
   source inventée ; `templates/home/index.html.twig`, `<blockquote>` + `<cite>`). La suppression de la
   « citation attribuée » de D11 vise la citation de Segovia à la formulation inventée, qui n'est pas reprise.
3. **Catalogue** : une seule page `/instruments` avec filtre Stimulus (D7), comme recommandé.
4. **Archive** `design/stitch/mediator-symfony.zip` : versionnée ; `*:Zone.Identifier` ignoré. L'export Stitch
   `design/stitch/<écran>/screen.jpeg` est aussi versionné, pas les `code.html` (~20 Mo, ignorés).

### Organisation

- **Ordre des lots** : A, 0, 1, puis **4 et 5 avant 2 et 3**, puis 6, 7, 8, 9 — choix de l'utilisateur pour voir
  le rendu plus tôt (fiche `14-55`).

### Modèle de données et fichiers (D1, D4)

- **Namer et mapping de la galerie (D1)** — prévu : même mapping `products`, namer `UniqidNamer`, fichiers
  retirés conservés. Réalisé (`config/packages/vich_uploader.yaml`, `src/Entity/ProductImage.php`) :
  - `Vich\UploaderBundle\Naming\Base64Namer` (24 caractères aléatoires, extension déduite du contenu) pour la
    galerie **et** pour l'image principale, à la place de `UniqidNamer` (nom imprévisible, nom d'origine jamais
    repris) ;
  - `ProductImage::imageFile` utilise un mapping dédié `product_gallery` (même dossier
    `public/uploads/products/`, même préfixe d'URL) avec `delete_on_update: true` et `delete_on_remove: true` :
    une image de galerie retirée ou remplacée est supprimée du disque (elle n'est jamais référencée par le
    snapshot `OrderItem`) ;
  - les fichiers de démo partagés (`demo-*`) sont protégés par `App\EventListener\ProtegerFichiersDemoListener`
    (annule `Events::PRE_REMOVE` de Vich) ;
  - le mapping `products` (image principale) garde `delete_on_update`/`delete_on_remove` à `false` : ADR 0001 Q5
    inchangé.

  Raison et source : audit du lot 8, **B2** (accumulation de fichiers orphelins, noms prévisibles) ; extension
  du namer aléatoire à l'image principale = choix de l'utilisateur (fiche `16-09`, mémoire « Étape 14, audit
  lot 8 »). Limite connue : une suppression SQL directe d'un produit (FK `ON DELETE CASCADE`) laisse les
  fichiers de sa galerie sur le disque, Vich n'étant pas appelé ; la suppression est désactivée dans le
  back-office (`Action::DELETE`, `Action::BATCH_DELETE`). Le commentaire de `Product::removeImage()`
  (« le fichier reste sur disque ») est devenu inexact.
- **Texte alternatif de la galerie (D1)** — prévu : `alt` saisi, à défaut « {nom} — vue n ». Réalisé
  (`templates/catalog/show.html.twig`, `Product::getGalleryAlts()`) : l'`alt` saisi en administration est
  affiché depuis l'audit **I4** (lot 8), indexé par nom de fichier ; à défaut, la première vue (l'image
  principale) prend le nom du produit et les suivantes « {nom} — vue N », où N est le rang dans la galerie
  complète (image principale comprise, la première image de galerie est donc « vue 2 »). L'image principale n'a
  pas d'`alt` propre en base. Les vignettes ont `alt=""` (décoratives) ; leur bouton porte
  `aria-label="Afficher la vue N"`, et le texte alternatif de la vue est transmis à la vue principale par le
  contrôleur `gallery`.
- **Limites d'upload (D4, Conséquences, Alternatives écartées)** — prévu : `client_max_body_size` 16M partout
  (dev et préprod), nginx préprod inchangé, et l'alternative « limite plus grande pour `/admin` seulement »
  écartée comme fragile. Réalisé (`docker/nginx/default.conf`, `docker/nginx/preprod.conf`) :
  `client_max_body_size 1M` au niveau `server`, **16M seulement dans `location ^~ /admin`**, qui passe
  directement en FastCGI (sinon la limite de la location finale `index.php` s'appliquerait, constat du premier
  essai en 413) et réinclut les en-têtes de sécurité en préprod. PHP : `post_max_size = 16M` en dev et en
  préprod, `upload_max_filesize` 3M en préprod et 8M en dev. Vérifié : POST de 2 Mo sur `/contact` → 413, 12 Mo
  sur `/admin` accepté par nginx. Raison et source : audit lot 8, **B3** (surface d'envoi réduite hors
  back-office) ; l'alternative écartée a été rendue robuste par la location FastCGI directe.

### Catalogue et maisons (D7, D9)

- **Index `idx_product_active_family` (D7)** — D7 et `docs/architecture/database-schema.md` (index) laissent
  entendre que plus aucune requête ne filtre sur la famille depuis le retrait de `?famille=`. C'est inexact :
  `ProductRepository::findRelatedActive()` (« produits similaires » de la fiche) filtre
  `is_active = 1 AND instrument_family IN (:familles)`, que cet index peut servir. **Recommandation : garder
  l'index**, aucune migration. (Le paramètre `$famille` de `createActiveQueryBuilder()` n'est plus jamais
  renseigné : nettoyage de code possible, sans effet sur le schéma.)
- **Maisons (D9)** — `/maisons` reste classée **par groupe** comme prévu : un classement par type d'instrument a
  été essayé au lot 2 puis retiré à la demande de l'utilisateur (« remets comme avant », fiche `15-11`).
  Précision : le menu « Maisons » et l'aperçu de l'accueil utilisent la requête `SELECT DISTINCT brand,
  instrumentFamily` (`findActiveBrandsByFamily()`) ; la page `/maisons`, qui liste aussi les instruments de
  chaque maison, est construite à partir de la requête du catalogue (`findActiveForCatalog()`, mêmes
  garde-fou de 500 produits et mémorisation par requête HTTP dans `CatalogOverview`).

### Contact (D10)

- **`CONTACT_RECIPIENT` obligatoire en préprod** : `compose.preprod.yaml` exige la variable
  (`${CONTACT_RECIPIENT:?...}`) et `.env.preprod.dist` la laisse vide ; le défaut `boutique@mediator.test` ne
  vaut que pour le dev (`.env`). Raison et source : audit lot 8, **B4** (éviter un destinataire fictif en
  préprod).
- **« Rien en base »** : l'application ne crée aucune entité, mais le message (avec les données personnelles
  du visiteur) est stocké temporairement dans `messenger_messages` jusqu'à son envoi et reste dans le
  transport `failed` après échec définitif. D10 le signalait ; l'audit lot 8 **I2** demande de nuancer la
  formulation et de prévoir une purge de `failed` — reporté « avant la production » (`.claude/MEMORY.md`,
  « À faire »).
- Expressions régulières des champs texte et du téléphone ancrées par `\z` au lieu de `$` (audit lot 8, **I1**,
  `src/Dto/ContactData.php`, de même pour `Product::reference`).
- Templates d'email dans `templates/email/` (dossier existant, à côté de `order_confirmation.html.twig`) et non
  `templates/emails/` (fiche `15-31`).

### Front-end (D12, D13, D14, D15)

- **Version de Tailwind (D12)** : `v3.4.19` et non `v3.4.17` (dernière 3.4.x à l'installation, comme D12 le
  prévoyait) — `binary_version` de `config/packages/symfonycasts_tailwind.yaml`, empreinte
  `docker/tailwind/tailwindcss-v3.4.19-linux-x64.sha256`, `TAILWIND_VERSION` de `.github/workflows/ci.yaml`,
  `ARG TAILWIND_VERSION` de `docker/Dockerfile.prod` et commande du service `tailwind` de `compose.yaml`.
  Les quatre emplacements doivent rester alignés.
- **Installation vérifiée du binaire (D12)** : un script commun `docker/tailwind/install.sh` (téléchargement et
  contrôle SHA-256 **avant** toute exécution) sert à la CI, à `Dockerfile.prod` et, depuis l'audit lot 8
  **B5**, au service de dev `tailwind` (`install.sh v3.4.19 . && exec php bin/console tailwind:build --watch`),
  qui ne laisse plus le bundle télécharger un binaire non vérifié.
- **Polyfill importmap (D13, complément)** : `importmap_polyfill: false` (`config/packages/asset_mapper.yaml`),
  le polyfill `es-module-shims` étant servi par `ga.jspm.io` (hôte tiers) — lot 0.
- **Chargement des contrôleurs (D14)** — D14 annonçait « chargement `lazy` sauf `dropdown` ». C'est inexact :
  aucun contrôleur du projet (`dropdown`, `dialog`, `catalog_filter`, `gallery`, `password_toggle`, `confirm`)
  ne porte l'annotation `/* stimulusFetch: 'lazy' */` ; tous sont chargés **d'emblée** (eager), comme
  `live` (`"fetch": "eager"`). Seul `csrf_protection_controller.js` (recette Symfony) est `lazy`. Écart sans
  conséquence fonctionnelle (quelques Ko) ; passer les contrôleurs de page en `lazy` reste possible.
- **Contrôleur `confirm` et entrée `admin` (D14, D15)** : le `confirm()` inline des transitions du back-office
  est remplacé par un contrôleur Stimulus `confirm`, chargé par une seconde entrée AssetMapper `admin`
  (`assets/admin.js` : Stimulus seul, **sans** le CSS Tailwind, dont le « preflight » casserait EasyAdmin),
  déclarée par `DashboardController::configureAssets()`. `FrontAssetsTest` n'a plus d'exception (lot 7).
- **Thème de formulaire (D15)** : `templates/form/mediator_theme.html.twig` est appliqué par
  `{% form_theme form ... %}` dans les templates du site (inscription, contact, checkout), **pas** en global
  dans `twig.yaml` : EasyAdmin hériterait sinon de classes Tailwind. Le thème rend `aria-invalid` et
  `aria-describedby` seulement quand ils ont une valeur (correctif du lot 7).
- **Non réalisé (D15)** : pas de pages d'erreur personnalisées (aucune n'existait) ; boutons du paiement
  factice sans icône (le texte d'une icône en police s'ajouterait au libellé et casserait `selectButton()` des
  tests).

### Données de démo (D16)

- **Galeries** — prévu : 1 à 2 images réutilisant `demo-<famille>-1/2.jpg`. Réalisé : photos d'instruments de
  l'export Stitch, par sous-type et par vue (face, profil, détail), réencodées (≤ 1200 px) en **42 fichiers**
  `fixtures/images/galerie/*.jpg` par le script `fixtures/generate-gallery-images.php`, copiées sous le nom
  `demo-galerie-<sous-type>-<vue>.jpg` (donc protégées par `ProtegerFichiersDemoListener`) ; **0 à 3 images**
  par produit (66 lignes `product_image`). « Ukulélé baryton Récif » n'a pas de galerie (aucune photo de
  baryton). Raison : choix de l'utilisateur (mémoire « Étape 14, images », fiche `15-21`).
- **Origines** : absentes pour Kala, Ortega, Roosebeck et Muzikkon, par prudence (pays de fabrication
  incertain) ; D3 le permet (`origin` nullable, masqué s'il est vide).

### Correctifs hors ADR faits pendant l'étape

- **Inscription aux champs vides** : erreur 500 (`null` affecté aux propriétés `string` de `RegistrationData`),
  bug antérieur à l'étape ; corrigé en 422 (`empty_data` `''`, `setter` sur `plainPassword`), test
  `SecurityTest::testInscriptionAvecChampsVidesRenvoie422SansErreur500` (lot 7).
- **Remplacement d'image dans la même seconde** : `updated_at` étant stocké à la seconde, Doctrine ne voyait aucun
  changement et Vich n'écrivait pas le fichier (succès apparent) ; `setImageFile()` de `Product` et de
  `ProductImage` avance désormais `updatedAt` d'au moins 1 s (lot 2).
- **Position de galerie vide** : refusée en 422 (`empty_data` entier au lieu de `'0'` dans `ProductImageType`) ;
  corrigé (lot 2).
- **Messages flash vidés** : le gabarit du lot 4 lisait `app.flashes|length`, ce qui consommait les messages
  avant leur affichage ; corrigé au lot 5.
- **Ajustement de stock refusé** : la transaction manuelle du formulaire produit est annulée (`rollBack()` +
  `clear()`), rien n'est écrit (produit, galerie, fichiers) — audit lot 8, **B1**.
