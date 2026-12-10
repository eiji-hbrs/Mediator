# Vue d'ensemble de l'architecture

> Étape 12 de `PLAN.md` — rédigé par `redacteur-docs` (2026-12-10) à partir du code et de la configuration du dépôt.
> Décisions : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md),
> [ADR 0002 — Marque et sous-type](decisions/0002-marque-et-sous-type.md),
> [ADR 0003 — Commande et workflow](decisions/0003-commande-et-workflow-order-process.md).
> Schéma de la base : [database-schema.md](database-schema.md). Docker de dev : [docker-setup.md](../devops/docker-setup.md).

Boutique factice (démonstrateur) d'instruments à corde pincée : lyre, ukulélé, luth, guitare (classique, électrique, basse) et harpe. Symfony 7.4 LTS, PHP 8.5 (image Docker), MariaDB 11.4. Le paiement et l'envoi d'emails sont simulés.

---

## 1. Modules fonctionnels

| Module | Points d'entrée (code) | Remarques |
| --- | --- | --- |
| Catalogue public | `CatalogController` (`/`, `/produit/{id}/{slug}`), `ProductRepository`, `CatalogExtension` (filtres Twig `price`, `country_name`, fonction `instrument_families`) | Le slug est décoratif : un slug différent redirige (301) vers l'URL canonique. Le produit se charge toujours par UUID. |
| Panier | `CartService` (session), `CartController` (`/panier`), composants Live `CartLiveComponent`, `AddToCartButtonComponent`, `CartCounterComponent` | Session : seulement `[uuid produit => quantité]`. Quantité max par ligne : 10 (`CartService::MAX_QUANTITY_PER_LINE`), bornée par le stock. Règle CLAUDE.md §4.2 : pas de `fetch()` manuel. |
| Commande et workflow | `CheckoutController` (`/commande`), `OrderPlacer`, entités `Order`, `OrderItem`, `ShippingAddress`, enum `OrderStatus`, `OrderController` (`/compte/commandes`), `OrderVoter` | Machine à états `order_process` (§ 4 et [database-schema § 5](database-schema.md)). Frais de livraison forfaitaires 9,90 €. |
| Paiement factice | Interface `PaymentGatewayInterface` (alias vers `FakePaymentGateway`), `FakePaymentController` (`/commande/{id}/paiement-factice`), `PaymentProcessor`, `PaymentController` (`/compte/commandes/{id}/payer`) | Trois issues simulées : succès, refus, abandon. Page active seulement si `FAKE_PAYMENT_ENABLED=1` et la passerelle active est la factice. Stripe n'est pas implémenté. |
| Stock | `StockManager`, `OrderPaidSubscriber` | Décrément atomique au paiement ; ajustement administrateur par le même service. |
| Emails | Message `SendOrderConfirmation`, `SendOrderConfirmationHandler`, transport `async`, service `worker` | Seul email asynchrone. Envoyé après le commit du paiement. En dev, les emails arrivent dans Mailpit. |
| Authentification | `SecurityController` (`/connexion`, `/deconnexion`), `RegistrationController` (`/inscription`), `UserRegistration`, `config/packages/security.yaml` | Connexion automatique après inscription. Pas de vérification d'email pour l'instant. |
| Back-office | `Controller/Admin/` (EasyAdmin 5, `/admin`) : `ProductCrudController`, `OrderCrudController`, `UserCrudController`, `OrderTransitionController` | Réservé à `ROLE_ADMIN`. Transitions `ship`, `cancel`, `refund` en POST avec jeton CSRF, via `OrderAdminTransitioner`. |

## 2. Découpage de `src/`

| Dossier | Rôle |
| --- | --- |
| `Controller/` | Contrôleurs maigres : valident la requête, appellent un service ou un handler, rendent la vue. Pas de requête Doctrine complexe. |
| `Controller/Admin/` | Contrôleurs EasyAdmin et route de transition admin. |
| `Service/` | Logique métier : `CartService`, `OrderPlacer`, `StockManager`, `OrderAdminTransitioner`, `UserRegistration`. |
| `Payment/` | `PaymentGatewayInterface` et implémentation factice, `PaymentProcessor`, objets de résultat (`PaymentResult`, `PaymentOutcome`, `PaymentFeedback`, `PaymentRedirect`). |
| `Dto/` | DTO `readonly` de saisie (`CheckoutData`, `RegistrationData`, `CatalogQuery`, `CartChange`…) validés par `Symfony\Component\Validator`. |
| `Form/` | `CheckoutFormType`, `RegistrationFormType`. |
| `Entity/` | `User`, `Product`, `Order`, `OrderItem`, `ShippingAddress` (embarquable). |
| `Enum/` | `OrderStatus` (places du workflow), `InstrumentFamily`, `InstrumentType` (ADR 0002). |
| `Message/` et `MessageHandler/` | Commandes du bus `command.bus` : `PayOrder`, `CancelOrder`, `ShipOrder`, `RefundOrder` (handlers synchrones), `SendOrderConfirmation` (asynchrone). |
| `EventSubscriber/` | `OrderPaidSubscriber` : sur `workflow.order_process.completed.pay`, décrément de stock et message d'email. |
| `Security/Voter/` | `OrderVoter` : `ORDER_VIEW` et `ORDER_PAY`, réservés au propriétaire de la commande. |
| `Exception/` | Exceptions métier (`CartException`, `OrderPlacementException`, `InsufficientStockException`, `OrderTransitionException`, `EmailAlreadyUsedException`). |
| `Repository/` | Dépôts Doctrine. |
| `Twig/` et `Twig/Components/` | Extensions Twig (`CatalogExtension`, `AdminExtension`) et composants Live. |
| `Factory/`, `Story/`, `DataFixtures/` | Données de démo (Foundry, `AppStory`), chargées par `doctrine:fixtures:load`. |

Règles appliquées (CLAUDE.md §4 et §5) : UUIDv7 pour les identifiants, montants en `int` (centimes), statut écrit uniquement par le workflow, promotion de propriétés `private readonly` pour l'injection, `declare(strict_types=1)` partout.

## 3. Parcours d'une commande

```mermaid
sequenceDiagram
    actor Client
    participant Checkout as CheckoutController
    participant Placer as OrderPlacer
    participant WF as Workflow order_process
    participant Fake as FakePaymentController
    participant Proc as PaymentProcessor
    participant Bus as command.bus
    participant Sub as OrderPaidSubscriber
    participant Stock as StockManager
    participant Async as Transport async
    participant Worker as worker
    Client->>Checkout: POST /commande (adresse + empreinte du panier)
    Checkout->>Placer: place(client, adresse, empreinte)
    Placer->>Placer: transaction : Order + OrderItem (snapshot) + plafond 100 000 euros
    Placer->>WF: apply submit (cart vers pending_payment)
    Placer-->>Checkout: commit, panier vidé
    Checkout-->>Client: redirection vers /commande/{id}/paiement-factice
    Client->>Fake: POST outcome = succeeded
    Fake->>Proc: process(commande, résultat)
    Proc->>Bus: PayOrder (transaction doctrine_transaction)
    Bus->>WF: apply pay (pending_payment vers paid)
    WF->>Sub: completed.pay
    Sub->>Stock: decrementFor (UPDATE atomique par produit)
    Sub->>Async: SendOrderConfirmation (dispatché après le commit)
    Async->>Worker: consommation (3 relances)
    Worker-->>Client: email de confirmation (Mailpit en dev)
```

Étapes :

1. **Panier** : `CartService` garde les quantités en session. Les composants Live mettent à jour le compteur et le sous-total sans rechargement.
2. **Checkout** : `CheckoutController` affiche le récapitulatif avec une empreinte du panier (`CartService::fingerprint()`). Le POST transmet cette empreinte.
3. **Création de commande** : `OrderPlacer::place()` refuse un panier vide, un panier modifié depuis le récapitulatif (comparaison `hash_equals`), un produit indisponible ou un total au-delà de 100 000 €. Dans une transaction, il crée `Order` puis un `OrderItem` par ligne (nom, marque, image et prix copiés), puis applique `submit`. Le stock n'est ni réservé ni décrémenté. Le panier est vidé après le commit.
4. **Paiement** : le contrôleur redirige vers la passerelle active (`PaymentGatewayInterface::start()`), ici `FakePaymentController`.
5. **Résultat** : `PaymentProcessor` traduit l'issue.
   - *Succès* : `PayOrder` sur `command.bus` (transaction Doctrine) ; `PayOrderHandler` enregistre le paiement et applique `pay`.
   - *Refus* : aucune transition ; la commande reste `pending_payment` et le client peut réessayer.
   - *Abandon* : `CancelOrder`, la commande passe à `cancelled`.
6. **Effets de `completed.pay`** (`OrderPaidSubscriber`, dans la transaction) : `StockManager::decrementFor()` fait un `UPDATE ... WHERE stock >= quantité AND is_active = true` par produit, par ordre d'UUID. Une rupture lève `InsufficientStockException`, la transaction est annulée, puis la commande est annulée dans une nouvelle transaction (« rien n'a été débité »). Sinon, `markAsPaid()` et l'envoi de l'email sont programmés.
7. **Email** : `SendOrderConfirmation` part après le commit (`DispatchAfterCurrentBusStamp`), donc jamais pour une commande non payée. Le worker le consomme ; trois relances espacées (1 s, 3 s, 9 s), puis le transport `failed`.
8. **Conflits** : verrou optimiste (`Order::$version`) ou transition devenue impossible → « déjà traitée », sans erreur 500 ; interblocage ou délai de verrou → « réessayez, rien n'a été débité ».

## 4. Cycle de vie de la commande

Le statut est une `BackedEnum` (`App\Enum\OrderStatus`) gérée par le composant Workflow (`order_process`, `state_machine`, marking store `method` sur `workflowMarking`). Le code métier ne peut pas écrire le statut autrement.

| Transition | De | Vers | Déclenchée par |
| --- | --- | --- | --- |
| `submit` | `cart` | `pending_payment` | `OrderPlacer` (garde : au moins une ligne) |
| `pay` | `pending_payment` | `paid` | `PayOrderHandler` |
| `cancel` | `pending_payment` | `cancelled` | `CancelOrderHandler` (abandon, rupture de stock, action admin) |
| `ship` | `paid` | `shipped` | Admin (`ShipOrder`) |
| `refund` | `paid`, `shipped` | `refunded` | Admin (`RefundOrder`) |

Le graphe complet et la configuration figurent dans [database-schema.md § 5](database-schema.md). Aucune garde de sécurité n'est posée sur les transitions : elle relève des handlers et des voters.

## 5. Sécurité

- **Rôles** : `ROLE_USER` (client), `ROLE_ADMIN` (hérite de `ROLE_USER`). Contrôle d'accès dans `security.yaml` : `/admin` → `ROLE_ADMIN`, `/compte` et `/commande` → `ROLE_USER`. Chaque contrôleur d'admin porte `#[IsGranted('ROLE_ADMIN')]`.
- **Mots de passe** : hachage `auto` (Symfony), jamais en clair dans l'entité. Le mot de passe du formulaire vit dans un DTO.
- **Limites de débit** :
  - connexion (`login_throttling`) : 5 échecs par couple IP et identifiant sur 15 minutes, et la limite globale par IP vaut 5 fois ce seuil (25) ;
  - inscription (`rate_limiter.registration`) : 5 par heure et par IP.
- **CSRF** : formulaires Symfony, connexion (`authenticate`), déconnexion, page factice (`fake_payment_<uuid>`), transitions admin (jeton construit par `OrderTransitionController::tokenId()`, exposé à Twig par `AdminExtension`).
- **Accès aux commandes** : `OrderVoter` n'accorde `ORDER_VIEW` et `ORDER_PAY` qu'au propriétaire ; `ORDER_PAY` exige en plus `pending_payment`. Les routes de commande (`/compte/commandes/{id}`, `/commande/{id}/paiement-factice`) n'acceptent que des UUID (`requirements: Requirement::UUID`).
- **Cookies de session** : `httponly`, `samesite: lax`, `secure` en `auto` (`framework.yaml`).
- **Plafonds** : total de commande 100 000 € (`app.order_max_total_in_cents`), prix produit ≤ 99 990 € (`Product::MAX_PRICE_IN_CENTS`, pour qu'un exemplaire + port tienne sous le plafond), stock ≤ 100 000, quantité par ligne de panier ≤ 10.
- **Stock** : décrément atomique conditionnel au paiement. L'ajustement administrateur passe par `StockManager::adjust()`, un `UPDATE` borné dans `[0 ; 100 000]`, sans lecture préalable.
- **Uploads produits** : `Assert\Image` (2 Mo maximum, JPEG, PNG ou WebP, 4000 × 4000 px maximum, 16 Mpx maximum, fichier corrompu refusé). Nom opaque (`UniqidNamer`, le nom d'origine n'est jamais repris). Les fichiers ne sont jamais supprimés par Vich (`delete_on_update`/`delete_on_remove` à `false`, les snapshots s'y réfèrent). nginx ne sert sous `/uploads/products/` que les fichiers `jpg`, `jpeg`, `png`, `webp`, avec `X-Content-Type-Options: nosniff` ; tout le reste répond 404 et aucun fichier de ce chemin n'atteint PHP-FPM. `client_max_body_size` : 10 Mo côté nginx, 8 Mo côté PHP.
- **Paiement factice** : activé par `FAKE_PAYMENT_ENABLED=1` en développement et en préproduction (décision du 2026-12-10) ; l'image de production force `0`.

En préproduction, `TRUSTED_PROXIES`, `TRUSTED_HOSTS`, les secrets (variables obligatoires de `compose.preprod.yaml`), les en-têtes nginx et l'authentification HTTP basique du reverse proxy sont en place ; la checklist d'ouverture et les limites connues sont dans [vps-preprod.md](../devops/vps-preprod.md). Restent ouverts : CSP en mode rapport seulement, et le `confirm()` inline des transitions admin à passer en Stimulus avant une CSP stricte.

## 6. Stack et versions (vérifiées)

| Brique | Version ou source |
| --- | --- |
| PHP | image `php:8.5.13-fpm` (`docker/php/Dockerfile`, `docker/Dockerfile.prod`). `composer.json` exige `php >=8.5`. |
| Framework | Symfony 7.4 (`symfony/workflow 7.4.*`, `symfony/rate-limiter 7.4.*`) |
| Base de données | MariaDB 11.4, `serverVersion=11.4.0-MariaDB` ; UUID stocké en `BINARY(16)` |
| ORM | Doctrine (migrations versionnées dans `migrations/`) |
| Front | Twig, AssetMapper, Symfony UX (`ux-twig-component`, `ux-live-component`, `ux-turbo` ^3.8) |
| Images | VichUploaderBundle ^3.0 (mapping `products`), LiipImagineBundle ^2.19 (miniatures `product_thumb` 300 × 300, `product_detail` 800 × 800, sous `/media/cache/`) |
| Back-office | EasyAdmin Bundle ^5 |
| Démo et tests | doctrine/doctrine-fixtures-bundle ^4.3, zenstruck/foundry ^2.17 |
| Messagerie | Messenger : bus `command.bus` (`doctrine_transaction`), transport `async` en base (`messenger_messages`), transport `failed` ; en test, `in-memory://` |
| Emails | Mailer (`MAILER_DSN`), Mailpit en dev |

## 7. Ce qui n'est pas encore implémenté

- **Passerelle Stripe** : `PaymentGatewayInterface` est prête, mais seul `FakePaymentGateway` existe. Le basculement se fera par l'alias dans `config/services.yaml`.
- **Emails client** pour l'expédition, l'annulation et le remboursement (points reportés de l'audit de l'étape 11).
- **Remboursement** : `refund` ne rappelle pas la passerelle et ne remet pas le stock en place (ADR 0003 ; point I2 de l'audit de l'étape 11).
- **Traduction** : anglais, néerlandais et espagnol prévus ; les libellés sont en français.
- **Préproduction réelle** (la CI, elle, est en place) : workflow `.github/workflows/ci.yaml` (tests et construction des images, premier passage vert sur GitHub le 2026-12-10) et stack `compose.preprod.yaml` (images de `docker/Dockerfile.prod`, reverse proxy TLS de l'hôte). Voir [github-actions.md](../devops/github-actions.md) et [vps-preprod.md](../devops/vps-preprod.md).
- **Annulation** : la transition `cancel` n'existe que depuis `pending_payment` (pas depuis `cart`, contrairement à une première esquisse du schéma).

## 8. Documentation liée

- [Schéma de la base de données](database-schema.md) : entités, colonnes, index, migrations, graphe du workflow.
- [ADR](decisions/) : [0001 modèle de données](decisions/0001-modele-de-donnees.md), [0002 marque et sous-type](decisions/0002-marque-et-sous-type.md), [0003 commande et workflow](decisions/0003-commande-et-workflow-order-process.md).
- [Docker de dev](../devops/docker-setup.md) : services, ports, premier lancement, commandes utiles.
- [CI GitHub Actions](../devops/github-actions.md) : déclencheurs, jobs, épinglage des actions, reproduction en local.
- [Préproduction sur VPS](../devops/vps-preprod.md) : architecture, variables, déploiement, sauvegarde, checklist d'ouverture.
