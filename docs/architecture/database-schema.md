# Schéma de la base de données

> Étape 4 de `PLAN.md` — conception par l'agent `architecte` (2026-12-03), mise à jour par `redacteur-docs` (2026-12-10) d'après les entités, les migrations et la configuration réelles.
> Décisions et justification : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md),
> [ADR 0002 — Marque et sous-type](decisions/0002-marque-et-sous-type.md),
> [ADR 0003 — Commande et workflow](decisions/0003-commande-et-workflow-order-process.md).
> Statut : **définitif** — options Q1 à Q7 validées par l'utilisateur le 2026-12-03 (voir § 9) ;
> marque et sous-type (Q8, Q9) ajoutés le 2026-12-03 ; les variantes non retenues figurent en annexe A.
> Ajouts depuis la conception : `customer_order.shipping_in_cents` et `order_item.product_brand` (ADR 0003, migration du 2026-12-08), table technique `messenger_messages` (migration du 2026-12-09).
> Fiche produit enrichie (ADR 0004, migration `Version20261210132104` du 2026-12-10) : table `product_image` (galerie) et colonnes `reference`, `summary`, `origin`, `highlights`, `specifications` de `product`.

Contexte technique vérifié dans `vendor/` et la configuration :

- Doctrine ORM 3.8, DBAL 4.6, MariaDB 11.4 (`serverVersion=11.4.0-MariaDB` dans `DATABASE_URL`).
  DBAL choisit `MariaDB1010Platform`, **sans type UUID natif** : le type Doctrine `uuid`
  (`Symfony\Bridge\Doctrine\Types\UuidType`) est stocké en **`BINARY(16)`**.
- Symfony Workflow 7.4 : le `MethodMarkingStore` sait lire et écrire une `BackedEnum`
  (conversion par `$type::from()` d'après le type du premier paramètre du setter).
- Vich : mappings `products` (image principale) et `product_gallery` (galerie), même dossier `public/uploads/products`,
  namer `Base64Namer` (24 caractères). Mapping `products` : `delete_on_update` et `delete_on_remove` **à `false`**
  (décision Q5, pour que les images référencées par les `OrderItem` survivent au remplacement de l'image produit).
  Mapping `product_gallery` : à `true` (§ 4.2 ter).
- Messenger : bus `command.bus` avec le middleware `doctrine_transaction` ; `SendOrderConfirmation` et `SendContactMessage`
  passent par le transport `async` (Doctrine, table `messenger_messages`, `auto_setup=0`) ; les autres messages sont synchrones.
  En test, le transport est `in-memory://` et la table est exclue du schéma comparé (`doctrine.yaml`, `when@test`).

---

## 1. Vue d'ensemble

| Entité | Table | Rôle | Clé primaire |
| --- | --- | --- | --- |
| `App\Entity\User` | `user` | Compte client ou administrateur | UUIDv7 |
| `App\Entity\Product` | `product` | Instrument vendu (stock, prix, image) | UUIDv7 |
| `App\Entity\ProductImage` | `product_image` | Image de galerie d'une fiche produit (ADR 0004) | UUIDv7 |
| `App\Entity\Order` | `customer_order` | Commande et son statut de workflow | UUIDv7 |
| `App\Entity\OrderItem` | `order_item` | Ligne de commande figée (snapshot) | UUIDv7 |
| `App\Entity\ShippingAddress` | *(embarquée dans `customer_order`)* | Adresse de livraison figée (Q2) | — |
| `App\Enum\OrderStatus` | *(colonne `status`)* | Places du workflow `order_process` | — |
| `App\Enum\InstrumentFamily` | *(colonne `instrument_family`)* | Famille d'instrument du produit (Q1), dérivée du type | — |
| `App\Enum\InstrumentType` | *(colonne `instrument_type`)* | Sous-type d'instrument du produit (Q9) | — |
| *(technique, Messenger)* | `messenger_messages` | File du transport `async` (§ 4.9) | BIGINT auto-incrémenté |

Nommage des tables : la stratégie `underscore` est active (`doctrine.yaml`). `order` étant un
**mot réservé SQL**, la table de `Order` est nommée explicitement `customer_order`
(`#[ORM\Table(name: 'customer_order')]`) ; aucune citation par backquotes.

## 2. Diagramme

Schéma réel après les cinq migrations (enums `InstrumentFamily` et `InstrumentType`, marque en texte, adresse
embarquée, slug décoratif, référence lisible, frais de livraison, marque du snapshot, fiche produit enrichie).

```mermaid
erDiagram
    USER ||--o{ CUSTOMER_ORDER : "passe"
    CUSTOMER_ORDER ||--|{ ORDER_ITEM : "contient"
    PRODUCT |o--o{ ORDER_ITEM : "référence (SET NULL)"
    PRODUCT ||--o{ PRODUCT_IMAGE : "galerie (CASCADE)"

    USER {
        binary16 id PK "UUIDv7"
        varchar180 email UK
        json roles
        varchar255 password "haché"
        varchar100 first_name
        varchar100 last_name
        datetime created_at
    }
    PRODUCT {
        binary16 id PK "UUIDv7"
        varchar32 reference UK "ex. MED-LYR-007"
        varchar150 name
        varchar170 slug "décoratif"
        text description
        varchar200 summary "nullable, accroche carte"
        varchar120 origin "nullable"
        json highlights "liste {label, value}, 6 max"
        json specifications "liste {label, value}, 20 max"
        varchar80 brand "marque, texte libre"
        varchar30 instrument_family "InstrumentFamily, dérivée du type"
        varchar30 instrument_type "InstrumentType"
        int price_in_cents "unsigned"
        int stock "unsigned"
        varchar255 image_filename "nullable, Vich"
        tinyint is_active
        datetime created_at
        datetime updated_at
    }
    PRODUCT_IMAGE {
        binary16 id PK "UUIDv7"
        binary16 product_id FK "CASCADE"
        varchar255 image_filename "Vich, mapping product_gallery"
        varchar150 alt "nullable"
        smallint position "unsigned, 0 à 99"
        datetime updated_at
    }
    CUSTOMER_ORDER {
        binary16 id PK "UUIDv7"
        varchar20 reference UK "CMD-AAAAMMJJ-XXXXXX"
        binary16 customer_id FK
        varchar180 customer_email "snapshot"
        varchar20 status "OrderStatus"
        int total_in_cents "unsigned, lignes + livraison"
        int shipping_in_cents "unsigned, figé à la création"
        varchar150 shipping_full_name
        varchar255 shipping_street
        varchar255 shipping_street_complement "nullable"
        varchar20 shipping_postal_code
        varchar100 shipping_city
        char2 shipping_country_code
        varchar30 payment_provider "nullable"
        varchar255 payment_reference "nullable"
        int version "verrou optimiste"
        datetime created_at
        datetime updated_at
        datetime paid_at "nullable"
    }
    ORDER_ITEM {
        binary16 id PK "UUIDv7"
        binary16 order_id FK "CASCADE"
        binary16 product_id FK "nullable, SET NULL"
        varchar150 product_name "snapshot"
        varchar80 product_brand "snapshot"
        varchar255 product_image "snapshot, nullable"
        int unit_price_in_cents "snapshot, unsigned"
        int quantity "unsigned"
    }
```


## 3. Conventions communes à toutes les entités

- `declare(strict_types=1);`, attributs Doctrine (`#[ORM\...]`), contraintes `Symfony\Component\Validator\Constraints as Assert`.
- **Identifiant** : `#[ORM\Id] #[ORM\Column(type: UuidType::NAME, unique: true)] private Uuid $id;`
  affecté **dans le constructeur** par `Uuid::v7()` (pas de `#[GeneratedValue]`). L'identifiant
  existe donc avant le `persist()` (clé du panier, tests, snapshot). Type PHP de la propriété :
  `Symfony\Component\Uid\Uuid` (Doctrine réhydrate via `Uuid::fromString()`, qui renvoie une
  `UuidV7`) ; getter `getId(): Uuid`.
- UUIDv7 étendu à `OrderItem` (non exigé par le cahier des charges) pour
  l'uniformité : une seule façon d'écrire les requêtes, les factories et les routes.
- **Requêtes sur un UUID** (BINARY(16)) : toujours typer le paramètre —
  `->setParameter('id', $uuid, UuidType::NAME)` ou `$uuid->toBinary()`. `find()`/`#[MapEntity]`
  convertissent seuls. Routes : `requirements: ['id' => Requirement::UUID]` (commandes) ou UUID v7 selon la route.
- **Montants** : `int`, colonne `integer` `options: ['unsigned' => true]`, suffixe `InCents`
  dans le nom. **Aucun `float`, aucun `decimal`.** Formatage à l'affichage uniquement
  (filtre Twig `price` de `CatalogExtension`, devise EUR).
- **Dates** : `\DateTimeImmutable`, type `datetime_immutable`. Fuseau du conteneur :
  `Europe/Paris` (`docker/php/php.ini`).
- **Enums** : colonne `string` (`VARCHAR`) avec `enumType:`, **jamais de type `ENUM` SQL**
  (ajouter un cas ne doit pas exiger de migration de type de colonne).
- Pas de setter sur l'identifiant, ni sur les champs figés (snapshot, `createdAt`).

## 4. Entités

### 4.1 `User` — table `user`

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface` (créé à l'étape 4, aligné à l'étape 7).

| Propriété | Type PHP | Type Doctrine / colonne | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` → `BINARY(16)` PK | non | UUIDv7 au constructeur |
| `email` | `string` | `string(180)` **unique** | non | `NotBlank`, `Email`, `Length(max: 180)` ; `#[UniqueEntity('email')]` ; stocké en minuscules |
| `roles` | `array<string>` | `json` | non | `ROLE_USER` ajouté par `getRoles()` ; `ROLE_ADMIN` explicite |
| `password` | `string` | `string(255)` | non | hash (`password_hashers: auto`) ; jamais le mot de passe en clair |
| `firstName` | `string` | `string(100)` | non | `NotBlank`, `Length(max: 100)` |
| `lastName` | `string` | `string(100)` | non | `NotBlank`, `Length(max: 100)` |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | non | constructeur |
| `orders` | `Collection<Order>` | `OneToMany(mappedBy: 'customer')` | — | côté inverse, lecture seule, sans cascade |

Le mot de passe en clair du formulaire d'inscription vit dans un DTO `readonly`, jamais dans l'entité.

### 4.2 `Product` — table `product`

Classe annotée `#[Vich\Uploadable]`.

| Propriété | Type PHP | Type Doctrine / colonne | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` PK | non | UUIDv7 |
| `name` | `string` | `string(150)` | non | `NotBlank`, `Length(min: 2, max: 150)` |
| `slug` | `string` | `string(170)`, index simple `idx_product_slug` (non unique, voir § 7) | non | slug décoratif de l'URL `/produit/{id}/{slug}` (301 si différent) ; généré depuis `name` (`AsciiSlugger`, minuscules, 170 caractères au plus), non unique, jamais utilisé pour charger le produit |
| `description` | `string` | `text` | non | `NotBlank` |
| `brand` | `string` | `string(80)` | non | `NotBlank`, `Length(max: 80)` ; marque en texte libre (ADR 0002, D7) ; le setter applique `trim()` et réduit les espaces multiples, **sans changer la casse** ; pas d'index (à créer avec un futur filtre par marque) |
| `instrumentFamily` | `?InstrumentFamily` | `string(30)`, `enumType` | non | `NotNull` (§ 4.7) ; **dénormalisée** : écrite uniquement par `setInstrumentType()` (`= $type->family()`), **pas de `setInstrumentFamily()`** ; conservée pour le filtre `?famille=` et son index (ADR 0002, D6) |
| `instrumentType` | `?InstrumentType` | `string(30)`, `enumType` | non | `NotNull` (§ 4.8) ; `setInstrumentType(InstrumentType $type)` synchronise `instrumentFamily` |
| `priceInCents` | `int` | `integer` unsigned | non | `Positive`, `LessThanOrEqual(Product::MAX_PRICE_IN_CENTS)` (9 999 000, soit 99 990 €) ; prix TTC, sans ventilation de TVA (Q6) |
| `stock` | `int` | `integer` unsigned, défaut 0 | non | `PositiveOrZero`, `LessThanOrEqual(100 000)` ; **modifié côté vente uniquement par le `StockManager`** (§ 6) et par l'ajustement administrateur (`StockManager::adjust()`) |
| `imageFilename` | `?string` | `string(255)` | oui | rempli par Vich (`fileNameProperty`) ; jamais de BLOB |
| `imageFile` | `?File` | **non mappé** | — | `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]` + contrainte composée `#[ProductImageFile]` (`App\Validator\ProductImageFile`) : `Assert\Image` 2 Mo, JPEG / PNG / WebP, 4000 × 4000 px, 16 Mpx, fichier corrompu refusé. Même contrainte que `ProductImage::imageFile` (une seule définition). |
| `reference` | `string` | `string(32)` **unique** (`uniq_product_reference`) | non | `NotBlank`, `Length(3..32)`, `Regex` `^[A-Z0-9]+(?:-[A-Z0-9]+)*\z` ; le setter met en majuscules et retire les espaces ; saisie par l'administrateur (convention de démo `MED-<CODE>-<NNN>`, ex. `MED-LYR-007`), modifiable. Migration : `UPPER(HEX(id))` pour les lignes existantes |
| `summary` | `?string` | `string(200)` | oui | `Length(max: 200)` ; accroche de la carte catalogue (pas de troncature automatique de la description) |
| `origin` | `?string` | `string(120)` | oui | `Length(max: 120)` ; texte libre (ex. « Allemagne ») ; masqué à l'affichage si vide |
| `highlights` | `array` | `json`, non nul | non | liste ordonnée `list<{label, value}>` (pas un objet indexé par libellé) ; `Count(max: 6)` ; `label` 40 car. max, `value` 120 car. max ; le setter retire les espaces superflus et les paires vides, puis réindexe. Migration : `[]` |
| `specifications` | `array` | `json`, non nul | non | même forme ; `Count(max: 20)` ; `label` 60 car. max, `value` 255 car. max. Migration : `[]` |
| `images` | `Collection<ProductImage>` | `OneToMany(mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)`, `#[ORM\OrderBy(['position' => 'ASC'])]` | — | pas de colonne ; `Count(max: 5)` (`Product::MAX_GALLERY_IMAGES`) et `Assert\Valid` ; `getGalleryFilenames()` renvoie l'image principale puis la galerie, sans doublon |
| `isActive` | `bool` | `boolean`, défaut `true` | non | produit visible et achetable ; **retrait du catalogue sans suppression** |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | non | constructeur |
| `updatedAt` | `\DateTimeImmutable` | `datetime_immutable` | non | mis à jour par `setImageFile()` si un fichier est fourni (obligatoire pour que Vich détecte un changement d'image seule) et par `#[ORM\PreUpdate]` |

Méthode métier : `isPurchasable(int $quantity): bool` (`isActive && stock >= quantity`),
utilisée par le panier et par `OrderPlacer` — **vérification
indicative**, la garantie se fait au décrément (§ 6).

Contrainte de classe (ADR 0002, D9) : `#[Assert\Callback]` sur la méthode
`validateInstrumentType(ExecutionContextInterface $context): void`. Si `instrumentType` et
`instrumentFamily` sont non nuls et que `instrumentFamily !== instrumentType->family()`,
violation sur le chemin `instrumentType` : « Le type « {{ type }} » n'appartient pas à la
famille « {{ famille }} ». » (libellés via `label()`). Les valeurs nulles relèvent des `NotNull`.
Filet de sécurité contre un état écrit sans passer par le setter (réflexion, Foundry forcé, SQL).

### 4.2 bis `ProductImage` — table `product_image` (galerie)

Classe `#[Vich\Uploadable]`, entité modifiable (pas un snapshot). Créée par la migration `Version20261210132104` (ADR 0004, D1).

| Propriété | Type PHP | Type Doctrine / colonne | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` PK | non | UUIDv7 au constructeur |
| `product` | `Product` | `ManyToOne(inversedBy: 'images')`, `product_id` FK `onDelete: CASCADE` | non | la galerie disparaît avec son produit (lignes ; fichiers : § 4.2 ter) |
| `imageFilename` | `string` | `string(255)` | non | nom de fichier seul (CLAUDE.md §4.1), rempli par Vich |
| `imageFile` | `?File` | **non mappé** | — | `#[Vich\UploadableField(mapping: 'product_gallery', fileNameProperty: 'imageFilename')]` + `#[ProductImageFile]` ; `Assert\Callback` : une image sans fichier (ni nouveau ni existant) est refusée |
| `alt` | `?string` | `string(150)` | oui | `Length(max: 150)` ; texte alternatif saisi ; à défaut, la vue affiche le nom du produit |
| `position` | `int` | `smallint` unsigned | non | `Range(0..99)` ; ordre d'affichage |
| `updatedAt` | `\DateTimeImmutable` | `datetime_immutable` | non | mis à jour par `setImageFile()` (détection de changement par Vich) |

Index : `idx_product_image_position (product_id, position)` ; index de la FK `IDX_64617F034584665A (product_id)`.

L'image principale reste `Product::imageFilename` (carte, première vue de la fiche, snapshot `OrderItem::productImage`) ;
la galerie affiche l'image principale **puis** les `ProductImage`. Au total, une fiche montre 6 images au plus.
Les images de démo sont partagées entre produits : le nom de fichier est la clé, pas l'entité.

### 4.2 ter Fichiers image et Vich

- **Mapping `products`** (image principale) : `delete_on_update` et `delete_on_remove` à `false` (Q5) ; les fichiers restent sur disque pour les snapshots de commande.
- **Mapping `product_gallery`** (galerie) : `delete_on_update: true` et `delete_on_remove: true` ; le fichier d'une image retirée ou remplacée est supprimé du disque. Même dossier `public/uploads/products/` et même préfixe d'URL `/uploads/products`.
- **Namer** : `Base64Namer` (24 caractères, générateur cryptographique), extension déduite du contenu ; le nom d'origine n'est jamais repris.
- **Protection des fichiers `demo-*`** : `App\EventListener\ProtegerFichiersDemoListener` écoute `PRE_REMOVE` de Vich et annule la suppression d'un fichier dont le nom commence par `demo-`. Vich passe par cet événement aussi bien pour le remplacement (`clean`) que pour la suppression (`remove`). Les fichiers de démo sont partagés entre plusieurs fiches.
- **Snapshots** : `OrderItem` ne copie que l'image principale ; une image de galerie retirée ou remplacée ne touche donc aucune commande.
- **Limites connues** : la suppression d'un produit est désactivée dans le back-office (`ProductCrudController`) ; une suppression SQL directe d'un produit laisse ses fichiers de galerie sur disque (la ligne `product_image` part avec la FK `CASCADE`, pas le fichier).
- **Image principale** : jamais supprimée (mapping `products`), y compris quand elle est remplacée.

### 4.3 `Order` — table `customer_order`

| Propriété | Type PHP | Type Doctrine / colonne | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` PK | non | UUIDv7 ; utilisé dans les URL (`/compte/commandes/{id}`, `/commande/{id}/paiement-factice`) |
| `reference` | `string` | `string(20)` **unique** | non | référence lisible `CMD-AAAAMMJJ-XXXXXX` (6 caractères de l'alphabet base32 de Crockford, sans I, L, O, U), affichée dans l'email et le back-office |
| `customer` | `User` | `ManyToOne(inversedBy: 'orders')`, `customer_id` FK `onDelete: RESTRICT` | non | compte obligatoire (Q7) |
| `customerEmail` | `string` | `string(180)` | non | snapshot de l'email au moment de la commande (destinataire de la confirmation) |
| `status` | `OrderStatus` | `string(20)`, `enumType: OrderStatus::class` | non | initialisé à `OrderStatus::Cart` ; **écrit uniquement par le workflow** (§ 5) |
| `items` | `Collection<OrderItem>` | `OneToMany(mappedBy: 'order', cascade: ['persist'])` | — | pas de contrainte `Count` sur l'entité : la garde `subject.getItems().count() > 0` de la transition `submit` impose au moins une ligne ; pas d'`orphanRemoval` (lignes immuables) ; pas de `removeItem()` |
| `shippingInCents` | `int` | `integer` unsigned | non | frais de livraison TTC figés à la création (`app.shipping_flat_fee_in_cents` = 990, transmis par `OrderPlacer`) ; le constructeur refuse une valeur négative ; pas de setter |
| `totalInCents` | `int` | `integer` unsigned | non | **calculé** à chaque `addItem()` = `shippingInCents` + Σ `unitPriceInCents × quantity` ; pas de setter. `getSubtotalInCents()` = total − livraison |
| `shippingAddress` | `ShippingAddress` | `#[ORM\Embedded(class: ShippingAddress::class, columnPrefix: 'shipping_')]` | non | adresse figée à la commande (§ 4.5) |
| `paymentProvider` | `?string` | `string(30)` | oui | `fake` ; `stripe` plus tard (renseigné par `recordPayment()`, appelé par `PayOrderHandler`) |
| `paymentReference` | `?string` | `string(255)` | oui | identifiant de transaction de la passerelle (`FAKE-…` pour la passerelle factice) |
| `paidAt` | `?\DateTimeImmutable` | `datetime_immutable` | oui | renseigné par `markAsPaid()`, appelé par `OrderPaidSubscriber` sur `completed.pay` |
| `version` | `int` | `integer`, `#[ORM\Version]` | non | **verrou optimiste** (double clic « Simuler succès », transitions admin concurrentes) |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | non | constructeur |
| `updatedAt` | `\DateTimeImmutable` | `datetime_immutable` | non | `#[ORM\PreUpdate]` |

Construction : `Order::__construct(User $customer, ShippingAddress $shippingAddress, int $shippingInCents = 0)`
fixe l'UUID, la référence, l'email client (snapshot), les dates et le statut `cart`.
`addItem(OrderItem)` est refusé hors de la place `cart` (`LogicException`) ; la ligne doit appartenir à la commande.
La création complète se fait dans **une seule transaction** par `OrderPlacer::place()` (étape 9) :
création de la commande et des lignes, transition `submit`, `persist`. Le panier est vidé après le commit.

### 4.4 `OrderItem` — table `order_item` (snapshot immuable)

Classe `final`, `#[ORM\Entity(readOnly: true)]` : Doctrine insère la ligne puis **ignore
toute modification** au `flush()`. Tous les champs sont fixés par le constructeur privé ; **aucun setter**.

| Propriété | Type PHP | Type Doctrine / colonne | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` PK | non | UUIDv7 |
| `order` | `Order` | `ManyToOne(inversedBy: 'items')`, `order_id` FK `onDelete: CASCADE` | non | |
| `product` | `?Product` | `ManyToOne`, `product_id` FK `onDelete: SET NULL` | oui | lien de traçabilité, **sert au décrément de stock** ; jamais utilisé pour l'affichage |
| `productName` | `string` | `string(150)` | non | **snapshot** de `Product::name` |
| `productBrand` | `string` | `string(80)` | non | **snapshot** de `Product::brand` (ADR 0003, D4) ; ajouté par migration |
| `productImage` | `?string` | `string(255)` | oui | **snapshot** de `Product::imageFilename` (fichier conservé sur disque, Q5) |
| `unitPriceInCents` | `int` | `integer` unsigned | non | **snapshot** de `Product::priceInCents` |
| `quantity` | `int` | `integer` unsigned | non | `≥ 1` (exception `InvalidArgumentException` à la construction) ; pas de maximum sur la ligne : le panier limite à 10 par produit (`CartService::MAX_QUANTITY_PER_LINE`) et le total de la commande à 100 000 € |

Constructeur nommé : `OrderItem::fromProduct(Order $order, Product $product, int $quantity)`
copie nom, marque, image et prix. Méthode calculée `getLineTotalInCents(): int` (non stockée).

### 4.5 `ShippingAddress` — embarquable (Q2)

`#[ORM\Embeddable]`, `final class` (valeur sans setter, propriétés `private` fixées au constructeur ; la conception initiale prévoyait `readonly`, non retenu dans le code).

| Propriété | Type PHP | Colonne (`shipping_` + …) | Null | Validation |
| --- | --- | --- | --- | --- |
| `fullName` | `string` | `full_name` `string(150)` | non | `NotBlank`, `Length(max: 150)` |
| `street` | `string` | `street` `string(255)` | non | `NotBlank`, `Length(max: 255)` |
| `streetComplement` | `?string` | `street_complement` `string(255)` | oui | `Length(max: 255)` |
| `postalCode` | `string` | `postal_code` `string(20)` | non | `NotBlank`, `Length(max: 20)` (format libre) |
| `city` | `string` | `city` `string(100)` | non | `NotBlank`, `Length(max: 100)` |
| `countryCode` | `string` | `country_code` `string(2)` fixe | non | `Country` (ISO 3166-1 alpha-2) ; pays livrés : `CheckoutData::COUNTRIES` = BE, FR, LU, NL, ES (ADR 0003) |

Note : Doctrine hydrate les embarquables par réflexion ; la classe `final` à propriétés `private` fonctionne sans `readonly`.

### 4.6 `App\Enum\OrderStatus`

```php
enum OrderStatus: string
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
}
```

Méthodes implémentées : `label(): string` (libellé français), `isFinal(): bool` (`Cancelled`, `Refunded`).
Les valeurs (`value`) sont **exactement** les noms de places du workflow `order_process`
(vérifié par `tests/Workflow/OrderProcessDefinitionTest.php`).
Pas encore `TranslatableInterface` (traduction prévue).

### 4.7 `App\Enum\InstrumentFamily`

```php
enum InstrumentFamily: string
{
    case Lyre = 'lyre';
    case Ukulele = 'ukulele';
    case Luth = 'luth';
    case GuitareClassique = 'guitare_classique';
    case GuitareElectrique = 'guitare_electrique';
    case Basse = 'basse';
    case Harpe = 'harpe';
}
```

Méthodes : `label(): string` (libellé français ; traduction future par `instrument_family.<value>`),
`group(): InstrumentGroup` (ADR 0004, D8 : groupe d'affichage parmi les 5 sections du catalogue, les trois guitares dans `Guitare`) pour un regroupement de navigation sans colonne en base, et (ADR 0002)
`hasSubtypes(): bool` (faux pour les trois familles de guitare : leur type unique n'est pas réaffiché).

### 4.8 `App\Enum\InstrumentType` (ADR 0002)

Sous-type d'instrument, d'après le fichier fourni par l'utilisateur. **Chaque famille a au moins
un type** ; les trois familles de guitare ont **un seul type**, de même valeur que la famille
(les sous-types « classique / électrique / basse » du fichier sont déjà des familles). Valeurs
préfixées par la famille (unicité : « classique » existe pour la guitare et la harpe).

| Cas | Valeur | Libellé (`label()`) | Famille (`family()`) |
| --- | --- | --- | --- |
| `Lyre4Cordes` | `lyre_4_cordes` | Lyre 4 cordes | `Lyre` |
| `Lyre7Cordes` | `lyre_7_cordes` | Lyre 7 cordes | `Lyre` |
| `Lyre8Cordes` | `lyre_8_cordes` | Lyre 8 cordes | `Lyre` |
| `UkuleleSoprano` | `ukulele_soprano` | Ukulélé soprano | `Ukulele` |
| `UkuleleConcert` | `ukulele_concert` | Ukulélé concert | `Ukulele` |
| `UkuleleTenor` | `ukulele_tenor` | Ukulélé ténor | `Ukulele` |
| `UkuleleBaryton` | `ukulele_baryton` | Ukulélé baryton | `Ukulele` |
| `LuthMedieval` | `luth_medieval` | Luth médiéval | `Luth` |
| `LuthRenaissance` | `luth_renaissance` | Luth renaissance | `Luth` |
| `LuthBaroque` | `luth_baroque` | Luth baroque | `Luth` |
| `GuitareClassique` | `guitare_classique` | Guitare classique | `GuitareClassique` |
| `GuitareElectrique` | `guitare_electrique` | Guitare électrique | `GuitareElectrique` |
| `Basse` | `basse` | Basse | `Basse` |
| `HarpeClassique` | `harpe_classique` | Harpe classique | `Harpe` |
| `HarpeCeltique` | `harpe_celtique` | Harpe celtique | `Harpe` |
| `HarpeChromatique` | `harpe_chromatique` | Harpe chromatique | `Harpe` |

Méthodes : `label(): string` (libellé complet, affichable seul ; traduction future
`instrument_type.<value>`), `family(): InstrumentFamily` (`match` exhaustif, sans `default`),
`static forFamily(InstrumentFamily $family): list<self>` (ordre de déclaration). Colonne
`VARCHAR(30)` (valeur la plus longue : 18 caractères). Ajouter un cas ne demande aucune migration.

### 4.9 Table technique `messenger_messages`

Pas d'entité : table de la file Doctrine du transport `async` (`MESSENGER_TRANSPORT_DSN=doctrine://default?queue_name=async&auto_setup=0`).
Créée par la migration `Version20261209095359` (`auto_setup=0` : jamais de création à la volée).

| Colonne | Type | Null | Remarque |
| --- | --- | --- | --- |
| `id` | `BIGINT AUTO_INCREMENT` PK | non | |
| `body` | `LONGTEXT` | non | message sérialisé |
| `headers` | `LONGTEXT` | non | enveloppe Messenger (stamps) |
| `queue_name` | `VARCHAR(190)` | non | `async` ou `failed` |
| `created_at` | `DATETIME` | non | |
| `available_at` | `DATETIME` | non | date de disponibilité (relances : 1 s, 3 s, 9 s) |
| `delivered_at` | `DATETIME` | oui | |

Index : `(queue_name, available_at, delivered_at, id)`. Consommée par le service `worker` (voir [docker-setup.md](../devops/docker-setup.md)).

## 5. Statut de commande et workflow `order_process`

Contrainte : le métier n'appelle **jamais** `setStatus()`. Le `MethodMarkingStore` exige
une méthode publique `set<Property>()` : la propriété est donc protégée par une paire dédiée, nommée pour décourager tout autre usage.

- propriété Doctrine **`private OrderStatus $status = OrderStatus::Cart`** (`enumType`) ;
- lecture publique **`getStatus(): OrderStatus`** (affichage, filtres, EasyAdmin) ;
- **aucune méthode `setStatus()`** ;
- accès réservé au workflow : `getWorkflowMarking(): OrderStatus` et
  `setWorkflowMarking(OrderStatus $marking, array $context = []): void` (PHPDoc `@internal`
  « réservé au marking store du workflow `order_process` »). Seul le workflow les appelle (vérifié par `tests/Architecture/WorkflowMarkingUsageTest.php`).

Configuration réelle (`config/packages/workflow.yaml`) :

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            audit_trail:
                enabled: '%kernel.debug%'
            marking_store:
                type: method
                property: workflowMarking   # → getWorkflowMarking() / setWorkflowMarking()
            supports: [App\Entity\Order]
            places: 'App\Enum\OrderStatus::*'
            initial_marking: !php/enum App\Enum\OrderStatus::Cart
            transitions:
                submit:  { from: cart,            to: pending_payment, guard: 'subject.getItems().count() > 0' }
                pay:     { from: pending_payment, to: paid }
                ship:    { from: paid,            to: shipped }
                cancel:  { from: pending_payment, to: cancelled }
                refund:  { from: [paid, shipped], to: refunded }
```

Graphe (équivalent de `workflow:dump order_process`) :

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : submit (au moins une ligne)
    pending_payment --> paid : pay
    pending_payment --> cancelled : cancel
    paid --> shipped : ship
    paid --> refunded : refund
    shipped --> refunded : refund
    cancelled --> [*]
    refunded --> [*]
```

| Transition | De | Vers | Garde | Déclencheur |
| --- | --- | --- | --- | --- |
| `submit` | `cart` | `pending_payment` | au moins une ligne | `OrderPlacer::place()` |
| `pay` | `pending_payment` | `paid` | — | `PayOrderHandler` (message `PayOrder`) ; effets dans `OrderPaidSubscriber` |
| `cancel` | `pending_payment` | `cancelled` | — | `CancelOrderHandler` (abandon, rupture de stock, action admin) |
| `ship` | `paid` | `shipped` | — | admin, `ShipOrderHandler` |
| `refund` | `paid`, `shipped` | `refunded` | — | admin, `RefundOrderHandler` (sans remise en stock ni appel à la passerelle) |

`cart` n'a pas de sortie vers `cancelled` (une commande `cart` n'est pas persistée). Aucune garde de sécurité sur les transitions (ADR 0003). L'historique des transitions n'est pas stocké en base (`audit_trail` actif seulement en debug) ; une table `order_status_history` pourra venir plus tard.

## 6. Stock et concurrence (étape 10, implémentée)

Décrément au paiement, dans `App\Service\StockManager::decrementFor(Order)`, appelé par
`OrderPaidSubscriber` sur `workflow.order_process.completed.pay` :

```sql
UPDATE product SET stock = stock - :quantity WHERE id = :id AND stock >= :quantity AND is_active = true
```

(en DQL, paramètre `id` typé `UuidType::NAME`). Un `UPDATE` affectant 0 ligne → `InsufficientStockException`
(« n'est plus disponible », produit retiré compris). Un produit absent (`product_id` NULL) lève la même exception.

Garanties :

1. **Transaction unique** : `PayOrder` est dispatché sur `command.bus`, dont le middleware `doctrine_transaction`
   englobe `PayOrderHandler` (`apply('pay')`) et le subscriber. Une rupture annule aussi la transition.
   `PaymentProcessor` intercepte alors l'exception, réinitialise l'`EntityManager` et envoie `CancelOrder`
   dans une nouvelle transaction : la commande est annulée, « rien n'a été débité ».
2. **Ordre des décréments** : lignes triées par UUID (`ksort`) avant les `UPDATE`, pour éviter les interblocages.
3. **`#[ORM\Version]` sur `Order`** : deux « Simuler succès » simultanés ne paient pas deux fois ; la seconde
   transaction lève `OptimisticLockException`, traduite par `PaymentProcessor` en « déjà traitée » (sans erreur 500).
4. **Colonne `stock` unsigned** : filet de sécurité — MariaDB (mode strict) refuse toute valeur négative.
5. **Interblocage ou délai de verrou** (`DeadlockException`, `LockWaitTimeoutException`) : transaction annulée par la base,
   message « réessayez, rien n'a été débité » (`PaymentFeedback::TemporaryFailure`).
6. Les `UPDATE` DQL contournent l'UnitOfWork : ne pas réutiliser une entité `Product` chargée avant le décrément.
7. **Email** : `SendOrderConfirmation` est dispatché avec `DispatchAfterCurrentBusStamp` : il part après le commit,
   jamais pour une commande annulée. Transport `async` (Doctrine, § 4.9).

Ajustement administrateur : `StockManager::adjust(Uuid $id, int $delta): bool` (utilisé par `ProductCrudController`).
`UPDATE` conditionnel borné dans `[0 ; 100 000]` (`StockManager::MAX_STOCK`), sans lecture-écriture ; `false` si refusé, rien n'est modifié.

Alternatives écartées (ADR 0001 D5) : verrou pessimiste `SELECT … FOR UPDATE` sur chaque produit (correct mais
plus verbeux et plus long à tenir) ; `#[ORM\Version]` sur `Product` (provoque des conflits avec
l'édition EasyAdmin et impose de relire/rejouer en cas d'échec).

## 7. Index et contraintes

| Table | Index / contrainte | Raison |
| --- | --- | --- |
| `user` | `UNIQ email` | connexion, unicité du compte |
| `product` | `IDX (is_active, instrument_family)` (`idx_product_active_family`) | produits similaires de la fiche (`findRelatedActive()` : `is_active` + `instrument_family IN (...)`) ; l'ancien filtre `?famille=` du catalogue est retiré (ADR 0004, D7) |
| `product` | `UNIQ reference` (`uniq_product_reference`) | référence lisible unique (ADR 0004, D3) |
| `product_image` | `IDX (product_id, position)` (`idx_product_image_position`) ; `IDX product_id` (FK) | ordre de la galerie |
| `product` | *(aucun index sur `brand` ni `instrument_type`)* | aucun filtre ne les utilise (ADR 0002, D7-D8) ; un filtre `?marque=` ajoutera `IDX (is_active, brand)` ; un filtre `?type=` remplacera l'index famille par `IDX (is_active, instrument_family, instrument_type)`, le dépôt filtrant alors sur la famille **et** le type |
| `product` | `IDX (created_at)` (`idx_product_created_at`) | tri « nouveautés » |
| `product` | `IDX slug` (`idx_product_slug`, non unique) | inutile au chargement (toujours par UUID), conservé car inoffensif |
| `customer_order` | `UNIQ reference` | référence lisible unique |
| `customer_order` | `IDX (customer_id, created_at)` (`idx_order_customer_created`) | « Mes commandes » triées |
| `customer_order` | `IDX (status)` (`idx_order_status`) | filtres EasyAdmin |
| `order_item` | `IDX order_id`, `IDX product_id` (créés avec les FK) | |
| `messenger_messages` | `IDX (queue_name, available_at, delivered_at, id)` | lecture de la file par le worker |

Clés étrangères :

| FK | `ON DELETE` | Justification |
| --- | --- | --- |
| `customer_order.customer_id → user.id` | `RESTRICT` | un client ayant des commandes ne se supprime pas (anonymisation RGPD à prévoir plus tard) |
| `order_item.order_id → customer_order.id` | `CASCADE` | les lignes n'existent pas sans commande |
| `order_item.product_id → product.id` | `SET NULL` | l'historique survit à la suppression d'un produit grâce au snapshot |
| `product_image.product_id → product.id` | `CASCADE` | la galerie n'existe pas sans sa fiche (fichiers : § 4.2 ter) |
| `product` (aucune FK) | — | famille portée par l'enum `instrument_family` |

Aucune contrainte `CHECK` manuelle : `unsigned` couvre les valeurs négatives et Doctrine ne
compare pas les `CHECK` (elles seraient invisibles pour `doctrine:schema:validate`).

## 8. Règles de cohérence (invariants)

1. Aucun `float` ni `decimal` pour un montant ; tout montant est un `int` en centimes, `>= 0`.
2. `Order::totalInCents` = `shippingInCents` + Σ (`unitPriceInCents × quantity`) de ses lignes ; calculé par l'entité,
   jamais saisi. Test unitaire obligatoire.
3. Une `Order` hors place `cart` a au moins une ligne ; ses lignes ne changent plus.
4. `OrderItem` est immuable (`readOnly: true`, pas de setter) ; affichage d'une commande
   **toujours** depuis le snapshot, jamais depuis `product`.
5. `Order::status` n'est modifié que par le workflow `order_process` (`setWorkflowMarking()`).
6. `Product::stock >= 0` ; décrément de vente uniquement par `StockManager::decrementFor()` ; réapprovisionnement par l'admin via `StockManager::adjust()`.
7. Les URL publiques n'exposent que des UUIDv7 (produit, commande).
8. Les fichiers image restent sur disque (`public/uploads/products/`) ; la base ne stocke que
   le nom de fichier.
9. `Product::instrumentFamily === Product::instrumentType->family()` ; la famille n'est écrite
   que par `setInstrumentType()` et la cohérence est contrôlée par `Assert\Callback` (ADR 0002).
10. `Product::brand` est non vide, sans espaces en bord ni espaces multiples ; sa casse est
    celle saisie.
11. `Product::reference` est unique, en majuscules, au format `^[A-Z0-9]+(?:-[A-Z0-9]+)*$` (3 à 32 caractères).
12. Une fiche a au plus 5 `ProductImage` (galerie) ; `highlights` 6 paires au plus, `specifications` 20 au plus ; chaque
    paire est `{label, value}` (chaînes non vides, bornes de longueur) et la liste est réindexée.

## 9. Choix validés (2026-12-03)

| # | Sujet | Choix retenu | Conséquence dans le schéma |
| --- | --- | --- | --- |
| Q1 | Type d'instrument | enum `InstrumentFamily` | colonne `product.instrument_family` ; traductions dans `translations/` |
| Q2 | Adresse de livraison | embarquable `ShippingAddress` dans `Order` | colonnes `customer_order.shipping_*` |
| Q3 | Slug produit | `/produit/{id}/{slug}`, slug décoratif, 301 si différent | colonne `product.slug` non unique |
| Q4 | Référence de commande | `CMD-AAAAMMJJ-XXXXXX` | colonne `customer_order.reference` unique |
| Q5 | Images Vich | `delete_on_update: false`, `delete_on_remove: false` (mapping `products`) ; galerie `product_gallery` supprimée du disque (ADR 0004, D1) | aucune colonne ; `config/packages/vich_uploader.yaml` |
| Q6 | Prix et TVA | prix TTC, sans ventilation | aucune colonne de TVA |
| Q7 | Commande sans compte | compte obligatoire | `customer_order.customer_id` non nul |
| Q8 | Marque | texte libre `brand` sur `Product`, pas d'entité `Brand` | colonne `product.brand VARCHAR(80)` non nulle, sans index ; copie `order_item.product_brand` (ADR 0003, D4) |
| Q9 | Sous-type | enum `InstrumentType` (`family()`), un type unique par famille de guitare, famille dérivée du type et validée par `Assert\Callback` | colonne `product.instrument_type VARCHAR(30)` non nulle ; `instrument_family` conservée |

Détail argumenté et alternatives : [ADR 0001](decisions/0001-modele-de-donnees.md) (Q1 à Q7),
[ADR 0002](decisions/0002-marque-et-sous-type.md) (Q8, Q9), [ADR 0003](decisions/0003-commande-et-workflow-order-process.md)
(workflow, frais de livraison, pays) ; variantes non retenues : annexe A.

## 10. Migrations

Une migration par évolution, générée par `make:migration`, relue, appliquée avec
`doctrine:migrations:migrate -n`. Chaque `down()` doit être réversible. Jamais `doctrine:schema:update --force`.

| Migration | Contenu |
| --- | --- |
| `Version20261203093730` | schéma initial : tables `user`, `product`, `customer_order`, `order_item`, FK et index (base vide regroupée en une migration) |
| `Version20261203104808` | marque et sous-type (ADR 0002) : `product.brand` et `product.instrument_type` ajoutés, remplis (`'À renseigner'` et type par défaut de la famille) puis passés en `NOT NULL` |
| `Version20261208144612` | ADR 0003 : `customer_order.shipping_in_cents` et `order_item.product_brand` (`NOT NULL`) |
| `Version20261209095359` | table `messenger_messages` (transport `async`, § 4.9) |
| `Version20261210132104` | fiche produit enrichie (ADR 0004) : table `product_image` (FK `CASCADE`, index `(product_id, position)`) ; `product.reference` (nullable, remplie par `UPPER(HEX(id))`, puis `NOT NULL` et `UNIQUE`), `summary`, `origin`, `highlights` et `specifications` (JSON remplis `[]`, puis `NOT NULL`). Non destructive ; `down()` symétrique |

Le remplissage de la migration « marque et sous-type » est provisoire : la base de dev est rechargée par
`doctrine:fixtures:load -n`. Vérifications : `doctrine:schema:validate`, `doctrine:migrations:migrate prev` puis `migrate` (test du `down()`).

## Annexe A — Variantes écartées (pour mémoire, ne pas implémenter)

- **Entité `Category`** (alternative à l'enum, Q1) : table `category` (`id` UUIDv7, `name`
  unique, `slug` unique, `description`, `position`), `product.category_id` FK `RESTRICT`,
  CRUD EasyAdmin et factory dédiés. Écartée : liste de familles fermée, traduction plus lourde
  (contenu en base). Migration possible plus tard depuis les valeurs de `instrument_family`.
- **Entité `Address`** liée à `User` (Q2) : carnet d'adresses ; une adresse modifiée réécrirait
  l'historique, un snapshot resterait nécessaire. Pourra s'ajouter **en plus** de l'embarquable.
- **Pas d'adresse** (Q2) : parcours moins réaliste.
- **UUID seul / slug seul dans l'URL** (Q3) : moins lisible / contraire au cahier des charges.
- **Copie de l'image à l'achat** dans `uploads/orders/` (Q5) : plus de disque et de code.
- **Ventilation de TVA** (`vat_rate_basis_points` sur `product` et `order_item`) (Q6) : sans
  objet sans facturation.
- **Commande invité** (`customer_id` nullable) (Q7) : sécurité et tests plus complexes.
- **Entité `Brand`** (Q8) : écartée par l'utilisateur ; migration possible depuis `brand`.
- **Sous-type nullable pour les guitares**, **famille unique « guitare »**, **suppression de la
  colonne `instrument_family`**, **contrainte de validation personnalisée** (Q9) : voir
  ADR 0002, « Alternatives écartées ».
