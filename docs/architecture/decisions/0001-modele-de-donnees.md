# 0001 — Modèle de données de la boutique

- **Date :** 2026-12-03
- **Statut :** acceptée (2026-12-03) — D1 à D7, et options Q1 à Q7 validées par l'utilisateur le 2026-12-03
- **Auteur :** agent `architecte` (étape 4 de `PLAN.md`)
- **Détail du schéma :** [database-schema.md](../database-schema.md)

## Contexte

L'étape 4 pose le modèle Doctrine de la boutique d'instruments à corde pincée (lyre, ukulélé,
luth, guitare classique / électrique / basse, harpe). Le cahier des charges et `CLAUDE.md` §4.1
imposent : UUIDv7 pour `Product`, `Order`, `User` ; montants en centimes `int` ; `imageFilename`
en `VARCHAR(255)` ; `OrderItem` en snapshot immuable ; statut porté par l'enum
`App\Enum\OrderStatus` et modifié uniquement par le workflow `order_process` (`state_machine`) ;
stock décrémenté sur `workflow.order_process.completed.pay`. Le cahier des charges laisse au
stagiaire le choix d'une catégorie ou d'un type d'instrument.

Constats techniques (vérifiés dans `vendor/`) :

- DBAL 4.6 associe MariaDB 11.4 à `MariaDB1010Platform`, sans type UUID natif : le type
  `uuid` de Symfony est stocké en `BINARY(16)`.
- Workflow 7.4 : le `MethodMarkingStore` convertit les places vers une `BackedEnum` d'après le
  type du paramètre du setter, mais exige une méthode publique `set<Property>()`.
- Vich : `delete_on_update` et `delete_on_remove` sont à `true` pour le mapping `products`.
- Messenger : transport `sync` uniquement.

## Décisions

**D1 — Identifiants UUIDv7 partout.** Clé `uuid` (`BINARY(16)` sur MariaDB 11.4), affectée dans
le constructeur par `Uuid::v7()`, sans `#[GeneratedValue]`. Étendu à `OrderItem` pour l'uniformité. Paramètres de requête typés `UuidType::NAME`.

**D2 — Montants en centimes.** `int` PHP, colonne `integer` `unsigned`, suffixe `InCents`. Aucun
`float`, aucun `decimal`. `Order::totalInCents` est calculé par l'entité à partir des lignes.

**D3 — Snapshot `OrderItem`.** Entité `final`, `#[ORM\Entity(readOnly: true)]`, construite par
`OrderItem::fromProduct()` qui copie `productName`, `productImage`, `unitPriceInCents` ; aucun
setter. Le lien `product` est conservé (nullable, `ON DELETE SET NULL`) uniquement pour la
traçabilité et le décrément de stock. L'affichage d'une commande lit exclusivement le snapshot.

**D4 — Statut piloté par le workflow.** Propriété privée `status` (`VARCHAR(20)`,
`enumType: OrderStatus`), lecture par `getStatus()`, **pas de `setStatus()`**. Le marking store
`method` utilise la propriété virtuelle `workflowMarking` : `getWorkflowMarking()` /
`setWorkflowMarking(OrderStatus $marking, array $context = [])`, documentées `@internal`.
Valeurs de l'enum = noms des places. Noms de transitions proposés (`checkout`, `pay`, `ship`,
`cancel`, `refund`) à confirmer à l'étape 9.

**D5 — Stock : décrément atomique conditionnel.** `UPDATE product SET stock = stock - :q WHERE
id = :id AND stock >= :q` dans un `StockManager`, appelé par le subscriber de
`completed.pay` ; 0 ligne affectée → `InsufficientStockException`. Le handler de paiement
englobe `apply('pay')` + `flush()` dans `wrapInTransaction()`, de sorte qu'une rupture annule
la transition. Lignes traitées par ordre d'`id` produit (anti-interblocage). Colonne `stock`
`unsigned` en filet de sécurité.

**D6 — Verrou optimiste sur `Order`.** `#[ORM\Version]` : empêche un double paiement (double
clic, onglets multiples) et les transitions admin concurrentes.

**D7 — Nommage et conservation.** Table `customer_order` (`order` est réservé en SQL).
Enums stockés en `VARCHAR`, jamais en `ENUM` SQL. Produits retirés par `isActive = false`
plutôt que supprimés. `ON DELETE RESTRICT` entre commande et client, `CASCADE` entre ligne et
commande.

## Options validées (2026-12-03)

Synthèse des choix retenus par l'utilisateur :

| # | Sujet | Retenu |
| --- | --- | --- |
| Q1 | Type d'instrument | **B** — enum `App\Enum\InstrumentFamily` (colonne `instrument_family`) |
| Q2 | Adresse de livraison | **A** — embarquable `ShippingAddress` dans `Order` (colonnes `shipping_*`) |
| Q3 | Slug produit | **B** — `/produit/{uuid}/{slug}`, slug décoratif, redirection 301 si différent |
| Q4 | Référence de commande | **A** — `reference` unique `CMD-AAAAMMJJ-XXXXXX` |
| Q5 | Images Vich | **A** — `delete_on_update: false` et `delete_on_remove: false` (mapping `products`) |
| Q6 | Prix et TVA | **A** — prix TTC, sans ventilation |
| Q7 | Commande sans compte | **A** — compte obligatoire (`customer` non nul) |

Les autres options de chaque question sont conservées ci-dessous comme **alternatives
considérées** (non retenues).

### Q1 — Catégorie / type d'instrument

| Option | Avantages | Inconvénients |
| --- | --- | --- |
| **A. Entité `Category`** (liste plate) | Gérée dans EasyAdmin sans déploiement ; description et ordre par catégorie ; `AssociationField` + filtre natif ; extensible (hiérarchie, image) | Table, FK, CRUD et factory en plus ; jointure au catalogue ; **traduction du contenu en base** (bundle de traduction ou table dédiée) |
| **B. Enum `InstrumentFamily`** | Liste fermée déjà décidée (README) ; aucune jointure ; `ChoiceField` + `ChoiceFilter` EasyAdmin ; fixtures triviales (`randomElement(InstrumentFamily::cases())`) ; **traduction en/nl/es par fichiers `translations/`** via `TranslatableInterface` ; regroupement « guitares » par méthode `group()` | Ajouter une famille = modifier le code et déployer (sans migration grâce au `VARCHAR`) ; pas de contenu éditorial par famille |
| C. Champ texte libre | Le plus simple | Fautes de frappe, filtrage peu fiable, pas de traduction — **écartée** |

**Retenue : B** (A et C : alternatives considérées). La famille est un choix produit fermé et stable ; l'enum garde le modèle
simple, rend la traduction prévue (anglais, néerlandais, espagnol) triviale et évite un bundle de
traduction de contenu. Migration vers A possible plus tard : créer `category`, la remplir depuis
les valeurs distinctes de `instrument_family`, poser la FK, supprimer la colonne.

### Q2 — Adresse de livraison

A. **Embarquable `ShippingAddress`** dans `Order` (colonnes `shipping_*`) — snapshot cohérent
avec D3, aucune table en plus. B. Entité `Address` (carnet d'adresses du `User`) référencée par
`Order` — confortable pour l'utilisateur, mais une adresse modifiée réécrirait l'historique :
il faudrait de toute façon un snapshot. C. Pas d'adresse (l'expédition est simulée) — parcours
moins réaliste. **Retenue : A** (B et C : alternatives considérées) ; un carnet d'adresses pourra s'ajouter ensuite (B + A).

### Q3 — Slug produit

A. UUID seul. B. `/produit/{id}/{slug}` : slug stocké, non unique, généré depuis le nom,
décoratif (recherche toujours par UUID, redirection 301 si le slug diffère). C. Slug seul —
**écartée** (le cahier des charges impose l'UUID dans l'URL). **Retenue : B** (URL
lisibles pour le public de connaisseurs ; traduction ultérieure possible par langue).

### Q4 — Référence de commande lisible

A. Colonne `reference` unique `CMD-AAAAMMJJ-XXXXXX`. B. UUID seul. **Retenue : A**
(email de confirmation et échanges client lisibles ; l'URL garde l'UUID).

### Q5 — Images et snapshot

Avec `delete_on_update: true`, remplacer l'image d'un produit supprime le fichier référencé par
les `OrderItem` existants. A. Passer `delete_on_update` et `delete_on_remove` à `false` pour
`products` (fichiers orphelins à nettoyer plus tard par une commande). B. Copier l'image dans
`uploads/orders/` à l'achat (snapshot complet, plus de disque et de code). C. Statu quo avec
visuel de remplacement. **Retenue : A.**

### Q6 — Prix et TVA

A. Prix TTC, sans ventilation. B. Taux de TVA par produit (en points de base, `int`) et
ventilation HT/TVA figée dans `OrderItem`. **Retenue : A** (sandbox, pas de facturation).

### Q7 — Commande sans compte

A. Compte obligatoire (`customer` non nul). B. Commande invité (`customer` nullable).
**Retenue : A** (module Comptes imposé, parcours plus simple à sécuriser et tester).

## Conséquences

- Les requêtes DQL/QueryBuilder sur un identifiant doivent typer le paramètre UUID ; phpMyAdmin
  affiche les identifiants en hexadécimal.
- L'entité `Order` expose `setWorkflowMarking()` publiquement (contrainte du composant) : un
  test d'architecture vérifiera qu'elle n'est appelée nulle part dans `src/` hors workflow.
- Les `UPDATE` DQL de stock contournent l'UnitOfWork (rafraîchir les `Product` chargés).
- Après une rupture de stock au paiement, l'`EntityManager` est en état de rollback : le handler
  ne doit pas réutiliser les entités en mémoire.
- L'envoi de l'email de confirmation (synchrone) dans une transaction qui peut échouer reste à
  traiter à l'étape 10 (envoi après commit ou transport Messenger `doctrine`).
- Trois migrations successives (utilisateur, catalogue, commande) ; aucune `CHECK` manuelle.
- La traduction du **contenu** produit (nom, description) n'est pas couverte : ADR à prévoir
  avec la traduction (« Plus tard » de `PLAN.md`).

## Alternatives écartées

- `#[GeneratedValue]` avec `doctrine.uuid_generator` : identifiant indisponible avant `persist()`.
- `decimal` / `float` pour les montants : interdits (§4.1) et sources d'erreurs d'arrondi.
- Type `ENUM` SQL pour le statut : chaque nouvel état imposerait une migration de colonne.
- Marking store personnalisé écrivant la propriété privée par réflexion : plus de code, contourne
  l'outil natif de Workflow 7.4.
- Verrou pessimiste `FOR UPDATE` par produit, ou `#[ORM\Version]` sur `Product` : plus lourds,
  conflits avec l'édition EasyAdmin.
- Entité `Payment` séparée : inutile avec une seule tentative simulée ; `paymentProvider` et
  `paymentReference` sur `Order` suffisent jusqu'à Stripe.
- Contraintes `CHECK` SQL manuelles : invisibles pour la comparaison de schéma Doctrine ;
  `unsigned` suffit.
