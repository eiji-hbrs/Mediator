# Schéma de la base de données

> Étape 4 de `PLAN.md` — conception par l'agent `architecte` (2026-12-03).
> Décisions et justification : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md),
> [ADR 0002 — Marque et sous-type](decisions/0002-marque-et-sous-type.md).
> Statut : **définitif** — options Q1 à Q7 validées par l'utilisateur le 2026-12-03 (voir § 9) ;
> marque et sous-type (Q8, Q9) ajoutés le 2026-12-03 ; les variantes non retenues figurent en annexe A.

Contexte technique vérifié dans `vendor/` :

- Doctrine ORM 3.8, DBAL 4.6, MariaDB 11.4 (`serverVersion=11.4.0-MariaDB` dans `DATABASE_URL`).
  DBAL choisit `MariaDB1010Platform`, **sans type UUID natif** : le type Doctrine `uuid`
  (`Symfony\Bridge\Doctrine\Types\UuidType`) est stocké en **`BINARY(16)`**.
- Symfony Workflow 7.4 : le `MethodMarkingStore` sait lire et écrire une `BackedEnum`
  (conversion par `$type::from()` d'après le type du premier paramètre du setter).
- Vich : mapping `products` (`public/uploads/products`, `SmartUniqueNamer`,
  `delete_on_update` et `delete_on_remove` **à passer à `false`** — décision Q5, pour que les
  images référencées par les `OrderItem` survivent au remplacement de l'image produit).
- Messenger : transport `sync` uniquement (emails envoyés de façon synchrone).

---

## 1. Vue d'ensemble

| Entité | Table | Rôle | Clé primaire |
| --- | --- | --- | --- |
| `App\Entity\User` | `user` | Compte client ou administrateur | UUIDv7 |
| `App\Entity\Product` | `product` | Instrument vendu (stock, prix, image) | UUIDv7 |
| `App\Entity\Order` | `customer_order` | Commande et son statut de workflow | UUIDv7 |
| `App\Entity\OrderItem` | `order_item` | Ligne de commande figée (snapshot) | UUIDv7 |
| `App\Entity\ShippingAddress` | *(embarquée dans `customer_order`)* | Adresse de livraison figée (Q2) | — |
| `App\Enum\OrderStatus` | *(colonne `status`)* | Places du workflow `order_process` | — |
| `App\Enum\InstrumentFamily` | *(colonne `instrument_family`)* | Famille d'instrument du produit (Q1), dérivée du type | — |
| `App\Enum\InstrumentType` | *(colonne `instrument_type`)* | Sous-type d'instrument du produit (Q9) | — |

Nommage des tables : la stratégie `underscore` est active (`doctrine.yaml`). `order` étant un
**mot réservé SQL**, la table de `Order` est nommée explicitement `customer_order`
(`#[ORM\Table(name: 'customer_order')]`) ; aucune citation par backquotes.

## 2. Diagramme

Schéma définitif (enums `InstrumentFamily` et `InstrumentType`, marque en texte, adresse
embarquée, slug décoratif, référence lisible).

```mermaid
erDiagram
    USER ||--o{ CUSTOMER_ORDER : "passe"
    CUSTOMER_ORDER ||--|{ ORDER_ITEM : "contient"
    PRODUCT |o--o{ ORDER_ITEM : "référence (SET NULL)"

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
        varchar150 name
        varchar170 slug "décoratif"
        text description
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
    CUSTOMER_ORDER {
        binary16 id PK "UUIDv7"
        varchar20 reference UK "CMD-AAAAMMJJ-XXXXXX"
        binary16 customer_id FK
        varchar180 customer_email "snapshot"
        varchar20 status "OrderStatus"
        int total_in_cents "unsigned"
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
  convertissent seuls. Routes : `requirements: ['id' => Requirement::UUID_V7]`.
- **Montants** : `int`, colonne `integer` `options: ['unsigned' => true]`, suffixe `InCents`
  dans le nom. **Aucun `float`, aucun `decimal`.** Formatage à l'affichage uniquement
  (filtre Twig / `NumberFormatter`, devise EUR).
- **Dates** : `\DateTimeImmutable`, type `datetime_immutable`. Fuseau du conteneur :
  `Europe/Paris` (`docker/php/php.ini`).
- **Enums** : colonne `string` (`VARCHAR`) avec `enumType:`, **jamais de type `ENUM` SQL**
  (ajouter un cas ne doit pas exiger de migration de type de colonne).
- Pas de setter sur l'identifiant, ni sur les champs figés (snapshot, `createdAt`).

## 4. Entités

### 4.1 `User` — table `user`

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface` (généré par `make:user`
à l'étape 7, puis aligné sur ce schéma — ou créé dès l'étape 4, voir § 10).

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
| `slug` | `string` | `string(170)`, index simple `idx_product_slug` (non unique, voir § 7) | non | slug décoratif de l'URL `/produit/{id}/{slug}` (301 si différent) ; généré depuis `name` (`AsciiSlugger`), non unique, jamais utilisé pour charger le produit |
| `description` | `string` | `text` | non | `NotBlank` |
| `brand` | `string` | `string(80)` | non | `NotBlank`, `Length(max: 80)` ; marque en texte libre (ADR 0002, D7) ; le setter applique `trim()` et réduit les espaces multiples, **sans changer la casse** ; pas d'index (à créer avec un futur filtre par marque) |
| `instrumentFamily` | `?InstrumentFamily` | `string(30)`, `enumType` | non | `NotNull` (§ 4.7) ; **dénormalisée** : écrite uniquement par `setInstrumentType()` (`= $type->family()`), **pas de `setInstrumentFamily()`** ; conservée pour le filtre `?famille=` et son index (ADR 0002, D6) |
| `instrumentType` | `?InstrumentType` | `string(30)`, `enumType` | non | `NotNull` (§ 4.8) ; `setInstrumentType(InstrumentType $type)` synchronise `instrumentFamily` |
| `priceInCents` | `int` | `integer` unsigned | non | `Positive` ; prix TTC, sans ventilation de TVA (Q6) |
| `stock` | `int` | `integer` unsigned, défaut 0 | non | `PositiveOrZero` ; **modifié uniquement par le `StockManager`** côté vente (voir § 6) |
| `imageFilename` | `?string` | `string(255)` | oui | rempli par Vich (`fileNameProperty`) ; jamais de BLOB |
| `imageFile` | `?File` | **non mappé** | — | `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]` ; `Assert\Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])` |
| `isActive` | `bool` | `boolean`, défaut `true` | non | produit visible et achetable ; **retrait du catalogue sans suppression** |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | non | constructeur |
| `updatedAt` | `\DateTimeImmutable` | `datetime_immutable` | non | mis à jour par `setImageFile()` si un fichier est fourni (obligatoire pour que Vich détecte un changement d'image seule) et par `#[ORM\PreUpdate]` |

Méthode métier : `isPurchasable(int $quantity): bool` (`isActive && stock >= quantity`),
utilisée par le panier (étape 8) et la création de commande (étape 9) — **vérification
indicative**, la garantie se fait au décrément (§ 6).

Contrainte de classe (ADR 0002, D9) : `#[Assert\Callback]` sur la méthode
`validateInstrumentType(ExecutionContextInterface $context): void`. Si `instrumentType` et
`instrumentFamily` sont non nuls et que `instrumentFamily !== instrumentType->family()`,
violation sur le chemin `instrumentType` : « Le type « {{ type }} » n'appartient pas à la
famille « {{ famille }} ». » (libellés via `label()`). Les valeurs nulles relèvent des `NotNull`.
Filet de sécurité contre un état écrit sans passer par le setter (réflexion, Foundry forcé, SQL).

### 4.3 `Order` — table `customer_order`

| Propriété | Type PHP | Type Doctrine / colonne | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` PK | non | UUIDv7 ; utilisé dans les URL (`/commande/{id}`, `/paiement/{id}`) |
| `reference` | `string` | `string(20)` **unique** | non | référence lisible `CMD-AAAAMMJJ-XXXXXX` (6 caractères base32 aléatoires), affichée dans l'email et le back-office |
| `customer` | `User` | `ManyToOne(inversedBy: 'orders')`, `customer_id` FK `onDelete: RESTRICT` | non | compte obligatoire (Q7) |
| `customerEmail` | `string` | `string(180)` | non | snapshot de l'email au moment de la commande (destinataire de la confirmation) |
| `status` | `OrderStatus` | `string(20)`, `enumType: OrderStatus::class` | non | initialisé à `OrderStatus::Cart` au constructeur ; **écrit uniquement par le workflow** (§ 5) |
| `items` | `Collection<OrderItem>` | `OneToMany(mappedBy: 'order', cascade: ['persist'])` | — | `Count(min: 1)` ; pas d'`orphanRemoval` (lignes immuables) ; pas de `removeItem()` |
| `totalInCents` | `int` | `integer` unsigned | non | **calculé** à la création = Σ `unitPriceInCents × quantity` ; pas de setter |
| `shippingAddress` | `ShippingAddress` | `#[ORM\Embedded(class: ShippingAddress::class, columnPrefix: 'shipping_')]` | non | adresse figée à la commande (§ 4.5) |
| `paymentProvider` | `?string` | `string(30)` | oui | `fake` ; `stripe` plus tard (renseigné par la `PaymentGatewayInterface`) |
| `paymentReference` | `?string` | `string(255)` | oui | identifiant de transaction de la passerelle |
| `paidAt` | `?\DateTimeImmutable` | `datetime_immutable` | oui | renseigné à la transition `pay` (subscriber ou `markAsPaid()` appelé par le subscriber) |
| `version` | `int` | `integer`, `#[ORM\Version]` | non | **verrou optimiste** (double clic « Simuler succès », transitions admin concurrentes) |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | non | constructeur |
| `updatedAt` | `\DateTimeImmutable` | `datetime_immutable` | non | `#[ORM\PreUpdate]` |

Construction : `Order::__construct(User $customer, ShippingAddress $address)` puis
`addItem(OrderItem)` uniquement **avant** la sortie de la place `cart` (l'ajout lève une
`LogicException` si `status !== OrderStatus::Cart`) ; le total est recalculé à chaque `addItem()`.
La création complète (commande + lignes + transition `checkout`) se fait dans **une seule
transaction** par un service `OrderFactory`/`CheckoutHandler` (étape 9).

### 4.4 `OrderItem` — table `order_item` (snapshot immuable)

Classe `final`, `#[ORM\Entity(readOnly: true)]` : Doctrine insère la ligne puis **ignore
toute modification** au `flush()`. Tous les champs sont fixés par le constructeur ; **aucun setter**.

| Propriété | Type PHP | Type Doctrine / colonne | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` PK | non | UUIDv7 |
| `order` | `Order` | `ManyToOne(inversedBy: 'items')`, `order_id` FK `onDelete: CASCADE` | non | |
| `product` | `?Product` | `ManyToOne`, `product_id` FK `onDelete: SET NULL` | oui | lien de traçabilité, **sert au décrément de stock** ; jamais utilisé pour l'affichage |
| `productName` | `string` | `string(150)` | non | **snapshot** de `Product::name` |
| `productImage` | `?string` | `string(255)` | oui | **snapshot** de `Product::imageFilename` (fichier conservé sur disque, Q5) |
| `unitPriceInCents` | `int` | `integer` unsigned | non | **snapshot** de `Product::priceInCents` ; `Positive` |
| `quantity` | `int` | `integer` unsigned | non | `Positive`, `LessThanOrEqual(99)` (plafond panier, à confirmer à l'étape 8) |

Constructeur nommé recommandé : `OrderItem::fromProduct(Order $order, Product $product, int $quantity)`
qui copie nom, image et prix. Méthode calculée `getLineTotalInCents(): int` (non stockée).

### 4.5 `ShippingAddress` — embarquable (Q2)

`#[ORM\Embeddable]`, `final readonly class` (valeur immuable, remplacée en bloc si besoin).

| Propriété | Type PHP | Colonne (`shipping_` + …) | Null | Validation |
| --- | --- | --- | --- | --- |
| `fullName` | `string` | `full_name` `string(150)` | non | `NotBlank`, `Length(max: 150)` |
| `street` | `string` | `street` `string(255)` | non | `NotBlank` |
| `streetComplement` | `?string` | `street_complement` `string(255)` | oui | |
| `postalCode` | `string` | `postal_code` `string(20)` | non | `NotBlank`, `Length(max: 20)` (format libre : BE, NL, ES, FR…) |
| `city` | `string` | `city` `string(100)` | non | `NotBlank` |
| `countryCode` | `string` | `country_code` `string(2)` fixe | non | `Country` (ISO 3166-1 alpha-2) ; liste des pays livrés à décider à l'étape 9 |

Note : Doctrine hydrate les embarquables par réflexion ; une `readonly class` fonctionne
(Doctrine ORM 3 gère les propriétés `readonly`). Si `dev-symfony` rencontre un problème,
retomber sur une classe `final` à propriétés `private` sans setter.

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

Méthodes conseillées : `label(): string` (libellé français ; implémentation de
`TranslatableInterface` lors de la traduction), `isFinal(): bool` (`Cancelled`, `Refunded`).
Les valeurs (`value`) sont **exactement** les noms de places du workflow `order_process`.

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

Méthodes : `label(): string` (puis `TranslatableInterface` : clés `instrument_family.<value>`
dans `translations/messages.{fr,en,nl,es}.yaml`), `group(): string` (`guitare` pour les trois
guitares) pour un regroupement de navigation sans hiérarchie en base, et (ADR 0002)
`hasSubtypes(): bool` = `count(InstrumentType::forFamily($this)) > 1` (faux pour les trois
familles de guitare : leur type unique n'est pas réaffiché).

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

## 5. Statut de commande et workflow `order_process` (préparation de l'étape 9)

Contrainte : le métier n'appelle **jamais** `setStatus()`. Or le `MethodMarkingStore` exige
une méthode publique `set<Property>()`. Conception retenue :

- propriété Doctrine **`private OrderStatus $status`** ;
- lecture publique **`getStatus(): OrderStatus`** (affichage, filtres, EasyAdmin) ;
- **aucune méthode `setStatus()`** ;
- accès réservé au workflow par une paire dédiée, nommée pour décourager tout autre usage :
  `getWorkflowMarking(): OrderStatus` et
  `setWorkflowMarking(OrderStatus $marking, array $context = []): void` (PHPDoc `@internal`
  « réservé au marking store du workflow `order_process` »).

Configuration prévue (étape 9, `config/packages/workflow.yaml`) :

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            marking_store:
                type: method
                property: workflowMarking   # → getWorkflowMarking() / setWorkflowMarking()
            supports: [App\Entity\Order]
            initial_marking: cart
            places: [cart, pending_payment, paid, shipped, cancelled, refunded]
            transitions:
                checkout: { from: cart, to: pending_payment }
                pay:      { from: pending_payment, to: paid }
                ship:     { from: paid, to: shipped }
                cancel:   { from: [cart, pending_payment], to: cancelled }
                refund:   { from: [paid, shipped], to: refunded }
```

Le typage `OrderStatus` du paramètre suffit : Workflow 7.4 convertit la place (chaîne) par
`OrderStatus::from()`. Les noms de transitions sont **proposés** ; l'étape 9 (`architecte`) les
confirme. Un test d'architecture (étape 9, `testeur`) vérifiera qu'aucun fichier de `src/`
hors entité n'appelle `setWorkflowMarking(`. Alternative écartée : marking store personnalisé
écrivant la propriété privée par réflexion (plus de code, contourne l'outil natif).

Aucune colonne n'est ajoutée pour l'historique des transitions (hors périmètre ; une table
`order_status_history` pourra venir avec Stripe/remboursements).

## 6. Stock et concurrence (préparation de l'étape 10)

Stratégie retenue : **décrément atomique conditionnel** dans un service `App\Service\StockManager`
appelé par l'`EventSubscriber` de `workflow.order_process.completed.pay` :

```sql
UPDATE product SET stock = stock - :qty WHERE id = :id AND stock >= :qty
```

(en DQL `UPDATE App\Entity\Product p SET p.stock = p.stock - :qty WHERE p.id = :id AND p.stock >= :qty`,
paramètre `id` typé `UuidType::NAME`). Si le nombre de lignes affectées vaut 0 → exception
métier `InsufficientStockException`.

Garanties complémentaires :

1. **Transaction unique** : le handler de paiement exécute
   `EntityManager::wrapInTransaction()` autour de `workflow->apply($order, 'pay')` + `flush()`.
   Le subscriber s'exécutant pendant `apply()`, ses `UPDATE` font partie de la même transaction :
   une rupture de stock annule aussi la transition (la commande reste `pending_payment`).
   Après un rollback, l'`EntityManager` est fermé/incohérent : le handler doit le signaler
   (flash) sans réutiliser l'entité en mémoire.
2. **Ordre des décréments** : trier les lignes par `product.id` avant les `UPDATE` (évite les
   interblocages entre deux commandes portant sur les mêmes produits).
3. **`#[ORM\Version]` sur `Order`** : deux requêtes « Simuler succès » simultanées ne peuvent
   pas payer deux fois (la seconde lève `OptimisticLockException` au `flush()` → rollback,
   y compris de ses décréments).
4. **Colonne `stock` unsigned** : filet de sécurité — MariaDB (mode strict) refuse toute valeur
   négative.
5. `product_id` peut être `NULL` (produit supprimé) : le `StockManager` traite ce cas comme
   une indisponibilité (exception), d'où la recommandation de désactiver (`isActive = false`)
   plutôt que supprimer un produit.
6. Les `UPDATE` DQL contournent l'UnitOfWork : les entités `Product` déjà chargées doivent être
   rafraîchies (`refresh()`) si elles sont réutilisées dans la même requête.

Point pour l'étape 10 : l'email de confirmation est envoyé de façon **synchrone** (transport
`sync`) ; s'il part dans le subscriber puis que la transaction échoue, un email serait envoyé
pour une commande non payée. À trancher à l'étape 10 : envoi après commit, ou transport
Messenger `doctrine` (le message est alors annulé avec la transaction ; nécessite la table
`messenger_messages` et donc une migration).

Alternatives écartées : verrou pessimiste `SELECT … FOR UPDATE` sur chaque produit (correct mais
plus verbeux et plus long à tenir) ; `#[ORM\Version]` sur `Product` (provoque des conflits avec
l'édition EasyAdmin et impose de relire/rejouer en cas d'échec).

## 7. Index et contraintes

| Table | Index / contrainte | Raison |
| --- | --- | --- |
| `user` | `UNIQ email` | connexion, unicité du compte |
| `product` | `IDX (is_active, instrument_family)` | filtrage du catalogue (`?famille=`) ; inchangé par l'ADR 0002 |
| `product` | *(aucun index sur `brand` ni `instrument_type`)* | aucun filtre ne les utilise (ADR 0002, D7-D8) ; un filtre `?marque=` ajoutera `IDX (is_active, brand)` ; un filtre `?type=` remplacera l'index famille par `IDX (is_active, instrument_family, instrument_type)`, le dépôt filtrant alors sur la famille **et** le type |
| `product` | `IDX (created_at)` | tri « nouveautés » |
| `product` | `IDX slug` (`idx_product_slug`, non unique) | déclaré dans l'entité lors de l'implémentation ; inutile au chargement (toujours par UUID), conservé car inoffensif |
| `customer_order` | `UNIQ reference` | référence lisible unique |
| `customer_order` | `IDX (customer_id, created_at)` | « Mes commandes » triées |
| `customer_order` | `IDX (status)` | filtres EasyAdmin |
| `order_item` | `IDX order_id`, `IDX product_id` (créés avec les FK) | |

Clés étrangères :

| FK | `ON DELETE` | Justification |
| --- | --- | --- |
| `customer_order.customer_id → user.id` | `RESTRICT` | un client ayant des commandes ne se supprime pas (anonymisation RGPD à prévoir plus tard) |
| `order_item.order_id → customer_order.id` | `CASCADE` | les lignes n'existent pas sans commande |
| `order_item.product_id → product.id` | `SET NULL` | l'historique survit à la suppression d'un produit grâce au snapshot |
| `product` (aucune FK) | — | famille portée par l'enum `instrument_family` |

Aucune contrainte `CHECK` manuelle : `unsigned` couvre les valeurs négatives et Doctrine ne
compare pas les `CHECK` (elles seraient invisibles pour `doctrine:schema:validate`).

## 8. Règles de cohérence (invariants)

1. Aucun `float` ni `decimal` pour un montant ; tout montant est un `int` en centimes, `>= 0`.
2. `Order::totalInCents` = Σ (`unitPriceInCents × quantity`) de ses lignes ; calculé par l'entité,
   jamais saisi. Test unitaire obligatoire.
3. Une `Order` hors place `cart` a au moins une ligne ; ses lignes ne changent plus.
4. `OrderItem` est immuable (`readOnly: true`, pas de setter) ; affichage d'une commande
   **toujours** depuis le snapshot, jamais depuis `product`.
5. `Order::status` n'est modifié que par le workflow `order_process` (`setWorkflowMarking()`).
6. `Product::stock >= 0` ; décrément uniquement par `StockManager` (et réapprovisionnement par
   l'admin dans EasyAdmin).
7. Les URL publiques n'exposent que des UUIDv7 (produit, commande).
8. Les fichiers image restent sur disque (`public/uploads/products/`) ; la base ne stocke que
   le nom de fichier.
9. `Product::instrumentFamily === Product::instrumentType->family()` ; la famille n'est écrite
   que par `setInstrumentType()` et la cohérence est contrôlée par `Assert\Callback` (ADR 0002).
10. `Product::brand` est non vide, sans espaces en bord ni espaces multiples ; sa casse est
    celle saisie.

## 9. Choix validés (2026-12-03)

| # | Sujet | Choix retenu | Conséquence dans le schéma |
| --- | --- | --- | --- |
| Q1 | Type d'instrument | enum `InstrumentFamily` | colonne `product.instrument_family` ; traductions dans `translations/` |
| Q2 | Adresse de livraison | embarquable `ShippingAddress` dans `Order` | colonnes `customer_order.shipping_*` |
| Q3 | Slug produit | `/produit/{id}/{slug}`, slug décoratif, 301 si différent | colonne `product.slug` non unique |
| Q4 | Référence de commande | `CMD-AAAAMMJJ-XXXXXX` | colonne `customer_order.reference` unique |
| Q5 | Images Vich | `delete_on_update: false`, `delete_on_remove: false` (mapping `products`) | aucune colonne ; `config/packages/vich_uploader.yaml` |
| Q6 | Prix et TVA | prix TTC, sans ventilation | aucune colonne de TVA |
| Q7 | Commande sans compte | compte obligatoire | `customer_order.customer_id` non nul |
| Q8 | Marque | texte libre `brand` sur `Product`, pas d'entité `Brand` | colonne `product.brand VARCHAR(80)` non nulle, sans index |
| Q9 | Sous-type | enum `InstrumentType` (`family()`), un type unique par famille de guitare, famille dérivée du type et validée par `Assert\Callback` | colonne `product.instrument_type VARCHAR(30)` non nulle ; `instrument_family` conservée |

Détail argumenté et alternatives : [ADR 0001](decisions/0001-modele-de-donnees.md) (Q1 à Q7),
[ADR 0002](decisions/0002-marque-et-sous-type.md) (Q8, Q9) ; variantes non retenues : annexe A.

## 10. Ordre de création (entités et migrations)

Conception initiale : une migration par lot, générée par `make:migration`, relue, appliquée avec
`doctrine:migrations:migrate -n`, puis contrôlée par `doctrine:schema:validate`. Chaque `down()`
doit être réversible. Jamais `doctrine:schema:update --force`.

**Réalisé (2026-12-03) :** la base étant vide, les trois lots ont été regroupés dans une seule
migration « schéma initial », `migrations/Version20261203093730.php` (tables `user`, `product`,
`customer_order`, `order_item`), `down()` testé. Les migrations suivantes seront une par
évolution.

1. **Enums** `App\Enum\OrderStatus` et `App\Enum\InstrumentFamily` — pas de migration.
2. **Lot 1 — `User`** (`make:user` possible : `email` comme identifiant, hachage activé ; puis
   UUIDv7 et champs du § 4.1). Le fournisseur `security.yaml` reste à l'étape 7.
   Migration `Version…` : table `user`.
3. **Lot 2 — catalogue** : `Product` (Vich) ; passage de `delete_on_update` et
   `delete_on_remove` à `false` dans `vich_uploader.yaml`. Migration : table `product`.
4. **Lot 3 — commande** : `ShippingAddress`, `Order`, `OrderItem`.
   Migration : tables `customer_order` et `order_item`, FK et index.
5. Vérifications : `doctrine:schema:validate`, `doctrine:migrations:migrate prev` puis
   `migrate` (test du `down()`), lints (`verificateur`).

Table `messenger_messages` : **non** créée à cette étape (dépend de la décision de l'étape 10).

### Migration « marque et sous-type » (ADR 0002, à créer)

Générée par `make:migration` après modification de `Product`, puis **éditée à la main** pour
remplir les lignes existantes avant le passage en `NOT NULL` (une colonne enum vide ferait
échouer l'hydratation). `up()` :

1. `ALTER TABLE product ADD brand VARCHAR(80) DEFAULT NULL, ADD instrument_type VARCHAR(30) DEFAULT NULL` ;
2. `UPDATE product SET brand = 'À renseigner'` ;
3. `UPDATE product SET instrument_type = CASE instrument_family
   WHEN 'lyre' THEN 'lyre_7_cordes' WHEN 'ukulele' THEN 'ukulele_soprano'
   WHEN 'luth' THEN 'luth_renaissance' WHEN 'harpe' THEN 'harpe_celtique'
   ELSE instrument_family END` (les trois familles de guitare ont un type de même valeur) ;
4. `ALTER TABLE product MODIFY brand VARCHAR(80) NOT NULL, MODIFY instrument_type VARCHAR(30) NOT NULL`.

`down()` : `ALTER TABLE product DROP brand, DROP instrument_type`. Aucun index ajouté ni
supprimé. Les valeurs de remplissage sont provisoires : la base de dev est ensuite rechargée par
`doctrine:fixtures:load -n`. Vérifications : `doctrine:schema:validate` (mapping sans `default`,
donc colonnes sans `DEFAULT` en base), `doctrine:migrations:migrate prev` puis `migrate`.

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
