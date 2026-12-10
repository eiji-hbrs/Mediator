# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-10 11:55** — Branche `feature/13-ci-preprod` (créée depuis `ea8934a` = contenu de la PR #11), changements non committés. Étape 13 faite : CI GitHub Actions + préprod générique durcie + documentation, audit `auditeur-securite` corrigé, `verificateur` OK (323 tests). Fiche `2026-12-10_11-55`.
  - `origin/main` = `e0f0c47` (PR #11 : étape 12). Étapes 1 à 12 fusionnées ; le `main` local de l'utilisateur était encore à `84c7719`.
  - Ensuite : commit, push (premier passage réel de la CI à surveiller), `/code-review`, PR. **Aucune mise en ligne sans permission explicite** ; pas encore de VPS.
- **2026-12-10 11:13** — Branche `feature/12-qualite` (partie de `84c7719`), changements non committés. Étape 12 terminée : audit complet + corrections + tests (fiche `2026-12-10_10-19`), documentation (fiche `2026-12-10_10-25`), corrections du `/code-review` (fiche `2026-12-10_11-13`) ; `verificateur` OK, 323 tests.
  - `main` = `84c7719` (PR #10 : étape 11). Étapes 1 à 11 fusionnées.
  - Ensuite : committer et fusionner l'étape 12, puis étape 13 (CI + préprod). Ne rien lancer sans demande explicite de l'utilisateur.
  - Si `vendor/` manque (nouveau clone) : `composer install` dans le conteneur, migrations, fixtures, `docker compose restart worker`.
- **2026-12-09 15:21** — Branche `feature/11-back-office` (partie de `cb9f34d`), changements non committés. Étape 11 terminée, auditée, corrigée et vérifiée OK.
  - Étape 11 : EasyAdmin 5 sur `/admin` (Dashboard, CRUD Product/User/Order), transitions admin `ship`/`cancel`/`refund` (POST + CSRF, `OrderAdminTransitioner` → messages `ShipOrder`/`CancelOrder`/`RefundOrder` sur `command.bus`), namer Vich `UniqidNamer`, audit B1–B4 corrigé. PHPUnit : 256 tests, 0 notice. Fiche `2026-12-09_15-21`.
  - Démo : `admin@example.test` / `client@example.test`, mot de passe `password` (dev/test uniquement).
  - Incident : `.claude/MEMORY.md` retrouvé écrasé à 14:30 par une version du 2026-12-03 reformatée (échappements `\_`) ; restauré depuis le commit, copie de la version écrasée dans le scratchpad de la session.
  - Ensuite : committer et fusionner, puis étape 12 (qualité, sécurité, documentation). Ne rien lancer sans demande explicite de l'utilisateur.

## À faire

- [x] Créer la stack Docker de dev — agent `devops` (2026-12-01)
- [x] Corriger la note WSL de `CLAUDE.md` §3 (`--cd '~/TP-mediator'`) (2026-12-01)
- [ ] Ne pas committer `.claude/settings.local.json` ni le fichier parasite `nul` à la racine
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-12-01)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, `ux-twig-component`, `ux-live-component`, `workflow`, fixtures + Foundry) — agent `dev-symfony` (2026-12-03)
- [x] Pousser `feature/03-DevOps-Install-Docker`, la fusionner dans `main` (étapes 1 à 3) et retirer `assets/vendor/` du suivi (2026-12-03)
- [x] Étape 4 : modèle de données (ADR 0001, entités, migration initiale) — `architecte`, `dev-symfony`, `migrations`, `verificateur` OK (2026-12-03)
- [x] Étape 5 : données de démo (factories, `AppStory`, images, premier test) — `testeur`, `verificateur` OK (2026-12-03)
- [x] Étape 6 : catalogue public + marque et sous-type (ADR 0002) d'après `Projet  Mediator (TI Mika).txt` — `dev-symfony`, `architecte`, `migrations`, `testeur`, `verificateur` OK (2026-12-03)
- [x] Copier la marque dans le snapshot `OrderItem` ? — oui, `productBrand` (ADR 0003 D4, 2026-12-08)
- [x] Rendre la base de test reproductible : script d'init MariaDB (`docker/mariadb/`) qui crée `app_test` et donne les droits à `app` — agent `devops` (2026-12-08)
- [x] Étape 7 : authentification + audit `auditeur-securite` + corrections M1/B3/I4/I5 — `verificateur` OK (2026-12-08)
- [ ] Audit étape 7, reporté : B5 vérification d'email, I1 déconnexion en POST (plus tard) — B2, B4 corrigés et B6 fait (2026-12-10)
- [x] Préprod (audit étape 7, traité 2026-12-10 ; test HTTPS réel à faire sur le VPS) : cookies `secure`/`samesite`, `trusted_proxies`/`trusted_hosts`, `APP_SECRET` propre, en-têtes nginx (HSTS, CSP…)
- [x] Remplacer le test `/admin` (règle `access_map`) par un vrai test 403/200 quand EasyAdmin sera installé ; `#[IsGranted('ROLE_ADMIN')]` sur le Dashboard (2026-12-09, `AccesAdminTest`)
- [x] Étape 8 : panier de session + composants Live — `dev-symfony`, `testeur`, `verificateur` OK (2026-12-08)
- [ ] Valider le panier dans un vrai navigateur (saisie `data-model` des quantités, compteur d'en-tête) — non couvert par PHPUnit
- [x] Étape 9 : commande + workflow `order_process` + voter (pas d'IDOR) — `architecte`, `dev-symfony`, `migrations`, `testeur`, `verificateur` OK (2026-12-08)
- [x] Tests à écrire (`testeur`) : total de `Order`, snapshot `OrderItem`, `addItem()` refusé hors `cart`, enum ↔ places du workflow, seul le workflow appelle `setWorkflowMarking()` (2026-12-08)
- [x] Étape 10 : paiement factice + audit (H1, M1, M2, B1, B4 corrigés) — `dev-symfony`, `testeur`, `auditeur-securite`, `verificateur` OK (2026-12-09)
- [ ] Audit étape 10, reporté : M3 `trusted_proxies` + tester le checkout en HTTPS (CSRF stateless) ; B2 `/payer` en POST quand Stripe arrive ; (B3 corrigé 2026-12-10) ; B6 pas d'adresse email dans les logs SMTP ; `FAKE_PAYMENT_ENABLED=0` en préprod/prod
- [x] Email asynchrone avec retry + conteneur `worker` ; ports de dev sur `127.0.0.1` (B6 audit 7, B5 audit 10) — `dev-symfony`, `migrations`, `devops`, `verificateur` OK (2026-12-09)
- [x] Documenter le worker, les ports 127.0.0.1 et `PMA_PORT` dans `docs/devops/docker-setup.md` — agent `redacteur-docs` (2026-12-10)
- [x] Ajouter `/nul` au `.gitignore` (fichier parasite créé par `curl -o /dev/null` lancé depuis Git Bash) (2026-12-09)
- [x] Étape 11 : back-office EasyAdmin + transitions admin + audit (B1 dimensions d'image, B2 plafonds prix/stock et prix saisi en entier, B3 nginx uploads images seules + `nosniff`, B4 tests d'injection) — `admin-crud`, `dev-symfony`, `testeur`, `auditeur-securite`, `devops`, `verificateur` OK (2026-12-09)
- [ ] Audit étape 11, reporté : I1 version de la commande dans le formulaire de transition ; I2 `refund` devra appeler la passerelle (Stripe) ; I3 routes `/admin/_ea_ui_kit` hors dev ; I4 garder au moins un admin ; (I5 corrigé 2026-12-10) ; `confirm()` inline à passer en Stimulus avant une CSP stricte ; emails client pour expédition/annulation/remboursement ; EasyAdmin ignore (sans erreur) les champs en trop (`allow_extra_fields`)
- [x] Préprod (traité 2026-12-10, `docker/nginx/security-headers.conf`) : répéter les en-têtes de sécurité nginx dans les locations `/uploads/products/` (règle d'héritage `add_header`) ; après une édition de `docker/nginx/default.conf`, `docker compose up -d --force-recreate nginx` (le bind mount d'un fichier ne suit pas un remplacement d'inode)
- [x] Test d'unicité de l'email en base (contrainte BDD, casse comprise) (2026-12-10, `UserRegistrationDoublonTest`)
- [x] Étape 12, audit complet (M1 stock admin, B1 limite d'inscription, B2 plafond de commande, B3 cookies de session) + corrections + tests — `auditeur-securite`, `dev-symfony`, `testeur`, `verificateur` OK (2026-12-10)
- [x] Audit étape 12, pour l'étape 13 (traité 2026-12-10) : I1 compose de préprod (`APP_ENV=prod`, `/_profiler` en 404, pas de phpMyAdmin/Mailpit publiés) ; I2 épingler les images Docker ; I5 vérifier `cache:clear --env=prod --no-dev` et ne jamais charger `AppStory` en préprod ; décider `FAKE_PAYMENT_ENABLED` en préprod (utilisateur) ; I4 éventuel rate limiter `checkout`
- [ ] Vérifier dans un vrai navigateur la garde d'en-têtes des LiveActions (désactivée par le bundle en environnement de test) et le cookie de session `SameSite=Lax; HttpOnly`
- [x] Étape 12 : documentation (`overview.md`, `docker-setup.md`, `database-schema.md`, section « Documentation » du README) — agent `redacteur-docs` (2026-12-10)
- [x] Écarts relevés par `redacteur-docs` : `CLAUDE.md` (six services, chemin WSL `/home/usawa/Mediator`, §1, §9) et `composer.json` `"php": ">=8.5"` — `verificateur` OK (2026-12-10)
- [x] Mettre à jour `docs/architecture/database-schema.md` (§4.3 `shipping_in_cents`, §4.4 `product_brand`) et ajouter le graphe du workflow — agent `redacteur-docs` (2026-12-10)
- [ ] Ajouter `.claude/settings.local.json` à `.gitignore` (à valider ; rappelé par l'audit de l'étape 13)
- [ ] Préprod réelle (quand l'utilisateur aura un VPS et donnera son accord) : suivre `docs/devops/vps-preprod.md` ; checklist : audit, checkout en HTTPS à travers le proxy TLS (audit 10 M3), limiteurs depuis deux IP, authentification basique au proxy ; vérifier SHA des actions, `mariadb-dump` dans l'image, `run --rm migrate` sans `--profile`
- [ ] Audit étape 13, reporté (avant la production) : CSP réelle (nonce importmap, `confirm()` en Stimulus), adresses email dans les logs SMTP et le transport `failed` (audit 10 B6), utilisateur BDD distinct pour les migrations, images par digest, `read_only: true`, limiteur `checkout` si la préprod n'est pas protégée, commande `app:user:promote` + « garder au moins un admin »
- [x] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs` (2026-12-10)
- [x] Mettre en place la CI GitHub Actions (2026-12-10, `.github/workflows/ci.yaml`) — premier passage réel vert sur `a575450` (run 48531452629 : jobs tests et image de préprod OK)
- [ ] Plus tard (après l'étape 13) : système de notes / avis sur les instruments — demandé par l'utilisateur le 2026-12-10, absent du cahier des charges. Choix à trancher avant de commencer : qui peut noter (client connecté ou acheteur ayant payé), étoiles 1–5 seules ou avec commentaire, modération (publication immédiate ou validation admin), affichage (moyenne sur la fiche, catalogue, tri). Enchaînement : `architecte` (entité + ADR) → `dev-symfony` → `migrations` → `testeur` → `auditeur-securite` → `verificateur`.

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27). — Mise à jour 2026-12-10 : `composer.json` exige `"php": ">=8.5"` ; Composer se lance **toujours dans le conteneur `php`** (un `composer install` dans WSL en PHP 8.4 échoue) — choix de l'utilisateur après `/code-review`.
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **instruments à corde pincée** — lyre, ukulélé, luth, guitare (classique, électrique, basse), harpe (source : `README.md`, commit `e512d7b`).
- Public cible : passionnés de musique et connaisseurs (source : `README.md`).
- Nom du site : **Mediator** (nom final, choix de l'utilisateur, 2026-12-08) — remplace « Maison Cordes Pincées » écrit en dur dans `base.html.twig` ; à exposer en globale Twig `site_name`.
- Langues de la future traduction : anglais, néerlandais, espagnol (source : `README.md`).
- Marque et sous-type (ADR 0002) : `Product::brand` texte `VARCHAR(80)` non nul (casse conservée, pas d'entité `Brand`) ; enum `InstrumentType` (16 cas, `family()`, un cas unique par famille de guitare), colonne `instrument_type` non nulle ; `instrument_family` conservée, écrite par `setInstrumentType()`, cohérence par `Assert\Callback` ; marques réelles, modèles inventés (2026-12-03). Noms de modèles actuels d'`AppStory` (« Aurore », « Mélusine »…) validés et conservés par l'utilisateur (2026-12-08).
- Authentification (étape 7) : connexion automatique après inscription, pas de vérification d'email pour l'instant ; énumération des emails par le message d'unicité à l'inscription acceptée pour une boutique de démo (audit B1) ; un seul agent à la fois écrit et lance PHPUnit (des exécutions simultanées vident `app_test`) (2026-12-08).
- Modèle de données (ADR 0001, `docs/architecture/database-schema.md`) : UUIDv7 affecté au constructeur pour toutes les entités (BINARY(16) sur MariaDB 11.4) ; montants `int` unsigned en centimes ; `OrderItem` readOnly (snapshot) ; table `customer_order` ; statut écrit seulement par le workflow via `setWorkflowMarking()` (pas de `setStatus()`) ; stock par UPDATE atomique conditionnel dans la transaction de `pay` + `#[ORM\Version]` sur `Order` (2026-12-03).
- Commande et workflow (ADR 0003) : `state_machine` `order_process`, places `OrderStatus::*`, marking store `method`/`workflowMarking`, transitions `submit` (cart→pending_payment, garde « au moins une ligne »), `pay`, `ship`, `cancel` (depuis pending_payment), `refund` (depuis paid et shipped), aucune garde de sécurité ; pas de commande `cart` en base (Order construit en mémoire, `submit` avant `persist` dans la transaction de `OrderPlacer`, panier vidé après commit) ; empreinte du panier contre les changements de prix ; stock non réservé à `submit` ; `OrderItem::productBrand` `VARCHAR(80)` non nul (migration) ; forfait livraison 990 centimes TTC par commande, `Order::shippingInCents` figé à la création, total = lignes + frais, paramètre `app.shipping_flat_fee_in_cents` (même migration) ; pays de livraison BE, FR, LU, NL, ES ; pas d'expiration des `pending_payment` ; `refund` sans remise en stock automatique ; URLs par UUID + `OrderVoter` (propriétaire seul) ; au paiement (étape 10) stock décrémenté dans `completed.pay` pendant la transaction, rupture → `cancel` (« rien n'a été débité »), email après commit (orientation : Messenger `doctrine_transaction` + `DispatchAfterCurrentBusStamp`) (2026-12-08).
- Ports de dev (2026-12-09) : tous publiés sur `127.0.0.1` ; phpMyAdmin sur **8081** (WampServer garde 8080 sur le poste, choix de l'utilisateur), défaut `${PMA_PORT:-8081}` dans `compose.yaml` ; écart assumé avec le cahier des charges (8080), qu'on ne modifie pas. Service `worker` (Messenger) ajouté.
- Paiement (étape 10) : un produit désactivé après la commande n'est pas vendu au paiement (traité comme une rupture : `cancel`, « rien n'a été débité ») — choix de l'utilisateur, audit B4 (2026-12-09). En cas d'échec de paiement, retour à la page de paiement de la commande (pas au checkout, le panier étant vidé à l'étape 9) ; page factice activable par `FAKE_PAYMENT_ENABLED` et seulement si la passerelle active est la factice (audit H1).
- Étape 12 (2026-12-10) : pas de PHPStan pour l'instant (choix de l'utilisateur) ; PHP-CS-Fixer non décidé. Ordre : audit complet → tests → documentation. Stock en édition admin par ajustement +/− atomique (`StockManager::adjust`, option a de l'audit M1) ; plafond de 100 000 € par commande, frais compris (`app.order_max_total_in_cents`) ; 5 inscriptions valides par heure et par IP (les formulaires invalides ne comptent pas) ; prix maximal d'un produit 99 990 € (`Product::MAX_PRICE_IN_CENTS`) pour rester commandable sous le plafond ; ajustement de stock admin dans la transaction du produit, avec jeton à usage unique contre la double soumission (choix validés par l'utilisateur, `/code-review`).
- Étape 13 (2026-12-10, choix de l'utilisateur) : branche `feature/13-...` créée par l'utilisateur depuis `main` après fusion de l'étape 12 ; CI GitHub Actions d'abord, VPS plus tard (compose de préprod et `docs/devops/vps-preprod.md` génériques en attendant) ; la préprod **garde le paiement factice** (`FAKE_PAYMENT_ENABLED=1`), jamais en prod.
- **Mise en ligne (2026-12-10, consigne de l'utilisateur) : ne jamais mettre le site en ligne (déploiement sur un VPS, exposition publique, push d'image vers un registre) sans sa permission explicite.** Les tests de préprod restent locaux, ports sur 127.0.0.1.
- Options du modèle validées (ADR 0001, 2026-12-03) : Q1 enum `InstrumentFamily` (pas d'entité `Category`) ; Q2 adresse `ShippingAddress` embarquée dans `Order` ; Q3 URL `/produit/{uuid}/{slug}` (slug décoratif, 301) ; Q4 référence `CMD-AAAAMMJJ-XXXXXX` ; Q5 Vich `delete_on_update`/`delete_on_remove` à false ; Q6 prix TTC sans TVA ventilée ; Q7 compte obligatoire pour commander.

## Points ouverts

