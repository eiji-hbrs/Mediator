# Vue d'ensemble de l'architecture

> Étape 14 (design Mediator, lot 9) — mise à jour par `redacteur-docs` (2026-12-10) d'après le code et la configuration du dépôt. Étape 12 : rédaction initiale.
> Décisions : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md),
> [ADR 0002 — Marque et sous-type](decisions/0002-marque-et-sous-type.md),
> [ADR 0003 — Commande et workflow](decisions/0003-commande-et-workflow-order-process.md),
> [ADR 0004 — Design Mediator et fiche produit enrichie](decisions/0004-design-mediator-et-fiche-produit-enrichie.md) (statut : acceptée le 2026-12-10, écarts d'implémentation consignés en fin d'ADR).
> Schéma de la base : [database-schema.md](database-schema.md). Docker de dev : [docker-setup.md](../devops/docker-setup.md).

Boutique factice (démonstrateur) d'instruments à corde pincée : lyre, ukulélé, luth, guitare (classique, électrique, basse) et harpe. Symfony 7.4 LTS, PHP 8.5 (image Docker), MariaDB 11.4. Le paiement et l'envoi d'emails sont simulés. Mentions légales et textes « démo » : aucune société, adresse ni numéro d'immatriculation réel.

---

## 1. Modules fonctionnels

| Module | Points d'entrée (code) | Remarques |
| --- | --- | --- |
| Accueil | `HomeController` (`/`, `app_home`), `CatalogOverview` | Image d'accroche, les 5 groupes d'instruments, aperçu de 6 maisons au plus. |
| Catalogue public | `CatalogController` (`/instruments`, `/produit/{id}/{slug}`), `ProductRepository`, `CatalogOverview`, `CatalogExtension` | Catalogue sur une page, en 5 sections (filtre côté navigateur). Fiche : le slug est décoratif, un slug différent redirige (301) vers l'URL canonique ; le produit se charge par UUID. |
| Maisons | `BrandController` (`/maisons`, `app_brands`) | Marques dérivées des produits actifs (aucune liste fixe, aucun texte de marque). |
| Contact | `ContactController` (`/contact`), `ContactRequestSender`, message `SendContactMessage`, `SendContactMessageHandler` | Formulaire, envoi asynchrone, rien en base. Voir § 5. |
| Panier | `CartService` (session), `CartController` (`/panier`), composants Live `CartLiveComponent`, `AddToCartButtonComponent`, `CartCounterComponent` | Session : seulement `[uuid produit => quantité]`. Quantité max par ligne : 10 (`CartService::MAX_QUANTITY_PER_LINE`), bornée par le stock. Règle CLAUDE.md §4.2 : pas de `fetch()` manuel. |
| Commande et workflow | `CheckoutController` (`/commande`), `OrderPlacer`, entités `Order`, `OrderItem`, `ShippingAddress`, enum `OrderStatus`, `OrderController` (`/compte/commandes`), `OrderVoter` | Machine à états `order_process` (§ 4 et [database-schema § 5](database-schema.md)). Frais de livraison forfaitaires 9,90 € TTC. |
| Paiement factice | Interface `PaymentGatewayInterface` (alias vers `FakePaymentGateway`), `FakePaymentController` (`/commande/{id}/paiement-factice`), `PaymentProcessor`, `PaymentController` (`/compte/commandes/{id}/payer`) | Trois issues simulées : succès, refus, abandon. Page active seulement si `FAKE_PAYMENT_ENABLED=1` et la passerelle active est la factice. Stripe n'est pas implémenté. |
| Stock | `StockManager`, `OrderPaidSubscriber` | Décrément atomique au paiement ; ajustement administrateur par le même service. |
| Emails | Messages `SendOrderConfirmation` et `SendContactMessage`, transport `async`, service `worker` | Emails de confirmation de commande (après commit du paiement) et messages de contact, tous deux asynchrones. En dev, les emails arrivent dans Mailpit. |
| Authentification | `SecurityController` (`/connexion`, `/deconnexion`), `RegistrationController` (`/inscription`), `UserRegistration`, `config/packages/security.yaml` | Connexion automatique après inscription. Pas de vérification d'email pour l'instant. Connexion, déconnexion et inscription renvoient vers l'accueil. |
| Back-office | `Controller/Admin/` (EasyAdmin 5, `/admin`) : `ProductCrudController`, `OrderCrudController`, `UserCrudController`, `OrderTransitionController` | Réservé à `ROLE_ADMIN`. Produit en onglets (Général, Fiche, Galerie, Stock). Suppression de produit désactivée. Transitions `ship`, `cancel`, `refund` en POST avec jeton CSRF, via `OrderAdminTransitioner`. Lien « Retour au site » vers l'accueil. |

## 1 bis. Pages et routes publiques

| Page | Route (nom) | Contenu |
| --- | --- | --- |
| Accueil | `/` (`app_home`) | Image d'accroche (`assets/images/accueil/hero.jpg`), une citation (B.B. King), 5 groupes d'instruments, aperçu des maisons. |
| Instruments | `/instruments` (`app_catalog`) | Tous les produits actifs, en 5 sections à ancres (`#lyre`, `#ukulele`, `#luth`, `#guitare`, `#harpe`). Filtre par section en Stimulus (`catalog-filter`, qui lit l'ancre de l'URL). Sans JavaScript, toutes les sections s'affichent. Pas de pagination ni de paramètre `?famille=`. Limite de sécurité : 500 produits (`ProductRepository::findActiveForCatalog()`). |
| Fiche produit | `/produit/{id}/{slug}` (`app_product_show`) | Galerie (image principale puis images de galerie, contrôleur `gallery`), résumé, référence, origine, points forts, caractéristiques, encart livraison et paiement, produits similaires. Les blocs vides sont masqués. |
| Maisons | `/maisons` (`app_brands`) | Marques des produits actifs, par groupe ; ancres `#<marque>` ; chaque maison liste ses types et ses instruments. Une marque dont tous les produits sont désactivés disparaît. |
| Contact | `/contact` (`app_contact`, GET et POST) | Formulaire (prénom, nom, email, téléphone facultatif, objet, message, consentement). Post-redirection-get : succès en message flash. |
| Pied de page | dialogues `<dialog>` (`dialog`) | « Mentions légales (démo) », « Conditions de vente (démo) », « Données personnelles (démo) ». Texte du partiel `templates/_partials/legal_dialogs.html.twig`. |

Le gabarit commun est `base.html.twig`, avec `_partials/header.html.twig` (menus Instruments et Maisons, menu mobile sous `lg`, Connexion / Inscription ou Mon compte / Mes commandes / Déconnexion, Administration pour `ROLE_ADMIN`) et `_partials/footer.html.twig`.

## 2. Découpage de `src/`

| Dossier | Rôle |
| --- | --- |
| `Controller/` | Contrôleurs maigres : valident la requête, appellent un service ou un handler, rendent la vue. Pas de requête Doctrine complexe. Inclut `HomeController`, `BrandController`, `ContactController`. |
| `Controller/Admin/` | Contrôleurs EasyAdmin et route de transition admin. |
| `Service/` | Logique métier : `CartService`, `OrderPlacer`, `StockManager`, `OrderAdminTransitioner`, `UserRegistration`, `CatalogOverview` (présentation du catalogue, des groupes et des maisons, mémorisée pour la requête), `ContactRequestSender` (dispatche le message de contact). |
| `Payment/` | `PaymentGatewayInterface` et implémentation factice, `PaymentProcessor`, objets de résultat (`PaymentResult`, `PaymentOutcome`, `PaymentFeedback`, `PaymentRedirect`). |
| `Dto/` | DTO de saisie validés par `Symfony\Component\Validator` : `CheckoutData`, `RegistrationData` et `ContactData` (classes mutables, hydratées par le formulaire), `CartChange`, `CartLine`. |
| `Form/` | `CheckoutFormType`, `RegistrationFormType`, `ContactFormType` ; `Form/Admin/` : `LabelValueType` (paires libellé / valeur des points forts et caractéristiques), `ProductImageType` (ligne de galerie). |
| `Entity/` | `User`, `Product`, `ProductImage` (galerie), `Order`, `OrderItem`, `ShippingAddress` (embarquable). |
| `Enum/` | `OrderStatus` (places du workflow), `InstrumentFamily` (7 familles), `InstrumentType` (16 sous-types, ADR 0002), `InstrumentGroup` (5 groupes d'affichage : lyre, ukulélé, luth, guitare, harpe), `ContactSubject` (objets du formulaire de contact). |
| `Validator/` | `ProductImageFile` : contrainte composée des images produit (principale et galerie). |
| `Message/` et `MessageHandler/` | Commandes du bus `command.bus` : `PayOrder`, `CancelOrder`, `ShipOrder`, `RefundOrder` (handlers synchrones). Asynchrones (transport `async`) : `SendOrderConfirmation`, `SendContactMessage`. |
| `EventSubscriber/` | `OrderPaidSubscriber` : sur `workflow.order_process.completed.pay`, décrément de stock et message d'email. |
| `EventListener/` | `ProtegerFichiersDemoListener` : les fichiers `demo-*` partagés ne sont jamais supprimés du disque par Vich. |
| `Security/Voter/` | `OrderVoter` : `ORDER_VIEW` et `ORDER_PAY`, réservés au propriétaire de la commande. |
| `Exception/` | Exceptions métier (`CartException`, `OrderPlacementException`, `InsufficientStockException`, `OrderTransitionException`, `EmailAlreadyUsedException`). |
| `Repository/` | Dépôts Doctrine (`ProductRepository` : `findActiveForCatalog()`, `findActiveBrandsByFamily()`, `findRelatedActive()`, etc. ; `ProductImageRepository`). |
| `Twig/` et `Twig/Components/` | Extensions Twig et composants Live (voir § 7). |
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

## 5. Sécurité et données personnelles

- **Rôles** : `ROLE_USER` (client), `ROLE_ADMIN` (hérite de `ROLE_USER`). Contrôle d'accès dans `security.yaml` : `/admin` → `ROLE_ADMIN`, `/compte` et `/commande` → `ROLE_USER`. Chaque contrôleur d'admin porte `#[IsGranted('ROLE_ADMIN')]`.
- **Mots de passe** : hachage `auto` (Symfony), jamais en clair dans l'entité. Le mot de passe du formulaire vit dans un DTO.
- **Limites de débit** :
  - connexion (`login_throttling`) : 5 échecs par couple IP et identifiant sur 15 minutes, et la limite globale par IP vaut 5 fois ce seuil (25) ;
  - inscription (`rate_limiter.registration`) : 5 par heure et par IP ;
  - contact (`rate_limiter.contact`) : 5 messages **valides** par heure et par IP (consommé après validation ; un formulaire invalide ne compte pas ; dépassement : 429 et message).
- **CSRF** : formulaires Symfony (y compris contact), connexion (`authenticate`), déconnexion, page factice (`fake_payment_<uuid>`), transitions admin (jeton construit par `OrderTransitionController::tokenId()`, exposé à Twig par `AdminExtension`).
- **Formulaire de contact** : piège anti-robot (champ `website`, masqué et non mappé ; s'il est rempli, réponse de succès sans envoi ni consommation du quota). Aucun accusé de réception n'est envoyé au visiteur. Le message part dans un `Reply-To` nettoyé ; l'objet ne reprend que le libellé de l'enum. Destinataire : `CONTACT_RECIPIENT` (`app.contact_recipient`).
- **Données de contact** : rien n'est enregistré en base par l'application. Le message transite par la table `messenger_messages` jusqu'à son envoi, puis reste dans le transport `failed` en cas d'échec définitif (point ouvert, audit 10 B6). Les logs n'y ajoutent ni adresse ni nom du visiteur.
- **Accès aux commandes** : `OrderVoter` n'accorde `ORDER_VIEW` et `ORDER_PAY` qu'au propriétaire ; `ORDER_PAY` exige en plus `pending_payment`. Les routes de commande (`/compte/commandes/{id}`, `/commande/{id}/paiement-factice`) n'acceptent que des UUID (`requirements: Requirement::UUID`).
- **Cookies de session** : `httponly`, `samesite: lax`, `secure` en `auto` (`framework.yaml`).
- **Plafonds** : total de commande 100 000 € (`app.order_max_total_in_cents`), prix produit ≤ 99 990 € (`Product::MAX_PRICE_IN_CENTS`, pour qu'un exemplaire + port tienne sous le plafond), stock ≤ 100 000, quantité par ligne de panier ≤ 10, galerie ≤ 5 images, 6 points forts au plus, 20 caractéristiques au plus.
- **Stock** : décrément atomique conditionnel au paiement. L'ajustement administrateur passe par `StockManager::adjust()`, un `UPDATE` borné dans `[0 ; 100 000]`, sans lecture préalable.
- **Uploads produits** (image principale et galerie) : contrainte `ProductImageFile` (`Assert\Image` : 2 Mo maximum, JPEG, PNG ou WebP, 4000 × 4000 px, 16 Mpx, fichier corrompu refusé). Nom aléatoire (`Base64Namer`, 24 caractères, extension déduite du contenu) ; le nom d'origine n'est jamais repris. Règles de suppression des fichiers : [database-schema § 4.2 ter](database-schema.md). nginx ne sert sous `/uploads/products/` que les fichiers `jpg`, `jpeg`, `png`, `webp`, avec `X-Content-Type-Options: nosniff` ; tout le reste répond 404 et ne passe pas par PHP-FPM.
- **Limites de taille des requêtes** : nginx, 1 Mo pour toutes les locations, sauf `^~ /admin` (16 Mo, uploads du back-office). PHP : `post_max_size` 16M ; `upload_max_filesize` 8M en dev, 3M en préproduction et en production (`docker/php/php.ini`, `php.prod.ini`).
- **Paiement factice** : activé par `FAKE_PAYMENT_ENABLED=1` en développement et en préproduction (décision du 2026-12-10) ; l'image de production force `0`.

En préproduction, `TRUSTED_PROXIES`, `TRUSTED_HOSTS`, les secrets et `CONTACT_RECIPIENT` (variables obligatoires de `compose.preprod.yaml`), les en-têtes nginx et l'authentification HTTP basique du reverse proxy sont en place ; la checklist d'ouverture et les limites connues sont dans [vps-preprod.md](../devops/vps-preprod.md). Restent ouverts : la CSP en mode rapport seulement (les templates ne contiennent plus de `confirm()` inline : la confirmation des transitions admin passe par le contrôleur Stimulus `confirm`, § 7).

## 6. Stack et versions (vérifiées)

| Brique | Version ou source |
| --- | --- |
| PHP | image `php:8.5.13-fpm` (`docker/php/Dockerfile`, `docker/Dockerfile.prod`). `composer.json` exige `php >=8.5`. |
| Framework | Symfony 7.4 (`symfony/workflow 7.4.*`, `symfony/rate-limiter 7.4.*`) |
| Base de données | MariaDB 11.4, `serverVersion=11.4.0-MariaDB` ; UUID stocké en `BINARY(16)` |
| ORM | Doctrine (migrations versionnées dans `migrations/`, dernière : `Version20261210132104`) |
| Front | Twig, AssetMapper, Symfony UX (`ux-twig-component`, `ux-live-component`, `ux-turbo` ^3.8 installé, Turbo Drive désactivé), Stimulus, Tailwind CSS v3.4.19 (§ 7) |
| Images | VichUploaderBundle ^3.0 (mappings `products` et `product_gallery`), LiipImagineBundle ^2.19 (miniatures `product_thumb` 300 × 300 `outbound`, `product_detail` 800 × 800 `inset`, sous `/media/cache/`) |
| Back-office | EasyAdmin Bundle ^5 |
| Démo et tests | doctrine/doctrine-fixtures-bundle ^4.3, zenstruck/foundry ^2.17 |
| Messagerie | Messenger : bus `command.bus` (`doctrine_transaction`), transport `async` en base (`messenger_messages`), transport `failed` ; en test, `in-memory://` |
| Emails | Mailer (`MAILER_DSN`), Mailpit en dev ; expéditeur `app.mailer_from` ; gabarits dans `templates/email/` |

## 7. Front-end (étape 14)

- **Tailwind CSS v3.4.19** via `symfonycasts/tailwind-bundle` (`config/packages/symfonycasts_tailwind.yaml`, `binary_version: 'v3.4.19'`). Binaire autonome, sans Node. Jetons du design dans `tailwind.config.js` (couleurs `light-*` et `dark-*`, typographie, rayons). Le CSS compilé va dans `var/tailwind/app.built.css` et AssetMapper le sert. Le binaire est téléchargé par `docker/tailwind/install.sh`, dont l'empreinte SHA-256 est épinglée dans le dépôt : l'empreinte est vérifiée avant toute exécution (dev, CI et `Dockerfile.prod`). Le mode sombre n'est pas utilisé.
- **Polices locales** : `assets/fonts/` (Cormorant Upright, Raleway, Source Code Pro en `latin` et `latin-ext`, Material Symbols Outlined en sous-ensemble). Déclarées dans `assets/styles/fonts.css`. Aucun appel à un hôte tiers. Licences : `assets/fonts/LICENSES/` (OFL 1.1 et Apache 2.0).
- **Images** : `assets/images/` (`logo-mediator.png`, `accueil/hero.jpg`, `familles/<groupe>.jpg`). Les photos d'instruments des fiches de démo sont dans `fixtures/images/galerie/` (42 fichiers) ; elles proviennent de l'export Stitch du design, réencodées.
- **JavaScript** : `assets/app.js` importe `stimulus_bootstrap.js` (démarrage de Stimulus) et `fonts.css`, `app.css`. L'entrée `admin` (`assets/admin.js`, Stimulus seul, sans Tailwind) est déclarée par `DashboardController::configureAssets()` pour EasyAdmin.
- **Contrôleurs Stimulus** (`assets/controllers/`) : `dropdown` (menus Instruments et Maisons, menu mobile), `dialog` (dialogues légaux sur `<dialog>`), `catalog-filter` (filtre par section), `gallery` (vue principale de la fiche), `password-toggle` (afficher le mot de passe), `confirm` (confirmation des transitions admin), plus `csrf_protection` (UX, jeton stateless en double soumission) et `live` (composants Live).
- **Turbo Drive désactivé** (`assets/controllers.json`, `turbo-core.enabled: false`) : il modifierait la soumission de tous les formulaires. Son activation fera l'objet d'un lot à part, testé dans un navigateur.
- **Thème de formulaire** : `templates/form/mediator_theme.html.twig`, appliqué par `{% form_theme %}` dans les templates du site (inscription, connexion, contact, checkout). Il n'est pas global : EasyAdmin garde son thème.
- **Gabarit d'email** : `templates/email/_layout.html.twig` (styles en ligne, logo inclus par `email.image('@images/logo-mediator.png')`, espace de noms `images` déclaré dans `config/packages/twig.yaml`). Gabarits : `order_confirmation`, `contact` (HTML et texte).
- **Globales Twig** (`config/packages/twig.yaml`) : `site_name`, `demo_notice`, `shipping_flat_fee_in_cents`.
- **Filtres et fonctions Twig** (`CatalogExtension`) : filtres `price` (centimes → euros), `country_name`, `slug` ; fonctions `instrument_families`, `instrument_groups`, `catalog_brands`. `AdminExtension` : `admin_transition_token_id`.
- **Aucun script inline ni attribut `on*=`** dans les templates du site (hors `importmap` et module d'entrée générés par AssetMapper).

## 8. Ce qui n'est pas encore implémenté

- **Passerelle Stripe** : `PaymentGatewayInterface` est prête, mais seul `FakePaymentGateway` existe. Le basculement se fera par l'alias dans `config/services.yaml`.
- **Emails client** pour l'expédition, l'annulation et le remboursement (points reportés de l'audit de l'étape 11).
- **Remboursement** : `refund` ne rappelle pas la passerelle et ne remet pas le stock en place (ADR 0003 ; point I2 de l'audit de l'étape 11).
- **Traduction** : anglais, néerlandais et espagnol prévus ; les libellés d'interface sont en français. Les textes de produit (nom, description, résumé, points forts, caractéristiques) restent monolingues (ADR 0004).
- **Turbo Drive** : désactivé (§ 7).
- **Recette navigateur** : Stimulus et les composants Live ont été introduits à l'étape 14 ; les vérifications dans un vrai navigateur (menus, filtre, galerie, dialogues, panier, checkout, contact, console CSP) restent à faire.
- **Préproduction réelle** (la CI, elle, est en place) : workflow `.github/workflows/ci.yaml` (tests et construction des images) et stack `compose.preprod.yaml` (images de `docker/Dockerfile.prod`, reverse proxy TLS de l'hôte). Voir [github-actions.md](../devops/github-actions.md) et [vps-preprod.md](../devops/vps-preprod.md).
- **Annulation** : la transition `cancel` n'existe que depuis `pending_payment` (pas depuis `cart`, contrairement à une première esquisse du schéma).

## 9. Documentation liée

- [Schéma de la base de données](database-schema.md) : entités, colonnes, index, migrations, graphe du workflow.
- [ADR](decisions/) : [0001 modèle de données](decisions/0001-modele-de-donnees.md), [0002 marque et sous-type](decisions/0002-marque-et-sous-type.md), [0003 commande et workflow](decisions/0003-commande-et-workflow-order-process.md), [0004 design et fiche produit enrichie](decisions/0004-design-mediator-et-fiche-produit-enrichie.md) (acceptée).
- [Docker de dev](../devops/docker-setup.md) : services, ports, premier lancement, commandes utiles.
- [CI GitHub Actions](../devops/github-actions.md) : déclencheurs, jobs, compilation Tailwind, épinglage des actions, reproduction en local.
- [Préproduction sur VPS](../devops/vps-preprod.md) : architecture, variables, déploiement, sauvegarde, checklist d'ouverture.
