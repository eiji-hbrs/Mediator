# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-08 16:06** — Branche locale `feature/08-panier` (déjà fusionnée, contenu = `main`), changements de l'étape 9 non committés → à déplacer sur `feature/09-commande`. Étape 9 terminée et vérifiée OK.
  - `main` = `d4fcd49` (PR #7 : étape 8). Étapes 1 à 8 fusionnées.
  - Étape 9 (ADR 0003) : workflow `order_process`, `/commande`, `OrderPlacer`, `OrderVoter`, `/compte/commandes`, forfait livraison 990 centimes, migration `Version20261208144612` (`shipping_in_cents`, `product_brand`). Nom du site « Mediator » (globale Twig `site_name`). PHPUnit : 130 tests. Fiche `2026-12-08_16-06`.
  - Démo : `admin@example.test` / `client@example.test`, mot de passe `password` (dev/test uniquement).
  - Prochaine étape : committer et fusionner `feature/09-commande`, puis étape 10 (paiement factice : `PaymentGatewayInterface`, `FakePaymentController`, stock + email sur `completed.pay`, audit `auditeur-securite`). Ne rien lancer sans demande explicite de l'utilisateur.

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
- [ ] Audit étape 7, reporté : B2 mots de passe compromis (`NotCompromisedPassword(skipOnError)`), B4 inscriptions simultanées (500), B5 vérification d'email, B6 ports Docker sur 127.0.0.1, I1 déconnexion en POST
- [ ] Préprod (audit étape 7) : cookies `secure`/`samesite`, `trusted_proxies`/`trusted_hosts`, `APP_SECRET` propre, en-têtes nginx (HSTS, CSP…)
- [ ] Remplacer le test `/admin` (règle `access_map`) par un vrai test 403/200 quand EasyAdmin sera installé ; `#[IsGranted('ROLE_ADMIN')]` sur le Dashboard
- [x] Étape 8 : panier de session + composants Live — `dev-symfony`, `testeur`, `verificateur` OK (2026-12-08)
- [ ] Valider le panier dans un vrai navigateur (saisie `data-model` des quantités, compteur d'en-tête) — non couvert par PHPUnit
- [x] Étape 9 : commande + workflow `order_process` + voter (pas d'IDOR) — `architecte`, `dev-symfony`, `migrations`, `testeur`, `verificateur` OK (2026-12-08)
- [x] Tests à écrire (`testeur`) : total de `Order`, snapshot `OrderItem`, `addItem()` refusé hors `cart`, enum ↔ places du workflow, seul le workflow appelle `setWorkflowMarking()` (2026-12-08)
- [ ] Test d'unicité de l'email en base (contrainte BDD, pas seulement `UniqueEntity`) — lié à l'audit B4
- [ ] Mettre à jour `docs/architecture/database-schema.md` (§4.3 `shipping_in_cents`, §4.4 `product_brand`) et ajouter le graphe du workflow — agent `redacteur-docs`
- [ ] Ajouter `.claude/settings.local.json` à `.gitignore` (à valider)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **instruments à corde pincée** — lyre, ukulélé, luth, guitare (classique, électrique, basse), harpe (source : `README.md`, commit `e512d7b`).
- Public cible : passionnés de musique et connaisseurs (source : `README.md`).
- Nom du site : **Mediator** (nom final, choix de l'utilisateur, 2026-12-08) — remplace « Maison Cordes Pincées » écrit en dur dans `base.html.twig` ; à exposer en globale Twig `site_name`.
- Langues de la future traduction : anglais, néerlandais, espagnol (source : `README.md`).
- Marque et sous-type (ADR 0002) : `Product::brand` texte `VARCHAR(80)` non nul (casse conservée, pas d'entité `Brand`) ; enum `InstrumentType` (16 cas, `family()`, un cas unique par famille de guitare), colonne `instrument_type` non nulle ; `instrument_family` conservée, écrite par `setInstrumentType()`, cohérence par `Assert\Callback` ; marques réelles, modèles inventés (2026-12-03). Noms de modèles actuels d'`AppStory` (« Aurore », « Mélusine »…) validés et conservés par l'utilisateur (2026-12-08).
- Authentification (étape 7) : connexion automatique après inscription, pas de vérification d'email pour l'instant ; énumération des emails par le message d'unicité à l'inscription acceptée pour une boutique de démo (audit B1) ; un seul agent à la fois écrit et lance PHPUnit (des exécutions simultanées vident `app_test`) (2026-12-08).
- Modèle de données (ADR 0001, `docs/architecture/database-schema.md`) : UUIDv7 affecté au constructeur pour toutes les entités (BINARY(16) sur MariaDB 11.4) ; montants `int` unsigned en centimes ; `OrderItem` readOnly (snapshot) ; table `customer_order` ; statut écrit seulement par le workflow via `setWorkflowMarking()` (pas de `setStatus()`) ; stock par UPDATE atomique conditionnel dans la transaction de `pay` + `#[ORM\Version]` sur `Order` (2026-12-03).
- Commande et workflow (ADR 0003) : `state_machine` `order_process`, places `OrderStatus::*`, marking store `method`/`workflowMarking`, transitions `submit` (cart→pending_payment, garde « au moins une ligne »), `pay`, `ship`, `cancel` (depuis pending_payment), `refund` (depuis paid et shipped), aucune garde de sécurité ; pas de commande `cart` en base (Order construit en mémoire, `submit` avant `persist` dans la transaction de `OrderPlacer`, panier vidé après commit) ; empreinte du panier contre les changements de prix ; stock non réservé à `submit` ; `OrderItem::productBrand` `VARCHAR(80)` non nul (migration) ; forfait livraison 990 centimes TTC par commande, `Order::shippingInCents` figé à la création, total = lignes + frais, paramètre `app.shipping_flat_fee_in_cents` (même migration) ; pays de livraison BE, FR, LU, NL, ES ; pas d'expiration des `pending_payment` ; `refund` sans remise en stock automatique ; URLs par UUID + `OrderVoter` (propriétaire seul) ; au paiement (étape 10) stock décrémenté dans `completed.pay` pendant la transaction, rupture → `cancel` (« rien n'a été débité »), email après commit (orientation : Messenger `doctrine_transaction` + `DispatchAfterCurrentBusStamp`) (2026-12-08).
- Options du modèle validées (ADR 0001, 2026-12-03) : Q1 enum `InstrumentFamily` (pas d'entité `Category`) ; Q2 adresse `ShippingAddress` embarquée dans `Order` ; Q3 URL `/produit/{uuid}/{slug}` (slug décoratif, 301) ; Q4 référence `CMD-AAAAMMJJ-XXXXXX` ; Q5 Vich `delete_on_update`/`delete_on_remove` à false ; Q6 prix TTC sans TVA ventilée ; Q7 compte obligatoire pour commander.

## Points ouverts

