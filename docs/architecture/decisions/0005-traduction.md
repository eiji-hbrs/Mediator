# 0005 — Traduction du site (français, anglais, espagnol)

- **Date :** 2026-12-14
- **Statut :** **acceptée** (2026-12-14, choix de l'utilisateur) ; proposée le même jour. L'utilisateur a
  retenu les huit recommandations (section finale « Décisions de l'utilisateur »). Les décisions D1 à D14 sont
  celles de l'agent `architecte`, sauf celles marquées « décision de l'utilisateur ».
- **Auteur :** agent `architecte`
- **Branche :** à créer par l'utilisateur (ex. `feature/15-traduction`)
- **Complète :** [ADR 0001](0001-modele-de-donnees.md) (montants en centimes, snapshot `OrderItem`, Q3 URL
  produit), [ADR 0003](0003-commande-et-workflow-order-process.md) (email de confirmation asynchrone),
  [ADR 0004](0004-design-mediator-et-fiche-produit-enrichie.md) (en-tête, textes légaux « démo », citation
  B.B. King, conséquence « Traduction future »)

## Contexte

Le site est entièrement en français. Décisions de l'utilisateur (2026-12-14), qui **remplacent** la mention
« anglais, néerlandais, espagnol » de `README.md`, `docs/architecture/overview.md` et `.claude/MEMORY.md` :

- **langues du site : français (par défaut), anglais, espagnol** — pas de néerlandais (confusion « nl » / « en »
  corrigée par l'utilisateur) ;
- **sélecteur de langue : des boutons dans l'en-tête, libellés par code de langue « FR », « EN », « ES »**.

Constats faits dans le dépôt (branche `main`, `e9916c5`) :

- `config/packages/translation.yaml` : `default_locale: fr`, aucun `enabled_locales`, aucune `fallbacks` ;
  `translations/` est **vide**. Dépendances déjà présentes : `symfony/translation`, `symfony/intl`, extension
  PHP `intl` (images `docker/php/Dockerfile` et `docker/Dockerfile.prod`), `twig/extra-bundle` (mais **pas**
  `twig/intl-extra`).
- **Routes** : 17 routes par attributs (`src/Controller/`), aucune avec `{_locale}`. Route des composants Live
  `config/routes/ux_live_component.yaml` (préfixe `/_components`, le fichier généré suggère déjà
  `/{_locale}/_components`). EasyAdmin chargé à part (`config/routes/easyadmin.yaml`).
- **Sécurité** : `access_control` sur `^/admin`, `^/compte`, `^/commande` (`config/packages/security.yaml`) ;
  `form_login` avec `check_path: app_login`, `default_target_path: app_home`, `logout.target: app_home`. CSRF
  stateless (`submit`, `authenticate`, `logout`) en double soumission ; le cookie CSRF est posé en `path=/`.
- **Templates** : 31 fichiers Twig ; textes en dur partout. `|trans` n'apparaît que dans
  `security/login.html.twig` (erreur d'authentification, domaine `security`, **forcé en `'fr'`**) et
  `admin/action/order_transition.html.twig`. `base.html.twig` porte `<html lang="fr">`. L'en-tête compare
  `app.current_route` à des noms de route (`route == 'app_home'`…) pour marquer l'entrée active.
- **PHP** : messages flash en dur (`RegistrationController`, `CheckoutController`, `PaymentController`,
  `ContactController`, `FakePaymentController` : 7 messages de `PaymentFeedback`) ; messages d'exceptions métier
  affichés tels quels (`OrderPlacer`, `CartService`, `StockManager`) ; 35 messages de contraintes en dur
  (`CheckoutData`, `ContactData`, `RegistrationData`, `Product`, `User`, `ProductImageFile`) ; libellés de
  formulaires du site (`CheckoutFormType`, `ContactFormType`, `RegistrationFormType`).
- **Enums** : `label()` en dur dans `InstrumentFamily`, `InstrumentGroup` (+ `tagline()`, `imageAlt()`),
  `InstrumentType`, `OrderStatus`, `ContactSubject` ; utilisés à la fois par le site, EasyAdmin, les
  validations de `Product` et l'objet de l'email de contact.
- **Formats** : filtre `price` (`CatalogExtension::formatPrice()`, arithmétique entière, format français écrit
  en dur), `country_name` (`Countries::getName($code, 'fr')`), dates `|date('d/m/Y à H:i')`.
- **Emails** : envoyés par le worker Messenger (`SendOrderConfirmationHandler`, `SendContactMessageHandler`),
  donc **sans requête HTTP** : aucune locale disponible ; objet en dur ; la confirmation de commande ne
  contient aucun lien (seulement `price` et `country_name`). `Order` ne mémorise pas la langue du client.
- **JavaScript** : deux textes visibles dans les contrôleurs Stimulus (`catalog_filter_controller.js` :
  « N instrument(s) » ; `password_toggle_controller.js` : « Afficher / Masquer le mot de passe »).
- **Contenu produit** (`Product::name`, `summary`, `description`, `origin`, `highlights`, `specifications`,
  `ProductImage::alt`) : monolingue par construction (ADR 0004, Conséquences).
- **Tests** : 508 méthodes de test ; 15 fichiers appellent des URL en dur (`'/'`, `'/panier'`, `'/commande'`…),
  36 fichiers vérifient des textes français ; 30 `assertResponseRedirects()` vers des URL françaises.

## Décisions

### Sélection de la langue et routes

**D1 — Langue portée par l'URL : préfixe `/en/` et `/es/`, français sans préfixe.**

| Langue | Exemple | Nom interne de la route |
| --- | --- | --- |
| fr (défaut) | `/`, `/instruments`, `/panier` | `app_home.fr`… |
| en | `/en/`, `/en/instruments`, `/en/panier` | `app_home.en`… |
| es | `/es/`, `/es/instruments`, `/es/panier` | `app_home.es`… |

Mise en œuvre par les **préfixes localisés** du routeur Symfony, sans aucun bundle :
`config/routes.yaml` → `controllers: { resource: routing.controllers, prefix: { fr: '', en: '/en', es: '/es' } }`.
Le routeur crée une variante par langue, pose `_locale` et `_canonical_route` ; `path('app_home')` et
`redirectToRoute('app_home')` choisissent **automatiquement** la variante de la langue courante (le contexte
du routeur reçoit `_locale` de la requête). Les noms de route et les appels existants ne changent donc pas.
`translation.yaml` : `enabled_locales: [fr, en, es]`, `fallbacks: [fr]`.

- **Chemins non traduits** : `/en/panier`, `/es/compte/commandes` (décision 3 de l'utilisateur).
- `/` reste la page d'accueil française, **sans redirection** d'après `Accept-Language` (décision 2 de l'utilisateur) : URL
  stables, pas de `Vary: Accept-Language`, aucune mise en cache faussée, robots d'indexation servis
  correctement.
- Pas de mémorisation du choix (cookie, session ou profil) dans cette étape : la langue est celle de l'URL ;
  tous les liens internes la conservent (génération par nom de route).
- `_locale` est contraint par les préfixes déclarés : `/de/...` ou `/nl/...` répondent 404, aucune valeur
  arbitraire n'atteint le traducteur.

**D2 — Routes hors traduction.** Restent **sans préfixe et en français** : EasyAdmin (`/admin`, chargé par
`easyadmin.routes`, non concerné par le préfixe de `controllers`), `_liip_imagine`, `_profiler`/`_wdt`,
`/_error`. La transition d'administration (`Admin/OrderTransitionController`, route par attribut) doit être
**sortie** du préfixe (chargement séparé du dossier `src/Controller/Admin/` sans préfixe, ou attribut
`locale: 'fr'`) : sinon `/en/admin/...` existerait.

**D3 — Composants Live localisés.** `config/routes/ux_live_component.yaml` reçoit le même préfixe localisé
(`fr: '/_components'`, `en: '/en/_components'`, `es: '/es/_components'`). Sans cela, chaque re-rendu Live
(panier, ajout au panier, compteur) repasserait en français. Vérifié dans
`vendor/symfony/ux-live-component/src/EventListener/LiveComponentSubscriber.php` : la route est reconnue par
`_canonical_route` à défaut de `_route`, les variantes localisées sont donc acceptées. La garde d'en-têtes
des LiveActions et le CSRF ne dépendent pas du chemin.

**D4 — `access_control` réécrit (point de sécurité).** Les règles actuelles ne couvriraient plus
`/en/compte` ni `/es/commande` :

```yaml
- { path: ^/admin, roles: ROLE_ADMIN }
- { path: ^/(?:(?:en|es)/)?compte, roles: ROLE_USER }
- { path: ^/(?:(?:en|es)/)?commande, roles: ROLE_USER }
```

Les contrôleurs gardent leurs propres contrôles (`OrderVoter`, `#[IsGranted]` du Dashboard) : défense en
profondeur inchangée. Un test par langue et par règle est obligatoire (lot 1).

**D5 — Connexion, déconnexion, redirections.** `check_path: app_login` et `logout.path: app_logout` restent des
noms de route : `HttpUtils::checkRequestPath()` compare d'abord `_route` (`app_login.en`) puis **génère** le
chemin du nom donné avec les paramètres de la requête, ce qui retrouve `/en/connexion` (à confirmer par test,
lot 1). `default_target_path: app_home` et `logout.target: app_home` sont générés dans la langue de la requête
de connexion / déconnexion. Le point d'entrée (`/en/compte` anonyme → page de connexion) redirige vers
`app_login` dans la langue courante. Les redirections des contrôleurs (`redirectToRoute`) suivent la langue
d'elles-mêmes.

**D6 — Paiement factice et passerelle.** Les routes `/commande/{id}/paiement-factice` et
`/compte/commandes/{id}/payer` sont localisées comme les autres ; `FakePaymentGateway` / `PaymentRedirect`
génèrent leurs URL par le routeur, donc dans la langue courante. `PaymentGatewayInterface` ne change pas. Pour
Stripe (plus tard) : les URL de retour devront être générées dans la langue de la commande (`Order::locale`,
D10) ; le webhook reste sans préfixe.

**D7 — Sélecteur de langue (décision de l'utilisateur : boutons « FR », « EN », « ES » dans l'en-tête).**
Partiel `templates/_partials/language_switcher.html.twig`, inclus dans l'en-tête de bureau **et** dans le menu
mobile. Chaque bouton est un **lien** (`<a>`, requête GET : ni formulaire ni CSRF) vers la même page dans
l'autre langue : `path(canonical, app.request.attributes.get('_route_params')|merge({_locale: code}))` où
`canonical = app.request.attributes.get('_canonical_route')`, conservation de la chaîne de requête existante.
Accessibilité : texte visible « FR / EN / ES », `lang` et `hreflang` sur chaque lien, `aria-label` avec le nom
de la langue dans cette langue (« Français », « English », « Español »), `aria-current="true"` sur la langue
active, conteneur `<nav aria-label="…">` traduit. Repli quand la page n'a pas de route canonique (page
d'erreur, réponse 422 d'un POST) : lien vers `app_home` de la langue choisie. Le panier (session, cookie en
`path=/`) est conservé au changement de langue.

**D8 — En-tête : entrée active par route canonique.** Toutes les comparaisons `route == 'app_…'` /
`route in [...]` de `templates/_partials/header.html.twig` lisent désormais `_canonical_route` (variable
`route` calculée une seule fois en tête de partiel). Même règle pour tout code qui lirait `_route`
(rechercher `current_route` et `_route` dans `templates/` et `src/`).

**D9 — Référencement.** `base.html.twig` : `<html lang="{{ app.request.locale }}">` ; bloc `<link
rel="alternate" hreflang="fr|en|es">` + `hreflang="x-default"` (version française) en **URL absolues**, sur les
pages GET publiques (même calcul que D7) ; `<link rel="canonical">` vers la page de la langue courante. Pas
de sitemap (aucun aujourd'hui). Slug de la fiche produit (ADR 0001 Q3, décoratif, 301) : calculé sur le nom
affiché ; le contenu produit étant traduit (D12, lot 5), le slug suit la langue, la redirection 301 existante
corrige tout slug périmé.

### Langue des emails et de la commande

**D10 — `Order::locale`.** Nouvelle colonne `customer_order.locale` `VARCHAR(5)` non nulle, écrite **une
seule fois** à la création de la commande par `OrderPlacer` (langue de la requête de checkout, validée
contre `enabled_locales`), sans setter public ; lecture seule ensuite. Migration non destructive :
ajout avec `DEFAULT 'fr'` pour les lignes existantes, puis retrait du défaut (le mapping n'en porte pas).
Le workflow `order_process`, ses transitions et `workflow.order_process.completed.pay` ne changent pas ;
l'abonné `OrderPaidSubscriber` continue de dispatcher `SendOrderConfirmation` après commit.

**D11 — Emails rendus dans la bonne langue par le worker.** `SendOrderConfirmationHandler` appelle
`TemplatedEmail::locale($order->getLocale())` : le `BodyRenderer` de Symfony rend alors le gabarit sous
cette locale (`LocaleSwitcher`), y compris `|trans`, les filtres de format (D13) et un éventuel `url()` (qui
devra passer `_locale: order.locale` explicitement, le worker n'ayant pas de requête). L'objet est traduit
par `TranslatorInterface::trans(..., locale: $order->getLocale())`. **L'email de contact reste en français**
(destinataire : la boutique) ; seul l'objet de la demande, issu de `ContactSubject`, est rendu en `fr`.
La langue de l'utilisateur n'est **pas** stockée sur `User` (voir Alternatives).

### Périmètre et organisation des traductions

**D12 — Deux périmètres, dans cet ordre.**

1. **Interface** (lots 1 à 4) : templates du site, flash, exceptions métier affichées, validations, formulaires,
   libellés d'enums, emails client, textes légaux « démo », mention `demo_notice`, citation B.B. King, textes des
   contrôleurs Stimulus. **Le back-office EasyAdmin reste en français** (décision 5 de l'utilisateur).
2. **Contenu produit** (lot 5, retenu par l'utilisateur, décision 4) : entité dédiée
   `App\Entity\ProductTranslation` (table `product_translation`) :

   | Champ | Type | Règle |
   | --- | --- | --- |
   | `id` | UUIDv7 | constructeur (ADR 0001) |
   | `product` | `ManyToOne` → `Product`, non nul | FK `ON DELETE CASCADE` ; côté `Product` : `OneToMany` indexé par `locale`, `cascade: ['persist']`, `orphanRemoval: true` |
   | `locale` | `VARCHAR(5)` | `en` ou `es` (**jamais `fr`** : le français reste dans `product`) ; unique `(product_id, locale)` |
   | `name` | `VARCHAR(150)` non nul | mêmes bornes que `Product::name` |
   | `summary`, `origin` | nullables | mêmes bornes |
   | `description` | `TEXT` non nul | |
   | `highlights`, `specifications` | JSON non nuls | mêmes listes `{label, value}` et mêmes validations qu'ADR 0004 D2 |

   Lecture par `Product::localized(string $locale): ProductContent` (objet de valeur `readonly`) : chaque champ
   absent ou vide **retombe sur le français**, champ par champ. Marque, référence, prix, stock, images et type
   ne sont pas traduits. Les `alt` de galerie saisis restent en français ; les `alt` par défaut (« {nom} — vue
   N ») sont des clés traduites. Saisie EasyAdmin : `CollectionField` `translations` (une entrée par langue,
   formulaire `ProductTranslationType`) dans un onglet « Traductions » de `ProductCrudController`. Requêtes :
   chargement des traductions de la langue courante par jointure filtrée dans `findActiveForCatalog()`,
   `findRelatedActive()` et la fiche (pas de N+1).

**D13 — Formats dépendant de la langue, sans `float` ni nouvelle dépendance.**

- `price` : reste en **arithmétique entière** ; séparateurs et place du symbole lus par `NumberFormatter`
  (`getSymbol(DECIMAL_SEPARATOR_SYMBOL)`, partie entière formatée par `NumberFormatter::format()` sur
  l'entier `intdiv($cents, 100)`, position de `¤` dans `getPattern()` du style `CURRENCY`) ; centimes ajoutés par
  `sprintf('%02d')`. Résultats attendus (à figer en test) : fr « 1 890,00 € », en « €1,890.00 », es « 1890,00 € »
  (CLDR : pas de séparateur de milliers sous 10 000 en espagnol) et « 18.900,00 € ».
- `country_name` : `Countries::getName($code, $locale)`.
- Dates : nouveau filtre `local_datetime` (`IntlDateFormatter`, styles `MEDIUM`/`SHORT`) à la place des deux
  `|date('d/m/Y…')`.
- La locale est lue sur `Symfony\Component\Translation\LocaleSwitcher` (injecté dans `CatalogExtension`) : juste
  en HTTP **et** dans le worker (D11).

**D14 — Fichiers, domaines, clés.**

- **Format :** YAML ICU, `translations/<domaine>+intl-icu.<locale>.yaml` pour `fr`, `en`, `es` (lisible en
  revue de code, cohérent avec le reste de la configuration ; XLIFF écarté). Clés **hiérarchiques sémantiques**
  en anglais technique (`header.nav.home`, `cart.empty`, `flash.contact.sent`, `enum.order_status.paid`),
  jamais la phrase française comme clé ; le fichier `fr` est la **source de vérité**.
- **Domaines :** `messages` (interface, flash, exceptions, enums), `validators` (messages de contraintes : le
  composant Validator traduit ce domaine automatiquement ; les messages par défaut de Symfony sont déjà
  fournis en fr/en/es), `emails` (gabarits et objets). Domaine `security` de Symfony : utilisé tel quel, en
  retirant le `'fr'` forcé de `login.html.twig`.
- **Pluriels et variables** : ICU (`{count, plural, one {# instrument} other {# instruments}}` — en français la
  catégorie `one` couvre 0 et 1) ; paramètres nommés (`{product}`), jamais de concaténation de phrases.
- **Enums** : implémentent `Symfony\Contracts\Translation\TranslatableInterface` (`trans()` → clé
  `enum.<enum>.<valeur>`) ; Twig `{{ order.status|trans }}`, formulaires `choice_label` renvoyant l'enum
  (objet traduisible). `label()` est **conservé** et renvoie le français : il sert au back-office, aux
  messages de validation de `Product` (saisie admin) et à l'objet de l'email de contact.
- **Exceptions métier affichées** (`OrderPlacementException`, `CartException`, `InsufficientStockException`) :
  portent une `TranslatableMessage` (clé + paramètres) en plus du message technique ; le contrôleur traduit à
  l'affichage. Les flash sont traduits **dans le contrôleur** (`TranslatorInterface`, langue de la requête)
  avant `addFlash()` : la session ne stocke que des chaînes. Flash d'administration : en français, inchangés.
- **Textes longs** (dialogues légaux « démo », 27 segments avec balisage) : un partiel par langue
  `templates/_partials/legal/<locale>.html.twig`, inclus selon la locale avec repli `fr` — pas de HTML dans les
  catalogues, donc jamais de `|raw` sur une traduction.
- **JavaScript** : aucun catalogue côté navigateur ; les textes sont passés aux contrôleurs Stimulus par des
  valeurs (`data-catalog-filter-label-value` avec les deux formes ICU déjà rendues, `data-password-toggle-*`).
- **Globales Twig** : `site_name` inchangé (« Mediator ») ; `demo_notice` devient la clé `site.demo_notice`.
- **Citation B.B. King** : en anglais, la phrase **originale** (« The beautiful thing about learning is nobody
  can take it away from you. ») ; en espagnol, « Lo maravilloso de aprender es que nadie te lo puede quitar. » (décision 6), auteur seul, sans
  source inventée.

## Volumétrie (comptée le 2026-12-14)

| Ensemble | Fichiers | Chaînes (approx.) |
| --- | --- | --- |
| Templates du site (hors `admin/`) | 28 | ~340 segments (texte, `alt`, `aria-label`, `title`, littéraux Twig) — en-tête ~55, fiche produit ~30, dialogues légaux ~27, pied ~20, accueil ~20, panier Live ~20, checkout ~18, commande ~18 |
| Templates admin (restent en fr) | 3 | ~18 |
| Messages de contraintes | 6 classes | 35 |
| Libellés de formulaires du site | 3 types | ~20 |
| Flash du site + retours de paiement | 5 contrôleurs | 14 |
| Exceptions métier affichées | 3 services | 8 |
| Libellés d'enums (5 enums) | 5 | 58 (dont `InstrumentGroup` : 15) |
| Objets d'emails client | 1 | 1 (+ gabarit `order_confirmation` ~13) |
| Textes JavaScript | 2 contrôleurs | 3 |
| **Total interface** | | **~470 clés en fr**, soit ~940 traductions (en + es) |
| Contenu produit de démo (D12.2, lot 5) | `AppStory` | 38 produits × ~25 champs (nom, résumé, description, origine, 4 points forts et 5 à 8 caractéristiques en libellé + valeur) ≈ 950 champs **par langue** |

## Lots proposés

| Lot | Contenu | Agents | Volume |
| --- | --- | --- | --- |
| 0 | Réponses aux questions, ADR acceptée (fait le 2026-12-14) | `architecte` | — |
| 1 | Socle : `translation.yaml`, préfixes localisés (`routes.yaml`, Live, sortie de l'admin), `access_control` (D4), en-tête par route canonique (D8), sélecteur FR/EN/ES (D7), `<html lang>`, `hreflang`/`canonical` (D9), filtres `price`/`country_name`/`local_datetime` (D13), catalogues vides. Le site reste intégralement en français. | `dev-symfony` → `testeur` → `verificateur` | ~10 fichiers de config/`src`, 3 templates |
| 2 | Extraction en clés **fr** : 28 templates, flash, exceptions, enums `TranslatableInterface`, formulaires, `validators`, textes JS, dialogues légaux en partiel `fr`. Non-régression : les 508 tests existants restent verts sans modification de leurs textes attendus. | `dev-symfony` → `verificateur` | ~470 clés |
| 3 | Catalogues **en** et **es** (interface, validations, partiels légaux en/es, citation). | `dev-symfony` → `testeur` → `verificateur` | ~940 traductions |
| 4 | Emails localisés : `Order::locale` (D10), migration, `TemplatedEmail::locale()`, objet traduit. | `dev-symfony` → `migrations` → `testeur` → `verificateur` | 1 migration, 3 fichiers |
| 5 | Contenu produit (décision 4) : `ProductTranslation`, migration, EasyAdmin, requêtes, fixtures en/es, snapshot dans la langue de la commande (décision 7). | `architecte` (complément) → `dev-symfony` → `migrations` → `testeur` → `verificateur` | 1 entité, 1 migration, ~1 900 champs de démo |
| 6 | Audit : `access_control` par langue, sélecteur (pas de redirection ouverte : seules des routes nommées sont générées), absence de `|raw` sur les traductions, `_locale` borné, Live et CSRF en en/es dans un navigateur. | `auditeur-securite` → corrections `dev-symfony` → `verificateur` | — |
| 7 | Documentation : `overview.md` (routes, langues), `database-schema.md` (`customer_order.locale`, `product_translation`), `github-actions.md` (lint des traductions), `README.md` (retrait du néerlandais). | `redacteur-docs` | 4 fichiers |

Recette navigateur de l'utilisateur après les lots 3 et 5 (panier Live, checkout, paiement factice, connexion /
déconnexion en `/en` et `/es`).

## Tests à écrire

- **Routes** : chaque page publique GET répond 200 en `/`, `/en/…`, `/es/…` ; `/de/` et `/nl/` répondent 404 ;
  `/en/admin` n'existe pas ; `debug:router` ne contient aucune route admin localisée.
- **Sécurité (D4)** : `/en/compte`, `/es/compte/commandes`, `/en/commande` anonymes → redirection vers la
  connexion **de la même langue** ; utilisateur connecté → 200 ; propriétaire seul pour une commande (`OrderVoter`)
  en `/es/compte/commandes/{id}`.
- **Connexion / déconnexion** : POST sur `/en/connexion` → redirection `/en/` ; déconnexion depuis `/es/` →
  `/es/` ; limitation des tentatives inchangée.
- **Live** : `CartLive`, `AddToCartButton`, `CartCounter` rendus et actions en `en` (libellés anglais après
  action) ; l'URL du composant contient `/en/_components`.
- **Sélecteur** : liens FR/EN/ES présents, `aria-current` sur la langue active, conservation des paramètres de
  route (fiche produit), repli vers l'accueil sur une page 422.
- **Paiement factice (3 scénarios)** en `en` : redirections et flash dans la langue ; transitions toujours par le
  workflow.
- **Formats** : `price` (0, 99, 189000, 1890000, négatif) en fr/en/es ; aucune conversion flottante
  (test d'architecture : pas de `(float)` ni de `/ 100` dans `CatalogExtension`) ; `country_name`, `local_datetime`.
- **Catalogues** : test qui charge `messages`, `validators`, `emails` en fr/en/es et compare les ensembles de clés
  (aucune clé manquante ni orpheline) ; aucune valeur vide ; syntaxe ICU valide.
- **Enums** : chaque cas de chaque enum a sa clé dans les trois langues (`TranslatableInterface`).
- **Emails** : confirmation d'une commande passée en `es` rendue en espagnol par le handler, hors requête HTTP ;
  `Order::locale` figé à la création ; email de contact en français quelle que soit la langue du visiteur.
- **Lot 5** : repli champ par champ sur le français ; unicité `(product, locale)` ; refus de `locale = fr` ;
  snapshot `OrderItem` figé dans la langue de la commande (décision 7).
- **CI** : ajouter `php bin/console lint:translations` (syntaxe des catalogues, Symfony ≥ 7.2) après
  `lint:yaml` dans `.github/workflows/ci.yaml` ; la complétude est vérifiée par le test PHPUnit ci-dessus
  (`debug:translation --only-missing` reste un outil local).

## Invariants préservés

- Montants en centimes `int` ; le formatage localisé ne passe jamais par un `float` (D13).
- UUIDv7 et URL produit par UUID (ADR 0001 Q3) inchangés ; seul le préfixe de langue s'ajoute.
- Snapshot `OrderItem` immuable : aucune colonne modifiée par les lots 1 à 4.
- Transitions uniquement par le workflow `order_process` ; aucune transition, place ni événement nouveau.
- `PaymentGatewayInterface` inchangée.
- Contrôleurs maigres : la traduction des flash est un appel de service, pas de logique métier.

## Alternatives écartées

- **Préfixe aussi pour le français (`/fr/…`) avec redirection de `/`** : symétrique, mais casse toutes les URL
  existantes, les 30 `assertResponseRedirects()` et la centaine d'appels `request('GET', '/…')` des tests, et
  impose une redirection sur la page d'accueil. Gain SEO nul pour un site de démo.
- **Sous-domaines (`en.mediator…`)** : DNS, certificats, `trusted_hosts`, cookies de session et CSRF à partager
  entre hôtes ; disproportionné.
- **Langue en session ou en cookie, URL inchangées** : une même URL sert plusieurs langues (cache et
  référencement faussés, liens partagés trompeurs), et les composants Live doivent relire la session.
- **Négociation `Accept-Language` sur chaque requête** : mêmes défauts, plus `Vary: Accept-Language` ; gardée
  seulement comme option de redirection unique de `/`, écartée (décision 2).
- **Chemins traduits (`/en/cart`)** : double ou triple déclaration des 17 chemins, risque de divergence avec
  `access_control` ; possible plus tard par les chemins localisés du routeur (écarté pour cette étape, décision 3).
- **Phrase française comme clé** : clés instables (une correction de texte casse les autres langues), pas de
  regroupement par écran.
- **XLIFF** : outillé pour des traducteurs professionnels, mais verbeux à relire en revue ; inutile ici.
- **`twig/intl-extra` (`format_currency`, `format_datetime`)** : nouvelle dépendance, et `format_currency`
  attend un nombre décimal (donc un `float` construit depuis les centimes), contraire à `CLAUDE.md` §4.1.
- **Contenu produit en colonnes par langue (`name_en`, `name_es`…)** ou **JSON `{fr, en, es}` par champ** : schéma
  à modifier à chaque langue, validation par champ et par langue dupliquée, requêtes sur le JSON pénibles,
  `highlights`/`specifications` déjà en JSON deviendraient du JSON imbriqué.
- **Gedmo Translatable (`stof/doctrine-extensions-bundle`) ou KnpLabs DoctrineBehaviors** : **nouveau bundle** ;
  Gedmo stocke les traductions dans une table générique (EAV, chaînes sans contrainte de longueur ni
  validation par champ, champs JSON mal pris en charge) et modifie l'entité selon une locale globale ;
  DoctrineBehaviors a un support irrégulier des versions récentes de Doctrine ORM. Une entité dédiée de
  ~80 lignes couvre le besoin sans dépendance.
- **Langue préférée sur `User`** : utile pour des emails hors parcours (expédition, remboursement — encore
  inexistants), mais redondante avec `Order::locale` pour la confirmation ; à reconsidérer avec les emails
  d'administration (point « À faire » de l'audit 11).
- **Traduire le back-office EasyAdmin** : public réduit (administrateurs francophones), ~25 libellés de champs,
  flash et filtres en plus, et saisie du contenu traduit déjà prévue dans un onglet dédié.
- **Traduire l'email de contact** : il est destiné à la boutique, pas au visiteur.

## Conséquences

- **Migrations** : une pour `customer_order.locale` (lot 4), non destructive ; une pour `product_translation`
  (lot 5). `doctrine:schema:validate` à vérifier après chacune.
- **Configuration** : `translation.yaml`, `routes.yaml`, `routes/ux_live_component.yaml`, chargement séparé des
  contrôleurs d'administration, `security.yaml` (`access_control`), `twig.yaml` (`demo_notice`).
- **Tests existants** : restent valides en français (URL sans préfixe, textes inchangés) ; les tests qui lisent
  `app.current_route` ou `_route` sont à revoir (D8). Les tests Live (`CartComponentsTest`…) doivent passer avec
  la route localisée.
- **Cache HTTP** : aucune page ne varie selon un en-tête ou un cookie de langue ; `CatalogOverview` mémorise
  par requête, sans clé de langue à ajouter (lot 1-4) ; au lot 5, sa mémorisation doit inclure la locale si elle
  devient persistante (aujourd'hui elle ne l'est pas).
- **CSRF** : inchangé (jetons stateless, cookie en `path=/`, sélecteur sans formulaire).
- **Polices** : les sous-ensembles `latin` + `latin-ext` (ADR 0004 D13) couvrent l'espagnol (ñ, á, ¿, ¡).
- **Charge de rédaction** : ~940 traductions d'interface ; ~1 900 champs de démo pour le contenu produit
  traduit. Les traductions sont rédigées par l'agent de développement et doivent être relues (pas de
  traduction automatique non relue des textes légaux).
- **Documents à corriger (néerlandais retiré par l'utilisateur)** : `README.md` (§ « Langue du projet » : « anglais,
  néerlandais et espagnol ») et `docs/architecture/overview.md` (§ « Traduction ») — par `redacteur-docs`, lot 7 ;
  `.claude/MEMORY.md` (« Décisions » : « Langues de la future traduction : anglais, néerlandais, espagnol ») — par
  la session principale. Le présent ADR ne les modifie pas.

## Décisions de l'utilisateur

Questions soumises le 2026-12-14 ; l'utilisateur a retenu les huit recommandations le même jour.

1. **Schéma d'URL** : français sans préfixe, `/en/` et `/es/` préfixés (D1).
2. **Première visite** : `/` toujours en français ; ni redirection selon `Accept-Language`, ni cookie ou session
   de mémorisation ; la langue se choisit par les boutons FR / EN / ES (D7).
3. **Chemins** : chemins français conservés sous le préfixe (`/en/panier`, `/es/compte/commandes`).
4. **Contenu produit** : traduit dans cette étape par l'entité `ProductTranslation` (D12.2), au lot 5, **après**
   les lots 1 à 4.
5. **Back-office EasyAdmin** : reste en français, sans préfixe (D2).
6. **Citation B.B. King** : en anglais, la phrase originale « The beautiful thing about learning is nobody can
   take it away from you. » ; en espagnol, « Lo maravilloso de aprender es que nadie te lo puede quitar. » ;
   auteur seul, sans source.
7. **Snapshot `OrderItem::productName`** : figé **dans la langue de la commande** (`Order::locale`), c'est-à-dire
   le nom vu par le client au moment de l'achat ; à mettre en œuvre au lot 5 (`OrderPlacer` copie
   `Product::localized($order->getLocale())->name`), aucune colonne de `order_item` ne change.
8. **Textes légaux « démo »** : traduits en anglais et en espagnol (partiels `templates/_partials/legal/en|es`,
   lot 3).

## Lot 5 — conception détaillée

Rédigée le 2026-12-14 par l'agent `architecte` (branche `feature/15-traduction`, lots 1 à 4 faits). Le statut de
l'ADR reste **acceptée**. Cette section **précise et, sur trois points, amende** le tableau de D12.2 :
`description` devient nullable (repli champ par champ), une colonne `slug` est ajoutée, et la collection
`Product::translations` **n'est pas indexée par `locale`** (voir L5.2). En cas d'écart, cette section prévaut.
Les choix marqués « **choix par défaut, signalé à l'utilisateur** » ne sont tranchés ni par l'ADR ni par
l'utilisateur ; ils prennent l'option la plus simple et restent réversibles.

### L5.1 — Entité `App\Entity\ProductTranslation` (table `product_translation`)

| Champ | Colonne | Nul ? | Règle |
| --- | --- | --- | --- |
| `id` | `BINARY(16)` (type `uuid`) | non | UUIDv7 affecté au constructeur (ADR 0001) ; une clé composite `(product, locale)` est écartée (L5.11) |
| `product` | `product_id BINARY(16)` | non | `ManyToOne(inversedBy: 'translations')`, `JoinColumn(nullable: false, onDelete: 'CASCADE')` |
| `locale` | `VARCHAR(5)` | non | **passée au constructeur, sans setter** (immuable) ; valeurs admises : `ProductTranslation::LOCALES = ['en', 'es']`, sinon `\InvalidArgumentException` (donc `fr` refusé : le français reste dans `product`) ; doublée d'un `Assert\Choice` pour un message de formulaire propre |
| `name` | `VARCHAR(150)` | **non** | `NotBlank`, `Length(min: 2, max: 150)` — une traduction sans nom n'a pas de sens : la ligne n'existe que si le nom est traduit |
| `slug` | `VARCHAR(170)` | non | calculé par `setName()` exactement comme `Product::setName()` (`AsciiSlugger`, minuscules, 170) ; jamais saisi |
| `summary` | `VARCHAR(200)` | oui | `Length(max: 200)` ; chaîne blanche → `null` |
| `origin` | `VARCHAR(120)` | oui | `Length(max: 120)` ; chaîne blanche → `null` |
| `description` | `LONGTEXT` | **oui** (amende D12) | pas de borne, comme `Product::description` ; blanche → `null` (repli fr) |
| `highlights` | `JSON` | non | liste `{label, value}` ; `Count(max: Product::MAX_HIGHLIGHTS)` (6), libellé ≤ 40, valeur ≤ 120 ; **liste vide = repli fr** |
| `specifications` | `JSON` | non | `Count(max: Product::MAX_SPECIFICATIONS)` (20), libellé ≤ 60, valeur ≤ 255 ; liste vide = repli fr |

- Contrainte unique **`uniq_product_translation_locale (product_id, locale)`** en base, et
  `#[UniqueEntity(fields: ['product', 'locale'])]` pour un message propre (doublon déjà en base).
- **Mêmes validations que `Product`, sans copier-coller** : la contrainte `Assert\All` + `Collection` des paires
  est extraite dans une contrainte composée `App\Validator\LabelValuePairs(labelMax, valueMax)`
  (`Symfony\Component\Validator\Constraints\Compound`), utilisée par `Product` **et** `ProductTranslation`.
  `nullIfBlank()` et `normalizePairs()` (aujourd'hui `private static` dans `Product`) passent dans un trait
  `App\Entity\LabelValuePairsTrait` partagé. Comportement de `Product` strictement inchangé (tests existants).
- Côté `Product` : `#[ORM\OneToMany(targetEntity: ProductTranslation::class, mappedBy: 'product',
  cascade: ['persist'], orphanRemoval: true, fetch: 'EAGER')]`, **sans `indexBy`**, plus
  `#[Assert\Valid]` et un `#[Assert\Callback]` qui refuse deux traductions de même langue dans la collection en
  mémoire (cas que `UniqueEntity` ne voit pas : deux entrées nouvelles dans le même formulaire). Méthodes
  `getTranslations()`, `getTranslation(string $locale): ?ProductTranslation` (parcours de ≤ 2 éléments),
  `addTranslation()` (pose le produit), `removeTranslation()` (orphanRemoval supprime la ligne).
- Pas de `createdAt`/`updatedAt` sur la traduction (aucun besoin : ni Vich, ni tri).
- `ProductTranslation::LOCALES` est une constante (une entité ne lit pas la configuration) ; un test vérifie
  qu'elle égale `%kernel.enabled_locales%` moins `%kernel.default_locale%`. Ajouter une langue = constante +
  `enabled_locales` + catalogues, sans migration.
- **`alt` de galerie : non retenu dans `ProductTranslation`** (choix par défaut, signalé à l'utilisateur). Le
  texte alternatif appartient à chaque `ProductImage`, pas au produit : le traduire demanderait une seconde
  entité (`ProductImageTranslation`) ou un JSON indexé par nom de fichier, cassé à chaque remplacement d'image
  (noms `Base64Namer` aléatoires). Règle d'affichage : en `fr`, l'`alt` saisi est utilisé comme aujourd'hui ; en
  `en`/`es`, l'`alt` saisi (français) est **ignoré** et remplacé par l'`alt` par défaut traduit
  (`product.gallery.view_alt` avec le nom traduit ; image principale : nom traduit) — un `alt` français dans une
  page `lang="en"` serait mal prononcé par les lecteurs d'écran. Centralisé dans `ProductContent::galleryAlts`.

### L5.2 — API de lecture : `Product::localized()` et filtre Twig `localized`

- `Product::localized(string $locale): App\Dto\ProductContent` construit un objet `final readonly class
  ProductContent` : `name`, `slug`, `summary`, `description`, `origin`, `highlights`, `specifications`,
  `galleryAlts`, `locale` (langue effectivement demandée).
- **Repli sur le français, champ par champ** : pour `fr` ou une langue absente de `LOCALES`, tout vient de
  `Product`. Sinon, avec `$t = getTranslation($locale)` : `name`/`slug` de `$t` (toujours présents si `$t`
  existe) ; `summary`, `origin`, `description` de `$t` s'ils sont non nuls, sinon ceux de `Product` ;
  `highlights` et `specifications` : la liste traduite **si elle n'est pas vide, en bloc**, sinon la liste
  française — pas de fusion élément par élément (choix par défaut, signalé à l'utilisateur : une liste traduite
  partielle mélangerait deux langues dans un même tableau). `galleryAlts` : ceux de `Product` en `fr`, `[]`
  sinon (L5.1).
- Aucune mémorisation dans l'entité (objet construit à la demande, coût négligeable ; pas d'état caché à
  invalider après une édition).
- **Templates** : filtre `localized` ajouté à `App\Twig\CatalogExtension` (qui reçoit déjà le
  `LocaleSwitcher`, juste en HTTP, dans les re-rendus Live et dans le worker) :
  `{% set contenu = product|localized %}` en tête de partiel ou de boucle, puis `contenu.name`, `contenu.slug`…
  (toujours via une variable : pas d'enchaînement `product|localized.name`, dont la précédence est peu lisible).
  À convertir : `catalog/_card.html.twig` (sert aussi aux « produits voisins » de la fiche et à l'accueil s'il
  affiche des cartes), `catalog/show.html.twig` (fil d'Ariane, `h1`, origine, accroche, description, points
  forts, caractéristiques, `alt`), `components/CartLive.html.twig`, `checkout/index.html.twig`,
  `brand/index.html.twig` (liens produit de `/maisons`). **Tout lien `app_product_show` passe `contenu.slug`**
  (sinon chaque clic coûte une 301). Les pages de commande (`order/show`, paiement, email) lisent le snapshot
  `OrderItem`, inchangé. Marque, référence, prix, stock, type, images : non traduits, lus sur `Product`.
- **Services PHP** affichant un nom de produit : `CartService` (exception `error.cart.product_unavailable_named`)
  et `OrderPlacer` (`error.order.insufficient_stock`) passent `localized($locale)->name`, locale lue sur le
  `LocaleSwitcher` injecté. `StockManager` lit déjà `OrderItem::getProductName()` (snapshot dans la langue de
  la commande) : inchangé.
- **Pas de N+1** : `fetch: 'EAGER'` sur `Product::translations`. Vérifié dans
  `vendor/doctrine/orm/src/UnitOfWork.php` (ORM 3.8.0) : une collection `OneToMany` EAGER est chargée **par lot**
  (`scheduleCollectionForBatchLoading()`, une requête `WHERE product_id IN (…)` par tranche de 100 produits) à la
  fin de chaque hydratation — **sauf si la collection est indexée** (`! $assoc->isIndexed()`) : avec
  `indexBy: 'locale'`, Doctrine la chargerait produit par produit, d'où l'abandon de `indexBy` (amende D12).
  Conséquence : catalogue, accueil, `/maisons`, produits voisins, panier (`findActiveByIds()`), composants Live
  (`AddToCartButton` réhydraté par `find()`), checkout et `OrderPlacer` chargent les traductions en **une requête
  de plus**, sans aucun changement de repository, et sans `setMaxResults()` faussé (aucune jointure de
  collection dans les requêtes paginées `findActiveForCatalog()`/`findRelatedActive()`). Toutes les langues
  sont chargées (≤ 2 lignes par produit) : **jamais de jointure filtrée sur la locale** (collection partielle
  marquée initialisée, piège Doctrine connu). La phrase de D12 « jointure filtrée dans `findActiveForCatalog()`… »
  est remplacée par ce mécanisme.
- **Filtre Stimulus du catalogue** : inchangé — il filtre par `data-group` (groupe d'instruments), jamais par
  nom ; les compteurs viennent des catalogues `messages`. **Composants Live** : le re-rendu passe par
  `/en/_components` (D3), la locale de la requête alimente le `LocaleSwitcher`, donc `|localized` rend la bonne
  langue ; aucune `LiveProp` ne transporte de texte traduit.
- **`CatalogOverview`** : mémorise des entités `Product` (indépendantes de la langue) : aucune clé de langue à
  ajouter (la conséquence « Cache HTTP » de l'ADR est sans objet tant que la mémorisation reste par requête).

### L5.3 — Slug et redirection 301

- **Le slug suit le nom traduit** (confirme D9) : `/en/produit/{id}/{slug-anglais}`. Le chargement reste par UUID
  (ADR 0001 Q3), le slug est décoratif.
- `CatalogController::show()` compare `$slug` à `$product->localized($request->getLocale())->slug` ; s'il
  diffère, **301 vers le slug de la même langue** (ex. `/en/produit/{id}/lyre-calliope-4-cordes` →
  `/en/produit/{id}/calliope-4-string-lyre`). Sans traduction anglaise, le slug anglais est le slug français
  (repli), donc aucune boucle. Une traduction modifiée change le slug : les anciens liens redirigent (301).
- **Sélecteur de langue et `hreflang` sans redirection** : aujourd'hui `locale_url()` recopie les paramètres de la
  route courante, donc le slug de la langue affichée — le lien « EN » d'une fiche française pointerait vers une
  301 et les `<link rel="alternate">` vers des URL non canoniques. Correction générique : `locale_url(locale,
  absolute = false, array routeParams = [])` fusionne en dernier des paramètres fournis ; `CatalogController::show()`
  passe au template `alternate_route_params` = `{fr: {slug: …}, en: {slug: …}, es: {slug: …}}` (un appel
  `localized()` par langue activée) ; `base.html.twig` (bloc `alternates`) et
  `_partials/language_switcher.html.twig` appellent `locale_url(code, …, alternate_route_params[code] ?? {})`.
  Les variables passées à `render()` sont visibles dans le gabarit parent et ses `include` : aucune autre page
  n'est touchée. Pas de redirection ouverte : seules des routes nommées sont générées, le slug est contraint par
  `[a-z0-9-]*`.

### L5.4 — Snapshot `OrderItem` (décision 7)

- `OrderItem::__construct()` (appelé par `fromProduct()`) copie `productName` =
  `$product->localized($order->getLocale())->name` : l'`Order` est construit avec sa langue **avant** l'ajout
  des lignes (lot 4), donc le snapshot ne dépend d'aucun contexte de requête. Signature de `fromProduct()` et
  `OrderPlacer::place()` inchangées (seul le message d'erreur d'`OrderPlacer` change, L5.2).
- `productBrand`, `productImage`, `unitPriceInCents` : inchangés (non traduits). `OrderItem` reste
  `readOnly: true` ; **aucune colonne de `order_item` ne change** (le nom traduit tient dans `VARCHAR(150)`, même
  borne que `ProductTranslation::name`).
- Une commande passée en anglais affiche ses noms anglais partout (historique `/compte`, page de commande en
  `fr`, email, back-office) : c'est l'archive de ce que le client a vu (choix par défaut, signalé à
  l'utilisateur ; aucun nom « re-traduit » à l'affichage).
- **Empreinte du panier** (`CartService::fingerprint()`, `uuid:quantité:prix`) : **inchangée**. Le nom n'en fait
  pas partie aujourd'hui (une correction du nom français entre récapitulatif et validation n'invalide pas non
  plus la commande) ; le récapitulatif et le POST de validation sont dans la même langue (URL du formulaire
  localisée), donc le nom figé est celui affiché, au texte près d'une édition concurrente de la traduction —
  sans enjeu contractuel (prix et quantités restent protégés). Choix par défaut, signalé à l'utilisateur.

### L5.5 — Saisie EasyAdmin (le back-office reste en français)

- Nouvel onglet **« Traductions »** de `ProductCrudController`, après « Fiche » : `CollectionField::new('translations',
  'Traductions')` avec `setEntryType(App\Form\Admin\ProductTranslationType::class)`, `by_reference: false`,
  `allowAdd()`, `allowDelete()`, `renderExpanded()`, `hideOnIndex()`, aide : « Une entrée par langue (anglais,
  espagnol). Le nom est obligatoire ; tout autre champ laissé vide affiche le texte français. »
- `ProductTranslationType` (`data_class` `ProductTranslation`, `empty_data` = fermeture
  `fn (FormInterface $f) => new ProductTranslation((string) $f->get('locale')->getData())`) : `locale`
  (`ChoiceType`, choix `Anglais => en`, `Espagnol => es`, **désactivé** sur une entrée existante — écouteur
  `PRE_SET_DATA` — puisque la langue est immuable), `name`, `summary` (textarea), `origin`, `description`
  (textarea), `highlights` et `specifications` (`CollectionType` de `LabelValueType` existant, mêmes
  `label_max_length`/`value_max_length` que l'onglet « Fiche »). Le `slug` n'est pas saisi (affiché en détail
  seulement, facultatif).
- Les onglets existants « Fiche » et « Général » prennent la mention « (français) » sur les libellés traduisibles.
- **Validation** : celle de l'entité (L5.1) — doublon de langue dans le formulaire (`Callback` de `Product`) ou
  en base (`UniqueEntity`), langue hors `en`/`es` (choix + constructeur), 6/20 éléments, bornes de longueur. Une
  valeur `locale` injectée (`fr`, `de`, `en` sur une entrée existante) est refusée ou ignorée. Pas de limite de
  nombre propre : 2 au plus découle de l'unicité.
- **Transaction** : rien à changer — les traductions sont persistées par `cascade: ['persist']` dans le même
  `flush()` que le produit, y compris dans la transaction manuelle de `updateEntity()` (ajustement de stock) ; le
  `rollBack()` + `clear()` existant les annule aussi.
- Recherche de l'index admin : reste sur `reference`, `name` (français), `brand` (choix par défaut, signalé à
  l'utilisateur ; chercher dans les traductions demanderait une jointure dans la recherche EasyAdmin).
- Pas de copie automatique du français vers une nouvelle traduction (le repli champ par champ la rend inutile).

### L5.6 — Migration

Une migration (`make:migration`, relue par `migrations`) : `CREATE TABLE product_translation` (colonnes de L5.1,
`utf8mb4`, mêmes types que `product` pour les JSON et le texte), clé primaire `id`, index unique
`uniq_product_translation_locale (product_id, locale)` — qui sert aussi l'index de la clé étrangère et la
requête `IN` du chargement EAGER ; laisser Doctrine générer ce qu'il juge nécessaire pour la FK sans retouche
manuelle contraire au mapping —, FK `product_id` → `product(id)` `ON DELETE CASCADE`. `down()` : `DROP TABLE`.
**Aucune donnée existante n'est lue ni modifiée** (`product`, `order_item` intacts) ; un produit sans ligne de
traduction s'affiche en français dans les trois langues. Vérifier `doctrine:schema:validate` en dev et en test,
`down`/`up` rejoués sur la base de test seulement.

### L5.7 — Données de démo (38 produits × 2 langues)

- **Fichiers de données versionnés**, écrits une fois par `dev-symfony` puis relus : `fixtures/translations/
  products.en.php` et `products.es.php` (PHP `declare(strict_types=1);` qui `return` un tableau — même format que
  les tableaux d'`AppStory`, aucune dépendance de lecture, erreurs de syntaxe vues par `php -l`/PHPUnit) :

  ```php
  return [
      'origins' => ['Allemagne' => 'Germany', /* … pays des 16 marques */],
      'products' => [
          'Lyre Calliope 4 cordes' => [            // clé = nom français du catalogue d'AppStory
              'name' => 'Calliope 4-string lyre',
              'summary' => '…', 'description' => '…',
              'highlights' => ['Strings' => '4, pentatonic tuning', /* … */],
              'specifications' => ['Number of strings' => '4', /* … */],
          ],
          // … 38 entrées, produits inactifs compris
      ],
  ];
  ```

  Clé = nom français (comme `AppStory::fiches()`) : choix par défaut, signalé à l'utilisateur ; une faute
  corrigée dans le nom français doit l'être aussi dans les deux fichiers (le test de complétude le signale).
  Origine traduite par table de pays (16 marques) plutôt que par produit. Produits « fiche sobre » (listes
  vides) : listes vides aussi (repli). Volume : ~950 champs par langue.
- **`AppStory`** : dans le `afterInstantiate()` existant, ajoute `new ProductTranslation('en'|'es')` remplie
  depuis ces fichiers (`addTranslation()`) ; une entrée absente → `\LogicException` (jamais de traduction
  silencieusement manquante). `NB_PRODUITS` inchangé. Les `alt` de galerie de démo restent en français (L5.1).
- **Qualité** : traduction rédigée par l'agent de développement, termes de lutherie vérifiés (chœurs → *courses*
  / *órdenes*, éclisses → *sides* / *aros*, table → *top* / *tapa*, touche → *fingerboard* / *diapasón*, diapason
  → *scale length* / *tiro*) ; noms de modèles inventés conservés (« Calliope », « Mélusine »), accents compris.
  Relecture humaine souhaitable plus tard (point à ajouter dans « À faire » par la session principale).
- **Tests indépendants des fixtures de dev** : les tests du lot 5 créent leurs produits et traductions par
  `ProductFactory` et une nouvelle `ProductTranslationFactory` (Foundry), jamais d'après le contenu d'`AppStory`.
  Seuls `AppStoryTest` (qui charge la story dans la base de test, comme aujourd'hui) et un test de complétude des
  deux fichiers lisent ces données. Rien ne dépend de `public/uploads/` ni de la base de dev.
- **Base de dev** : voir les traductions demande `doctrine:fixtures:load` → **nouveaux UUID** (liens et paniers
  périmés). La session principale **prévient l'utilisateur** avant de recharger (règle de « Décisions ») ; pas de
  commande de rattrapage non destructive (code de démo jetable ; choix par défaut, signalé à l'utilisateur).

### L5.8 — Recherche, tri, référencement

- Catalogue : **aucune recherche plein texte** aujourd'hui ; tri par type puis nouveauté, indépendant du nom :
  inchangé. `/maisons` : ordre des marques (non traduites) et des produits inchangé. Aucun tri par nom traduit
  n'est introduit.
- `hreflang`, `canonical`, `<html lang>` : mécanisme de D9 inchangé ; seule la fiche produit fournit ses slugs
  par langue (L5.3). Pas de sitemap.

### L5.9 — Sous-lots (un agent à la fois, PHPUnit lancé par un seul agent)

| Sous-lot | Contenu | Agent |
| --- | --- | --- |
| 5a | `ProductTranslation`, `ProductContent`, `Product::translations`/`localized()`/`getTranslation()`/`add`/`removeTranslation()` + `Callback` de doublon, contrainte `LabelValuePairs`, trait `LabelValuePairsTrait`, `ProductTranslationFactory` ; tests unitaires du repli | `dev-symfony` |
| 5b | Migration `product_translation`, `schema:validate` dev/test, `down`/`up` sur la base de test | `migrations` |
| 5c | Lecture : filtre `localized`, 5 templates, liens par slug traduit, `CatalogController::show()` (301 + `alternate_route_params`), `locale_url()` à 3 arguments, `CartService`/`OrderPlacer` (messages), `OrderItem` (snapshot dans la langue de la commande) | `dev-symfony` |
| 5d | Onglet « Traductions » d'EasyAdmin, `ProductTranslationType` | `admin-crud` |
| 5e | `fixtures/translations/products.{en,es}.php`, `AppStory` | `dev-symfony` |
| 5f | Tests (liste ci-dessous) | `testeur` |
| 5g | Lints (`lint:container`, `lint:twig`, `lint:yaml`, `lint:translations`), `schema:validate`, PHPUnit complet | `verificateur` |

Puis lot 6 (audit) : ajouter au périmètre la saisie admin des traductions (injection de `locale`, champs JSON),
l'échappement des textes traduits (jamais de `|raw`, `|nl2br` seulement après échappement automatique) et la
301 de slug. Recette navigateur après 5g (fiche, panier Live, checkout en `/en` et `/es`). Les fixtures de dev
ne sont rechargées qu'après avoir prévenu l'utilisateur.

### L5.10 — Tests à écrire

- **Unitaires** (`ProductContent`) : `fr` et langue inconnue → tout français ; traduction complète → tout traduit ;
  champ par champ (`summary` nul → fr, `description` nulle → fr, `origin` nulle → fr) ; listes vides → listes
  françaises, liste traduite non vide → remplace en bloc ; slug traduit ou repli ; `galleryAlts` vide hors `fr`.
  `ProductTranslation` : constructeur refuse `fr`, `de`, `''` ; `setName()` calcule le slug ; normalisation des
  paires et blancs → `null`. `LOCALES` = `enabled_locales` − `default_locale` (KernelTestCase).
- **Validation** : nom vide/1 caractère/151 refusés ; `summary` 201, `origin` 121 refusés ; 7 points forts, 21
  caractéristiques, libellé de 41/61 caractères refusés ; deux traductions `en` dans la collection refusées
  (`Callback`) ; doublon en base refusé (`UniqueEntity`) ; insertion SQL directe en double →
  `UniqueConstraintViolationException`. Non-régression : messages de validation de `Product` identiques.
- **Persistance** : cascade persist ; `removeTranslation()` supprime la ligne ; suppression SQL d'un produit
  supprime ses traductions (`ON DELETE CASCADE`).
- **N+1** (profileur `db` activé) : nombre de requêtes de `/en/instruments`, `/es/maisons`, `/en/` et
  `/en/panier` (3 lignes) **identique** avec 2 et 8 produits traduits ; fiche avec produits voisins : idem.
- **Pages** : `/en/instruments` affiche le nom anglais ; `/es/…` d'un produit traduit partiellement affiche nom
  espagnol + description française ; produit sans traduction → français dans les trois langues ; `fr` inchangé.
- **Slug / 301** : `/en/produit/{id}/{slug-fr}` → 301 vers le slug anglais ; slug anglais → 200 ;
  `/produit/{id}/{slug-en}` → 301 vers le slug français ; sans traduction, `/en/produit/{id}/{slug-fr}` → 200 ;
  liens du sélecteur et `<link rel="alternate">` de la fiche portent le slug de leur langue (aucun ne répond 301) ;
  `canonical` = URL courante.
- **Live** : `CartLive` en `en` affiche le nom anglais après une action (URL `/en/_components`) ; message
  d'indisponibilité du panier avec le nom traduit.
- **Snapshot** : commande passée en `en` → `OrderItem::productName` anglais ; en `es` sans traduction → français ;
  traduction modifiée après la commande → snapshot inchangé ; `productBrand` inchangé ; empreinte du panier
  identique avant/après modification d'une traduction ; email de confirmation `es` affiche le nom espagnol figé.
- **Admin** (`admin-crud`/`testeur`) : création d'une traduction `en` par le formulaire (CSRF) → persistée ;
  deux entrées `es` → 422 ; `locale=fr` ou `de` injectée → refusée ; changement de `locale` d'une entrée existante
  ignoré ; suppression d'une entrée → ligne supprimée ; 7 points forts → 422 ; ajustement de stock refusé →
  traductions non écrites (`rollBack`) ; tests admin existants verts ; libellés en français.
- **Données de démo** : les deux fichiers couvrent exactement les 38 noms du catalogue (ni manquant ni orphelin),
  toutes les marques ont une origine traduite, aucun nom vide, toutes les traductions chargées par `AppStory`
  passent le validateur ; `AppStory` crée 76 traductions.
- **Architecture** : `OrderItem` toujours `readOnly` ; aucun `float` introduit ; aucune jointure filtrée par
  `locale` sur `translations` dans `src/Repository/`.

### L5.11 — Alternatives écartées (lot 5)

- **Clé composite `(product_id, locale)`** : identifiant porté par une association, mal géré par les
  collections de formulaire d'EasyAdmin et par `orphanRemoval` lors d'un changement de langue ; contraire à la
  règle UUIDv7 d'ADR 0001. L'unicité est garantie par l'index unique.
- **`indexBy: 'locale'`** : lecture `get('en')` pratique, mais Doctrine 3.8 ne charge pas par lot une collection
  EAGER indexée (N+1 vérifié dans le code) et les clés du formulaire de collection deviendraient mixtes.
- **Jointure filtrée sur la locale dans les repositories** : collection partielle marquée initialisée (lecture
  d'une autre langue faussée dans la même requête, risque à l'édition) et incompatible avec `setMaxResults()` sur
  une jointure de collection.
- **Préchargement explicite par repository (hydratation en deux temps)** : correct, mais à appeler dans chaque
  chemin (catalogue, panier, Live, `find()`…) ; gardé comme **solution de repli** si le chargement EAGER par lot
  posait problème avec les UUID binaires (le test N+1 le révélerait).
- **Mémorisation de `ProductContent` dans `Product`** : gain négligeable, état caché à invalider.
- **Slug français dans toutes les langues** : plus simple (aucune 301 au changement de langue), mais contraire à
  D9 et à des URL lisibles dans la langue de la page ; le surcoût se limite au paramètre `routeParams` de
  `locale_url()`.
- **Fichiers de démo YAML** : lisibles, mais un format de plus à lire dans la story ; PHP suit `AppStory`.
- **Commande de rattrapage des traductions sur la base de dev** : évite de régénérer les UUID, mais code jetable
  et appariement fragile par nom ; écartée.
