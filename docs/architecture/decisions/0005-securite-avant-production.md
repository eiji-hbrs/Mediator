# 0005 — Sécurité « avant la production » : points d'audit reportés

- **Date :** 2026-12-10
- **Statut :** **proposée** (en attente des réponses de l'utilisateur aux questions Q1 à Q4)
- **Auteur :** agent `architecte`
- **Branche :** à créer par l'utilisateur depuis `main` (`e9916c5`), par exemple `feature/15-securite`
- **Complète :** [ADR 0001](0001-modele-de-donnees.md) (`User`), [ADR 0003](0003-commande-et-workflow-order-process.md)
  (transitions, verrou optimiste `#[ORM\Version]` sur `Order`), [ADR 0004](0004-design-mediator-et-fiche-produit-enrichie.md)
  (Stimulus démarré, aucun script inline, contact asynchrone)
- **Contrainte permanente :** aucune mise en ligne (VPS, registre d'images, exposition publique) sans permission
  explicite de l'utilisateur. Tout ce qui suit se teste en local, ports sur `127.0.0.1`.

## Contexte

Les audits des étapes 7, 10, 11, 13 et 14 ont laissé des points « avant la production » (`.claude/MEMORY.md`,
section « À faire »). L'utilisateur ouvre un chantier pour les traiter, avant deux chantiers déjà annoncés :
**Stripe en mode test** puis **traduction en/nl/es avec URL préfixées par la langue**. Ce plan ne doit rien bloquer
pour ces deux suites (CSP, routes, limiteurs, emails).

État réel vérifié dans le code le 2026-12-10 (branche `main`, `e9916c5`) :

| Point | Source | État constaté |
|---|---|---|
| CSP réelle (nonce importmap + `import 'app'`) | audit 13, audit 14 I6 | **À faire.** `docker/nginx/security-headers.conf` n'applique que `frame-ancestors`/`base-uri`/`object-src` ; la CSP stricte est en `Content-Security-Policy-Report-Only`, sans nonce. `templates/base.html.twig` appelle `importmap('app')` sans attribut. Plus aucun script ni gestionnaire inline dans `templates/` hors emails (le `confirm()` admin est déjà un contrôleur Stimulus, `confirm_controller.js`). EasyAdmin 5 et le `ImportMapRenderer` d'AssetMapper savent poser un nonce (`{% guard function csp_nonce %}`, attribut `nonce`). |
| Adresses email dans les logs SMTP | audit 10 B6 | **À faire.** `SendOrderConfirmationHandler` journalise `'exception' => $e` (le message d'une `TransportException` SMTP peut contenir l'adresse refusée) ; les journaux de Messenger (« Error thrown while handling message… ») et l'`ErrorDetailsStamp` du transport `failed` reprennent ce message. `SendContactMessageHandler` ne journalise que la classe : correct. |
| Messages de contact dans `messenger_messages` / `failed` | audit 14 I2 | **À faire.** `SendContactMessage` transporte nom, email, téléphone et message ; un message consommé est supprimé (ack Doctrine), mais un message en échec définitif reste dans `failed` sans limite de durée. La page contact dit « n'est conservé nulle part ailleurs » : inexact dans ce cas. |
| Utilisateur BDD distinct pour les migrations | audit 13 | **À faire.** `compose.preprod.yaml` : un seul `DATABASE_URL` (utilisateur `app`, `ALL` sur la base via `MARIADB_USER`) pour `php`, `worker` et `migrate`. Prérequis déjà remplis : `auto_setup=0` sur les transports Messenger, caches des limiteurs sur `cache.app` (fichiers), aucun DDL à l'exécution. |
| Images Docker par digest | audit 13 | **À faire.** Tags précis seulement (`php:8.5.13-fpm`, `nginx:1.28.3-alpine`, `mariadb:11.4.14`, `axllent/mailpit:v1.34.1`, `phpmyadmin:5.2.3`). |
| `read_only: true` en préprod | audit 13 | **À faire.** Non configuré (`docs/devops/vps-preprod.md` le signale). |
| Limiteur `checkout` | audit 12 I4, audit 13 | **À faire.** Seuls `registration`, `contact` et `login_throttling` existent. Une commande `pending_payment` n'expire pas (ADR 0003) : la création en rafale remplit `customer_order`. |
| `app:user:promote` + « garder au moins un admin » | audit 11 I4, audit 13 | **Partiel.** Aucune commande (`src/Command/` absent ; `vps-preprod.md` décrit un `INSERT` SQL à la main). `UserCrudController` interdit déjà de retirer **son propre** `ROLE_ADMIN` et désactive NEW/DELETE ; un admin peut encore rétrograder un autre admin (deux rétrogradations croisées simultanées peuvent laisser zéro admin). |
| Version de la commande dans le formulaire de transition | audit 11 I1 | **À faire.** `templates/admin/action/order_transition.html.twig` n'envoie que le jeton CSRF. Le verrou optimiste ne protège que la concurrence pendant la requête : un admin qui agit sur une page périmée (commande « payée » expédiée entre-temps par un autre) peut rembourser une commande expédiée sans l'avoir vue. |
| Routes `/admin/_ea_ui_kit` hors dev | audit 11 I3 | **Déjà fait par le bundle.** `EasyAdminBundle::isUiKitEnabled()` n'enregistre le contrôleur qu'avec `kernel.debug` (sauf paramètre `easyadmin.ui_kit.enabled`). En préprod `APP_DEBUG=0` : routes absentes. Reste un test de non-régression. |
| `allow_extra_fields` EasyAdmin | audit 11 | **À clore.** Les champs en trop sont ignorés, jamais mappés : pas d'affectation de masse. |
| Emails client expédition / annulation / remboursement | audit 11 | Fonctionnel, pas de sécurité : **reporté** (voir plus bas). |
| Vérification d'email à l'inscription | audit 7 B5 | **À faire** (choix Q1). `User` n'a pas de champ « vérifié » ; connexion automatique après inscription (décision étape 7). |
| Déconnexion en POST | audit 7 I1 | **À faire.** Route `app_logout` en GET ; `logout.enable_csrf: true` : le lien `logout_path()` porte un jeton (risque réel faible : déconnexion forcée), mais un GET à effet de bord reste une mauvaise pratique et le jeton apparaît dans l'historique et les journaux. |
| `/payer` en POST | audit 10 B2 | GET sans effet de bord aujourd'hui (redirection vers la page factice) : **rattaché à Stripe**. |
| `FAKE_PAYMENT_ENABLED=0` hors démo | audit 10 | **Déjà fait.** `docker/Dockerfile.prod` force `FAKE_PAYMENT_ENABLED=0` dans `.env` ; seul `compose.preprod.yaml` le remet à 1 (choix de l'utilisateur). Rien à coder ; à revoir à la mise en production. |
| `trusted_proxies` | audit 10 M3 | **Configuré** (`framework.yaml` `when@prod`, `TRUSTED_PROXIES` obligatoire dans `compose.preprod.yaml`). Reste la **recette HTTPS derrière un proxy TLS**, jamais faite. |
| Limiteur de contact contournable en IPv6 | audit 14 I3 | **À faire.** Clé = `getClientIp()` brute ; un client IPv6 dispose d'au moins un /64. Même faiblesse pour `registration` et `login_throttling`. |
| URL `googleusercontent` dans le zip Stitch versionné | audit 14 I5 | **Confirmé.** 82 occurrences dans `design/stitch/mediator-symfony.zip` (`README.md`, `config/catalog.yaml`, `tools/localize-images.php` de l'archive). Visibilité du dépôt GitHub non vérifiable ici (choix Q4). |
| CSRF par double cookie, recette HTTPS | audit 14 I7 | **À faire** avec la recette HTTPS (même besoin que M3). |
| `.claude/settings.local.json` dans `.gitignore` | rappel audit 13 | **À faire.** Fichier absent du dépôt et non ignoré (`git check-ignore` muet). |

## Décisions

Les décisions D1 à D14 sont proposées par l'agent `architecte`. Celles qui dépendent d'une question sont marquées.

### D1 — CSP à nonce émise par Symfony (NelmioSecurityBundle)

- Ajouter `nelmio/security-bundle` (dépendance de production) ; configurer **uniquement** son module CSP
  (`config/packages/nelmio_security.yaml`) — les autres en-têtes restent dans nginx, où ils couvrent aussi les
  fichiers statiques.
- Politique (réponses HTML de Symfony) :
  `default-src 'self'; script-src 'self' + nonce; style-src 'self' 'unsafe-inline'; style-src-attr 'unsafe-inline';
  img-src 'self' data:; font-src 'self' data:; connect-src 'self'; form-action 'self'; frame-ancestors 'self';
  base-uri 'self'; object-src 'none'`.
  - Pas de `'strict-dynamic'` : tous nos modules sont servis par `'self'` (AssetMapper, aucun CDN).
  - **Point d'attention styles :** EasyAdmin appelle `csp_nonce('style')` ; dès qu'un nonce figure dans
    `style-src`, les navigateurs ignorent `'unsafe-inline'`, y compris pour les attributs `style=""`.
    D'où `style-src-attr 'unsafe-inline'` explicite (EasyAdmin et Live Components écrivent des attributs `style`).
    À confirmer en recette navigateur ; durcir les styles est hors chantier.
- `templates/base.html.twig` : `importmap('app', {nonce: csp_nonce('script')})` — le nonce s'applique au
  `<script type="importmap">`, au module d'entrée inline et au polyfill (le `ImportMapRenderer` le propage).
  Ce point règle aussi l'I6 de l'audit 14.
- Back-office : rien à surcharger, les templates EasyAdmin 5 posent déjà `nonce="{{ csp_nonce(...) }}"` quand la
  fonction existe ; l'entrée AssetMapper `admin` passe par le même renderer (à vérifier en recette).
- Environnements : **dev** en `Report-Only` (la barre de débogage du profiler reçoit ses nonces via le
  `ContentSecurityPolicyHandler` de Symfony, mais on ne veut pas bloquer le débogage) ; **test** et **prod** selon Q2.
- nginx (`docker/nginx/security-headers.conf`) : retirer la ligne `Content-Security-Policy-Report-Only` ; garder la
  CSP minimale (`frame-ancestors 'self'; base-uri 'self'; object-src 'none'`) qui couvre les fichiers statiques. Deux
  en-têtes CSP sur une réponse HTML s'additionnent (le navigateur applique les deux) : la minimale ne contredit pas
  celle de Symfony.
- Rapport de violations : pas d'URL de rapport en production (évite un point d'entrée qui remplit les journaux) ;
  pendant la phase `Report-Only`, la console du navigateur suffit (recette locale).
- **Compatibilité Stripe (chantier suivant) :** il faudra ajouter `https://js.stripe.com` (script, frame),
  `https://api.stripe.com` (connect) et, si `/payer` devient un POST qui redirige vers Stripe Checkout,
  `https://checkout.stripe.com` dans `form-action` (Chrome applique `form-action` aux redirections qui suivent un
  envoi de formulaire). La configuration Nelmio par environnement le permet sans toucher aux templates.
- **Compatibilité traduction :** la CSP ne dépend pas des URL ; le préfixe `/{_locale}/_components` éventuel reste
  `'self'`.

### D2 — Masquage des adresses email dans les journaux (audit 10 B6)

- Processeur Monolog `App\Log\EmailMaskingProcessor` (attribut `#[AsMonologProcessor]`, tous canaux) : remplace
  dans le message et dans les chaînes du contexte toute adresse par `j***@d***.tld` ; remplace un `Throwable` du
  contexte par un tableau `{class, code, message masqué, file, line}` (la trace complète est perdue en prod :
  accepté, la classe et la ligne suffisent).
- `SendOrderConfirmationHandler` : garder `reference` (non personnelle), le processeur masque l'exception.
- Ne couvre pas l'`ErrorDetailsStamp` stocké dans `failed` : traité par la purge de D3.

### D3 — Purge du transport `failed` et formulation de la page contact (audit 14 I2)

- Nouvelle commande `app:messenger:purge-failed` (`src/Command/PurgeFailedMessagesCommand.php`) : supprime de
  `messenger_messages` les lignes `queue_name = 'failed'` plus anciennes que la durée de Q3 (paramètre
  `app.failed_messages_retention`, DBAL, une seule requête `DELETE` bornée). Option `--dry-run`.
- Planification par **Symfony Scheduler** (`symfony/scheduler`) : `RecurringMessage::every('1 day', ...)` vers un
  message `PurgeFailedMessages` traité par le **worker existant** (ajouter `scheduler_default` à la commande
  `messenger:consume` dans `compose.yaml` et `compose.preprod.yaml`). Pas de cron sur un hôte qui n'existe pas encore.
- Texte de `templates/contact/index.html.twig` (et mentions légales si elles en parlent) : « transmis par email ;
  en cas d'échec d'envoi, conservé au plus N jours pour une nouvelle tentative, puis supprimé ».

### D4 — Clé de limitation par client et limiteur global de contact (audit 14 I3)

- Service `App\Security\ClientRateLimitKey::fromRequest(Request): string` : IPv4 telle quelle, IPv6 tronquée au
  **/64** (`inet_pton` + masque), `'inconnue'` si absente. Utilisé par `ContactController`, `RegistrationController`
  et le nouveau limiteur `checkout` (si clé IP).
- Limiteur global `contact_global` (`fixed_window`, **50 messages par heure** pour tout le site, clé constante),
  consommé après le limiteur par IP : borne le remplissage de la boîte `CONTACT_RECIPIENT` par un attaquant
  disposant de nombreuses adresses.
- `login_throttling` : brancher le même calcul de clé via un `limiter` personnalisé
  (`security.firewalls.main.login_throttling.limiter`) qui reprend le couple IP /64 + identifiant. Facultatif si le
  coût dépasse le gain ; à décider par `dev-symfony` après lecture de `DefaultLoginRateLimiter`.

### D5 — Limiteur de création de commande (`checkout`)

- `framework.rate_limiter.checkout` : `sliding_window`, **10 commandes créées par heure et par utilisateur**
  (clé = UUID de l'utilisateur ; le checkout exige un compte, ADR 0001 Q7), cache `cache.checkout_limiter`.
- Consommé dans `CheckoutController` **après** validation du formulaire et **avant** `OrderPlacer`, comme
  l'inscription ; refus = réponse 429 + message de formulaire.
- Pas de limiteur sur la page de paiement ni sur la future route webhook Stripe (le webhook est authentifié par
  signature ; le limiter bloquerait Stripe).

### D6 — Administrateurs : commande de promotion et « au moins un admin » (audit 11 I4)

- Commandes `app:user:promote <email>` et `app:user:demote <email>` (`src/Command/`), sans option de mot de passe :
  le compte est créé par l'inscription publique puis promu. Remplace l'`INSERT` SQL de `vps-preprod.md`.
- `UserRepository::countAdmins()` (DQL `roles LIKE '%"ROLE_ADMIN"%'`, JSON MariaDB) et règle commune
  `App\Service\AdminRoleGuard::assertCanDemote(User)` : refuse la rétrogradation du dernier administrateur,
  appelée par `app:user:demote` et par `UserCrudController` (en plus de la règle actuelle sur soi-même).
- Concurrence : la vérification se fait dans la transaction avec `SELECT … FOR UPDATE` sur les lignes admin
  (`PESSIMISTIC_WRITE`) pour fermer le cas des rétrogradations croisées. Pas de migration.

### D7 — Version attendue dans les transitions admin (audit 11 I1)

- Le formulaire `order_transition.html.twig` ajoute `<input type="hidden" name="version" value="{{ entity.instance.version }}">`.
- `OrderTransitionController` lit `version` (entier positif, sinon flash d'erreur) et la passe à
  `OrderAdminTransitioner::appliquer($order, $transition, $expectedVersion)`.
- Les messages `ShipOrder`, `CancelOrder`, `RefundOrder` gagnent `public int $expectedVersion` ; chaque handler
  appelle `EntityManager::lock($order, LockMode::OPTIMISTIC, $message->expectedVersion)` avant `apply()`.
  L'`OptimisticLockException` est déjà traduite par `OrderAdminTransitioner::traduire()` (« modifiée entre-temps »).
- Le workflow reste le seul à écrire le statut ; aucune autre modification de `Order`.

### D8 — Déconnexion en POST (audit 7 I1)

- `SecurityController::logout` : `methods: ['POST']`. Les deux liens de `templates/_partials/header.html.twig`
  deviennent un petit formulaire POST avec `<input type="hidden" name="_csrf_token" value="{{ csrf_token('logout') }}">`
  (le jeton `logout` est déjà « stateless » : le contrôleur Stimulus `csrf_protection` le gère).
- Le menu EasyAdmin (« Déconnexion » de l'en-tête admin) : vérifier qu'EasyAdmin 5 envoie un POST ; sinon
  surcharger l'élément de menu utilisateur dans `DashboardController::configureUserMenu()`.
- Traduction : le formulaire utilise `logout_path()`, qui suivra le préfixe de langue.

### D9 — Vérification d'email (audit 7 B5) — **selon Q1**

Option recommandée (Q1-a) : vérification **obligatoire pour commander**, pas pour se connecter.

- `symfonycasts/verify-email-bundle` (URL signée, expirante, liée à l'id **et** à l'email, sans table de jetons).
- `User::isVerified` (`bool`, colonne `is_verified TINYINT(1) NOT NULL DEFAULT 0`). **Migration** : comptes
  existants passés à 1 (décision : ils ont déjà commandé en démo) ; `UserFactory` / `AppStory` : vérifiés.
- Inscription : connexion automatique conservée, email de vérification envoyé en **asynchrone**
  (`SendEmailVerification` routé vers `async`, message ne contenant que l'id utilisateur — pas d'email en clair dans
  `messenger_messages`).
- `CheckoutController` (et `PaymentController` par prudence) : si non vérifié, redirection vers une page « vérifiez
  votre adresse » avec bouton « renvoyer » (POST + CSRF, limiteur `verification_resend` 3/heure/utilisateur).
- Route `/verifier-email` (GET, accès anonyme possible : la signature fait foi) ; validité 24 h.
- Si un admin ou une commande change l'email (impossible aujourd'hui), la signature tombe : comportement voulu.

### D10 — Utilisateur BDD distinct pour les migrations

- Préprod uniquement : `MARIADB_USER` devient l'utilisateur **migrateur** (`DB_MIGRATOR_USER`, droits complets sur la
  base, créé par l'image) ; un script `docker/mariadb/preprod-initdb.d/01-runtime-user.sh` (monté seulement par
  `compose.preprod.yaml`) crée l'utilisateur **d'exécution** `DB_USER` avec `SELECT, INSERT, UPDATE, DELETE` sur la
  base.
- `compose.preprod.yaml` : deux ancres d'environnement (`DATABASE_URL` runtime pour `php`/`worker`,
  `DATABASE_URL` migrateur pour `migrate` seul) ; nouvelles variables obligatoires dans `.env.preprod.dist`.
- Volume déjà initialisé (préprod future, pas encore créée) : procédure manuelle documentée (`CREATE USER` /
  `GRANT`), idempotente.
- Dev et CI inchangés (un seul utilisateur, plus simple ; la CI teste les migrations avec root).

### D11 — Images Docker épinglées par digest

- `docker/Dockerfile.prod` et `compose.preprod.yaml` : `image:tag@sha256:<digest>` (tag conservé pour la lisibilité).
  Digest obtenu par `docker buildx imagetools inspect` (lecture du registre, aucun envoi).
- `compose.yaml` et `docker/php/Dockerfile` (dev) : idem, pour la reproductibilité de la CI.
- Mise à jour : documentée dans `docs/devops/docker-setup.md` (commande + rappel de relancer la CI). Pas de
  Renovate/Dependabot dans ce chantier.

### D12 — `read_only: true` sur les conteneurs de préprod

- `nginx`, `php`, `worker`, `migrate` en `read_only: true` ; `database` et `mailer` exclus (données, gain faible).
- Écritures à prévoir (à confirmer par `devops` en démarrant la stack localement) : `tmpfs` sur `/tmp` ;
  pour PHP, `var/cache/prod/pools` (caches des limiteurs) et le dossier des sessions → volume nommé `php_var`
  ou `tmpfs` (une session perdue au redémarrage est acceptée ; un limiteur remis à zéro aussi) ; volumes `uploads`
  et `media` déjà en place ; pour nginx `/var/cache/nginx` et `/var/run` en `tmpfs`.
- Le cache du conteneur Symfony reste préchauffé dans l'image (`cache:warmup` au build) ; vérifier qu'aucune
  écriture n'y a lieu au premier hit (sinon ajouter le sous-dossier concerné).

### D13 — Recette HTTPS locale (audit 10 M3, audit 14 I7)

- Fichier `compose.tls-local.yaml` (surcouche de `compose.preprod.yaml`) : Caddy épinglé par digest, `tls internal`,
  publié sur `127.0.0.1:8443`, devant le nginx de préprod ; `TRUSTED_PROXIES` = IP fixe de Caddy dans le réseau
  172.30.0.0/24 pour cette surcouche. **Aucune exposition** : boucle locale, certificat de la CA interne de Caddy.
- Checklist : cookie `__Host-` du double cookie CSRF, `Secure` sur la session, `Origin` accepté par le
  `SameOriginCsrfTokenManager` (scheme/hôte vus par Symfony = HTTPS), HSTS envoyé, IP client correcte dans les
  limiteurs, CSP bloquante sans violation (site + back-office + paiement factice + panier Live).

### D14 — Petits points

- `.gitignore` : ajouter `/.claude/settings.local.json`.
- UI kit EasyAdmin : aucun changement de configuration ; test de non-régression (D15).
- `allow_extra_fields` : clos sans changement (aucun champ non mappé n'est écrit) ; mention dans l'audit final.
- Zip Stitch (I5) : selon Q4.

## Lots ordonnés

Un seul agent à la fois écrit ou lance PHPUnit. Chaque lot de code se termine par `testeur` puis passe au suivant ;
`verificateur` passe à la fin de chaque lot (règle du projet).

| Lot | Contenu | Agents |
|---|---|---|
| **1. Durcissements applicatifs sans schéma** | D8 déconnexion POST ; D7 version dans les transitions ; D6 commandes promote/demote + garde « au moins un admin » ; D4 clé /64 + limiteur global contact ; D5 limiteur checkout ; D14 `.gitignore` | `dev-symfony` → `testeur` → `verificateur` |
| **2. CSP à nonce** | D1 (Nelmio, `base.html.twig`, nginx), d'abord en `Report-Only` partout, recette navigateur, puis bascule selon Q2 | `dev-symfony` (config + templates) → `devops` (nginx) → `testeur` → recette navigateur par l'utilisateur → `verificateur` |
| **3. Données personnelles en file et journaux** | D2 processeur Monolog ; D3 commande + Scheduler + texte contact ; worker `scheduler_default` | `dev-symfony` → `devops` (commande du worker dans les deux compose) → `testeur` → `verificateur` |
| **4. Vérification d'email** (si Q1 ≠ c) | D9 : bundle, entité, page, garde checkout, email async | `dev-symfony` → `migrations` → `testeur` → `verificateur` |
| **5. Préprod durcie (local)** | D10 utilisateur BDD ; D11 digests ; D12 `read_only` ; Q4 zip Stitch | `devops` → `verificateur` |
| **6. Recette HTTPS locale** | D13 : surcouche Caddy, checklist, CSP bloquante vérifiée en HTTPS | `devops` → recette navigateur par l'utilisateur |
| **7. Clôture** | Audit `auditeur-securite` (tout le chantier) ; corrections éventuelles ; documentation (`vps-preprod.md` : utilisateurs BDD, `app:user:promote`, `read_only`, CSP ; `docker-setup.md` : digests, scheduler ; `overview.md`) ; `/code-review` | `auditeur-securite` → `dev-symfony`/`devops` si besoin → `redacteur-docs` → `verificateur` |

Ordre justifié : le lot 1 est sans risque et sans schéma ; la CSP (lot 2) est le point le plus visible et demande
une recette navigateur tôt ; la vérification d'email (lot 4) dépend de Q1 et porte la seule migration ; les lots 5–6
ne touchent que l'infrastructure locale et valident tout le reste en conditions HTTPS.

## Tests à écrire (`testeur`)

- **Lot 1**
  - `SecurityTest` : `GET /deconnexion` → 405 ; `POST` avec jeton → déconnecté et redirigé vers `app_home` ; sans
    jeton → refus.
  - `Admin/OrderTransitionVersionTest` : version périmée → flash « modifiée entre-temps », statut inchangé ;
    version juste → transition appliquée ; version absente ou non numérique → refus sans transition.
  - Handlers `Ship/Cancel/RefundOrderHandler` : `OptimisticLockException` si version différente.
  - `Command/UserPromoteCommandTest` / `UserDemoteCommandTest` : email inconnu (code ≠ 0), promotion idempotente,
    rétrogradation refusée pour le dernier admin, acceptée s'il en reste un autre.
  - `Admin/UserCrudDernierAdminTest` : avec deux admins, A peut rétrograder B ; le dernier admin restant ne peut
    être rétrogradé ni par lui-même ni par la commande.
  - `Security/ClientRateLimitKeyTest` (unitaire) : IPv4, deux IPv6 du même /64 → même clé, /64 différents →
    clés différentes, IPv4 mappée en IPv6, absence d'IP.
  - `ContactControllerTest` : limiteur global atteint → 429 ; deux IPv6 du même /64 partagent le quota.
  - `CheckoutLimiteTest` : 11ᵉ commande dans l'heure → 429, aucune commande créée ; formulaire invalide ne consomme
    pas.
- **Lot 2**
  - `Controller/CspTest` : réponse HTML publique et page `/admin` → en-tête CSP (`Content-Security-Policy` ou
    `-Report-Only` selon l'env) contenant `script-src 'self' 'nonce-…'` ; le même nonce figure sur
    `<script type="importmap">` et sur le module d'entrée ; aucun `<script>` sans nonce dans le HTML (site et
    EasyAdmin) ; nonce différent d'une requête à l'autre.
  - `Architecture` : `security-headers.conf` ne contient plus de `Report-Only` ; aucun `on[a-z]+="` ni `<script>`
    sans nonce dans `templates/` (hors `templates/email/`).
- **Lot 3**
  - `Log/EmailMaskingProcessorTest` : adresse dans le message, dans le contexte, dans le message d'une exception ;
    rien d'autre n'est altéré.
  - `Command/PurgeFailedMessagesCommandTest` (base de test, table réelle) : supprime les lignes `failed` trop
    anciennes, garde les récentes et toutes celles de `async` ; `--dry-run` ne supprime rien.
  - Schedule : le planificateur expose bien la tâche quotidienne.
- **Lot 4**
  - Inscription → message `SendEmailVerification` en file (id seul) ; lien signé valide → vérifié ; lien expiré,
    altéré ou d'un autre utilisateur → refus ; checkout non vérifié → redirection, vérifié → OK ; renvoi limité.
  - Migration : comptes existants vérifiés (test de persistance sur la colonne).
- **Non-régression transversale**
  - `Admin/UiKitHorsDebugTest` : noyau démarré avec `debug: false` → routes `admin_ea_ui_kit_*` absentes.

## Alternatives écartées

- **CSP posée par nginx avec nonce (`sub_filter` + `$request_id`)** : le nonce doit être connu du rendu Twig ; une
  réécriture du HTML par nginx est fragile (compression, réponses Live) et casse l'invariant « une seule source ».
- **CSP maison (listener + extension Twig)** : refaire Nelmio ; EasyAdmin attend précisément la fonction `csp_nonce`.
- **Hashes au lieu de nonces** : l'importmap change à chaque modification d'asset ; maintenance des empreintes
  impossible.
- **`'unsafe-inline'` sur `script-src`** : annule l'intérêt de la CSP.
- **Chiffrer le contenu des messages Messenger** (sérialiseur avec libsodium) pour D3 : complexité et gestion de clé
  disproportionnées pour un formulaire de contact ; la purge bornée suffit.
- **Contact en synchrone** : contraire à la décision de l'ADR 0004 (le visiteur n'attend pas le SMTP).
- **Cron sur l'hôte pour la purge** : pas d'hôte aujourd'hui ; le worker existe déjà.
- **Désactiver les journaux SMTP** : on perdrait le diagnostic d'échec d'envoi ; le masquage garde l'information utile.
- **Limiteur de checkout par IP** : un utilisateur connecté est mieux identifié par son compte ; l'IP pénaliserait
  un NAT partagé.
- **Expiration automatique des `pending_payment`** (autre réponse au remplissage) : change le workflow (ADR 0003) ;
  à rediscuter avec Stripe (sessions Checkout expirantes).
- **Version de la commande transportée par le jeton CSRF** : mélange deux rôles ; un champ explicite et un
  verrou Doctrine sont plus lisibles.
- **Créer un admin par commande avec mot de passe en argument** : le mot de passe finirait dans l'historique du
  shell ; la promotion d'un compte inscrit l'évite.
- **Vérification d'email maison (UriSigner)** : faisable, mais le bundle lie la signature à l'email et à l'id et
  gère l'expiration ; moins de code à auditer.
- **Utilisateur BDD distinct aussi en dev/CI** : complexifie l'outillage local sans gain de sécurité.
- **`read_only` sur MariaDB** : nombreux chemins d'écriture, gain faible derrière un réseau interne.

## Conséquences

- Une dépendance de production (`nelmio/security-bundle`), une de plus si Q1-a (`symfonycasts/verify-email-bundle`)
  et `symfony/scheduler`. À valider par l'utilisateur au moment du `composer require` (lot concerné).
- Une seule migration (lot 4, `user.is_verified`). Aucun impact sur le workflow `order_process`, le snapshot
  `OrderItem`, les montants en centimes, les UUIDv7 ou `PaymentGatewayInterface`. Les messages de transition admin
  changent de forme (ajout de `expectedVersion`) : vider la file n'est pas nécessaire (ils sont synchrones).
- Le worker consomme un second transport (`scheduler_default`) : redémarrer `worker` après le lot 3.
- `vps-preprod.md` change notablement (utilisateurs BDD, commande de promotion, `read_only`, CSP bloquante).
- **Traduction (chantier ultérieur)** : ne rien coder de dépendant du chemin ; les nouvelles protections passent
  par `#[IsGranted]` et des services, pas par de nouvelles règles `access_control` à motif `^/…` (qui devront de
  toute façon être revues pour le préfixe de langue). Les textes ajoutés (page de vérification, messages de
  limiteur, flash) restent en français, en dur comme le reste du site, et seront extraits avec le reste.
- **Stripe (chantier suivant)** : D1 prévoit l'ouverture de la CSP ; D5 n'est pas appliqué au webhook ; B2 (`/payer`
  en POST) et I2 de l'audit 11 (`refund` qui appelle la passerelle) y sont rattachés.

## Points reportés ou rattachés

| Point | Rattachement | Raison |
|---|---|---|
| Audit 10 B2 — `/payer` en POST | **Stripe** | Aujourd'hui sans effet de bord ; deviendra un POST quand `start()` créera une session Stripe (et nécessitera `form-action` Stripe dans la CSP). |
| Audit 11 I2 — `refund` appelle la passerelle | **Stripe** | Dépend de l'API de remboursement. |
| Emails client expédition / annulation / remboursement | **Après Stripe**, avant ou avec la traduction | Fonctionnel ; l'email de remboursement dépend du résultat Stripe, et les gabarits seront à traduire. Prévoir alors des messages ne contenant que l'id de commande (comme `SendOrderConfirmation`). |
| `FAKE_PAYMENT_ENABLED=0` hors démo | **Mise en production** | Déjà forcé par l'image ; seule la préprod le réactive (choix de l'utilisateur). |
| Préprod réelle sur VPS (checklist `vps-preprod.md`) | **Permission explicite de l'utilisateur** | Consigne : aucune mise en ligne sans accord ; D13 couvre la recette HTTPS en local. |
| Durcissement `style-src` (retrait de `'unsafe-inline'`) | Plus tard | EasyAdmin et Live écrivent des attributs `style` ; gain faible face au risque de régression visuelle. |
| Expiration des commandes `pending_payment` | **Stripe** | Sessions Checkout expirantes ; touche le workflow (ADR 0003). |

## Questions soumises à l'utilisateur

**Q1 — Vérification d'email à l'inscription**
- a) Obligatoire **pour commander** ; connexion automatique conservée ; comptes existants considérés vérifiés.
  **Recommandé** : protège le parcours d'achat sans gêner la découverte du site.
- b) Obligatoire **avant toute connexion** (plus de connexion automatique) : plus strict, contredit la décision de
  l'étape 7.
- c) Reporter (pas de lot 4) : la démo n'envoie de toute façon que vers Mailpit.

**Q2 — Mode de la CSP**
- a) `Report-Only` pendant la recette navigateur du lot 2, puis **bloquante** en test et prod dans le même chantier
  (dev reste en `Report-Only`). **Recommandé.**
- b) Bloquante dès le lot 2 : plus rapide, mais une régression (EasyAdmin, Live) se verrait comme une panne.
- c) `Report-Only` seulement jusqu'à la mise en production.

**Q3 — Conservation des messages en échec (`failed`)**
- a) **7 jours**, purge quotidienne par le Scheduler. **Recommandé** : laisse le temps de rejouer un SMTP en panne.
- b) 30 jours.
- c) Pas de conservation pour le contact (transport dédié sans `failure_transport` : un message de contact qui
  échoue 4 fois est perdu), 7 jours pour les confirmations de commande.

**Q4 — Archive Stitch contenant 82 URL `googleusercontent` (audit 14 I5)**
- a) **Remplacer l'archive** par une version dont les URL sont neutralisées (`README.md`, `config/catalog.yaml`,
  `tools/localize-images.php` de l'archive) ; l'historique Git garde l'ancienne. **Recommandé** si le dépôt est ou
  deviendra public.
- b) Retirer l'archive du suivi (garder une copie hors dépôt) ; l'historique la garde aussi.
- c) Ne rien faire (dépôt privé, URL sans donnée personnelle).
  Une réécriture de l'historique (`git filter-repo`) n'est pas proposée : elle impose un `push --force` que seul
  l'utilisateur peut décider.
