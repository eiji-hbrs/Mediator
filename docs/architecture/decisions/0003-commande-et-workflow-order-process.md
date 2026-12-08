# 0003 — Commande et workflow `order_process`

- **Statut :** accepté (2026-12-08) ; questions métier tranchées par l'utilisateur (D8)
- **Étape :** 9 du `PLAN.md` (prépare l'étape 10, paiement factice)
- **Liens :** ADR 0001 (D4 statut piloté par le workflow, D5 stock atomique, D6 verrou optimiste),
  ADR 0002 (question ouverte : marque dans le snapshot `OrderItem`)

## Contexte

Le panier vit en session depuis l'étape 8 (`CartService`, paires `[uuid => quantité]`, prix et
stocks relus en base à chaque lecture). Les entités `Order`, `OrderItem`, `ShippingAddress` et
l'enum `OrderStatus` existent depuis l'étape 4, mais `config/packages/workflow.yaml` contient
`workflows: null` : aucune machine à états n'est déclarée et rien ne crée de commande.

Contraintes : `CLAUDE.md` §4.1, §4.3, §4.4, §5 ; cahier des charges (module Commande :
« création depuis le panier, lignes figées au moment de l'achat — transaction ; snapshot
`OrderItem` » ; module Après paiement : stock et email sur `workflow.order_process.completed.pay`).

Constats techniques (vérifiés dans `vendor/`, Symfony 7.4) :

- `MethodMarkingStore` convertit la place vers la `BackedEnum` d'après le type du paramètre de
  `setWorkflowMarking()` et relit l'enum via `->value` (support ajouté en 7.4).
- La configuration accepte `places: 'App\Enum\OrderStatus::*'` (motif `FQCN::glob` sur les
  constantes, donc les cas d'enum) et des `!php/enum` dans `from`, `to` et `initial_marking`.
- `Order::addItem()` refuse toute ligne hors de l'état `cart` ; `Order::__construct()` place la
  commande en `cart`.

## Décisions

**D1 — Machine à états `order_process`** (`config/packages/workflow.yaml`) :

| Élément | Valeur |
| --- | --- |
| `type` | `state_machine` |
| `marking_store` | `type: method`, `property: workflowMarking` (→ `getWorkflowMarking()` / `setWorkflowMarking(OrderStatus)`) |
| `supports` | `App\Entity\Order` |
| `initial_marking` | `!php/enum App\Enum\OrderStatus::Cart` |
| `places` | `'App\Enum\OrderStatus::*'` (les places **sont** les cas de l'enum, par construction) |
| `audit_trail` | `enabled: '%kernel.debug%'` (journal des transitions en dev) |

| Transition | `from` | `to` | Garde | Déclenchée par |
| --- | --- | --- | --- | --- |
| `submit` | `cart` | `pending_payment` | `subject.getItems().count() > 0` | `OrderPlacer` (étape 9) |
| `pay` | `pending_payment` | `paid` | aucune (le stock est garanti par l'UPDATE atomique) | gestionnaire de paiement (étape 10) |
| `ship` | `paid` | `shipped` | aucune | back-office (étape 11) |
| `cancel` | `pending_payment` | `cancelled` | aucune | « Simuler abandon » (étape 10), rupture au paiement, back-office |
| `refund` | `paid`, `shipped` | `refunded` | aucune | back-office (étape 11) |

Un échec de paiement (« fonds insuffisants ») **n'est pas une transition** : la commande reste
`pending_payment` et peut être repayée. Les gardes ne portent **aucune règle de sécurité**
(`is_granted`) : l'autorisation se fait dans les contrôleurs (voter, `ROLE_ADMIN`) pour que les
services, commandes console et tests puissent appliquer les transitions sans jeton.

**D2 — Pas de commande `cart` en base.** Le panier reste en session. L'`Order` est construit
en mémoire à l'état `cart` (marquage initial), reçoit ses lignes via `addItem()`, puis
`submit` est appliqué **avant** `persist()`, dans la même transaction. La place `cart` existe
dans le workflow (imposée par le cahier des charges et nécessaire à `addItem()`) mais aucune
ligne `customer_order` n'est jamais enregistrée à cet état.

**D3 — `App\Service\OrderPlacer::place(User, ShippingAddress, string $cartFingerprint): Order`.**

1. Lit `CartService::getItems()` ; panier vide → `OrderPlacementException`.
2. Recalcule l'empreinte du panier (`CartService::fingerprint()` : SHA-256 de la liste triée
   `uuid:quantité:prixUnitaireEnCentimes`) et la compare (`hash_equals`) à celle du formulaire,
   calculée à l'affichage du récapitulatif. Différence (prix changé, produit désactivé ou purgé,
   quantité ramenée au stock) → `OrderPlacementException` « Votre panier a changé, vérifiez le
   récapitulatif » ; rien n'est écrit.
3. `EntityManager::wrapInTransaction()` : vérification indicative `Product::isPurchasable()`
   par ligne, `new Order()` (frais de livraison figés, D8), `OrderItem::fromProduct()` +
   `addItem()` par ligne, total en `int` calculé par `Order` (lignes + frais), `$orderProcess->apply($order, 'submit')`, `persist()`.
4. **Après** le commit seulement : `CartService::clear()`. En cas d'exception, le panier est
   conservé.

Le stock **n'est ni réservé ni décrémenté** à `submit` (ADR 0001 D5 : décrément au paiement).

**D4 — Snapshot de la marque.** `OrderItem` reçoit `productBrand` (`VARCHAR(80)`, non nul,
copié de `Product::getBrand()` dans le constructeur). Pour un public de connaisseurs, la marque
fait partie de l'identité de l'instrument (« Camac — Aurore ») ; sans copie, l'historique et
l'email afficheraient une marque modifiable ou perdue à la suppression du produit (FK `SET
NULL`), ce qui viole le principe du snapshot. Le sous-type n'est pas copié (non affiché dans
l'historique). Migration requise (agent `migrations`) ; aucune ligne `order_item` n'existe
encore (pas de commande dans `AppStory`), la colonne peut être `NOT NULL` sans valeur par défaut.

**D5 — Accès aux commandes.** Routes `/commande` (checkout) et `/compte/commandes[/{id}]`
réservées à `ROLE_USER` (`access_control` + `#[IsGranted]`). URL par **UUID** (`Requirement::UUID`,
`#[MapEntity]`) ; la référence `CMD-…` n'est qu'affichée (UUIDv7 : 74 bits aléatoires contre 30).
`App\Security\Voter\OrderVoter`, attribut `ORDER_VIEW` (l'étape 10 ajoutera `ORDER_PAY`) :
accordé si et seulement si `order.customer` est l'utilisateur connecté (comparaison des UUID).
L'administrateur consulte les commandes dans EasyAdmin, pas sur les routes client.

**D6 — Double soumission.** CSRF du formulaire (`submit`, sans état, déjà configuré) ;
verrou de session natif de PHP (deux requêtes d'une même session sont sérialisées) ; panier
vidé après commit, donc une seconde soumission trouve un panier vide et est redirigée vers
le panier. Pas de jeton d'idempotence supplémentaire. Côté paiement, `#[ORM\Version]` sur
`Order` (ADR 0001 D6) protège `pay`.

**D7 — Paiement, stock et email (cadre fixé pour l'étape 10).**

- Le gestionnaire de paiement (derrière `PaymentGatewayInterface`) exécute
  `wrapInTransaction(fn () => $orderProcess->apply($order, 'pay'))`.
- `OrderPaidSubscriber` écoute `workflow.order_process.completed.pay` : appelle
  `StockManager::decrementFor($order)` (UPDATE DQL conditionnel `stock >= :q`, produits triés
  par UUID) puis `Order::markAsPaid()`. Il s'exécute **pendant** `apply()`, donc dans la
  transaction : une rupture lève `InsufficientStockException`, qui annule la transition et
  tout décrément déjà fait ; un conflit de version (double clic) lève
  `OptimisticLockException` au `flush()` avec le même effet.
- Après une rupture : l'`EntityManager` est fermé → `ManagerRegistry::resetManager()`, relecture
  de la commande, transition `cancel` dans une nouvelle transaction, message flash (aucun débit
  n'a eu lieu en mode factice) : « Un article n'est plus en stock : votre commande a été
  annulée, rien n'a été débité. » (D8).
- Email : le subscriber ne l'envoie pas directement (il serait envoyé même si la transaction
  est annulée). **Orientation** à confirmer à l'étape 10 : le paiement passe par un bus
  Messenger muni du middleware `doctrine_transaction`, et le subscriber dispatche
  `SendOrderConfirmation` avec `DispatchAfterCurrentBusStamp` → envoi (transport `sync`) après
  le commit. Ferme le point laissé ouvert par l'ADR 0001.

**D8 — Choix métier de l'utilisateur (2026-12-08).**

- **Frais de livraison** : forfait fixe de **9,90 € TTC (990 centimes) par commande**.
  `Order::shippingInCents` (`int` unsigned, non nul), figé à la création (passé au constructeur
  par `OrderPlacer`) ; `totalInCents` = somme des lignes + `shippingInCents`. Montant en
  paramètre de configuration `app.shipping_flat_fee_in_cents: 990` (`config/services.yaml`),
  injecté par `#[Autowire(param: ...)]`. La mention « Frais de livraison non inclus » du
  panier devient l'affichage du forfait (sous-total, livraison, total) ; le récapitulatif de
  checkout, l'historique et l'empreinte du panier (D3) l'incluent. Migration requise, dans la
  même migration que `product_brand` (D4) ; aucune commande n'existe, colonne non nulle sans
  valeur par défaut.
- **Pays de livraison acceptés** : BE, FR, LU, NL, ES — `CountryType` avec `choices` limité
  à ces codes et `Assert\Choice` sur le DTO (la contrainte `Assert\Country` de
  `ShippingAddress` reste valable).
- **Stock insuffisant au paiement** : transition `cancel`, message « rien n'a été débité » (D7).
- **Commandes `pending_payment` abandonnées** : pas d'expiration automatique (elles ne bloquent
  aucun stock).
- **Remboursement** : `refund` autorisé depuis `paid` et `shipped` (D1), **sans remise en stock
  automatique** ; une éventuelle remise en stock reste une action manuelle de l'administrateur.

## Conséquences

- Étape 9 livre : workflow complet (5 transitions), checkout, `OrderPlacer`, historique client,
  voter, forfait de livraison, migration `product_brand` + `shipping_in_cents`. Elle ne livre **pas** : `PaymentGatewayInterface`,
  `StockManager`, `OrderPaidSubscriber`, email (étape 10) ; `ship` et `refund` en interface
  (étape 11). La page de commande affiche « En attente de paiement » sans bouton actif.
- Des commandes `pending_payment` peuvent s'accumuler sans bloquer de stock (pas d'expiration, D8).
- Le prix affiché au récapitulatif est celui facturé : l'empreinte garantit le consentement.
- Changer le forfait n'affecte pas les commandes existantes (montant figé).
- `docs/architecture/database-schema.md` §4.3 et §4.4 doivent mentionner `shipping_in_cents`
  et `product_brand`.
- Inférence de place par enum : renommer un cas de `OrderStatus` modifie le workflow et
  impose une migration de données de la colonne `status`.

## Alternatives écartées

- **Commande `cart` persistée comme panier** : double source de vérité avec la session de
  l'étape 8, commandes fantômes pour chaque visiteur, et `OrderItem` figé trop tôt.
- **Réserver le stock à `submit`** : contredit l'ADR 0001 D5 et le cahier des charges
  (décrément après paiement) ; exigerait une expiration des réservations.
- **Gardes `is_granted()` dans le workflow** : couple le domaine au contexte HTTP, casse les
  tests et commandes console.
- **Transition `fail`** (`pending_payment → pending_payment`) : bruit dans le graphe pour un
  événement qui ne change pas l'état ; l'échec est journalisé et signalé par flash.
- **Référence `CMD-…` dans l'URL** : moins d'entropie ; le voter protégerait, mais l'UUID est la
  règle du projet (§4.1).
- **Jeton d'idempotence en session** : redondant avec le vidage du panier et le verrou de
  session à cette échelle.
- **Liste de places recopiée en YAML** : risque de divergence avec l'enum ; le motif
  `OrderStatus::*` la supprime (un test le vérifie quand même).
- **Envoyer l'email directement dans le subscriber** : email envoyé pour un paiement annulé.
- **Transport Messenger `doctrine` + worker** (boîte d'envoi transactionnelle) : robuste mais
  ajoute un service Docker et un worker pour un bac à sable.
