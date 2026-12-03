# Étape 4 — Modèle de données (conception, entités, migration initiale)

- **Date** : 2026-12-03 10:55
- **Branche** : feature/04-modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | vérification de la fusion des étapes 1 à 3 dans `main`, orchestration, validation des options Q1 à Q7 auprès de l'utilisateur, contrôle de `Order::markAsPaid()`, alignement de `database-schema.md` (index slug, migration unique), rédaction de la fiche et du point de reprise |
| architecte | opus (Opus 5.5) | conception du schéma et de l'ADR 0001 (7 options proposées), puis finalisation après validation et mise à jour de « Décisions » dans `MEMORY.md` — terminé |
| dev-symfony | sonnet (Sonnet 5.5) | enums, entités, embarquable, repositories, réglage Vich Q5 — terminé |
| migrations | sonnet (Sonnet 5.5) | migration initiale générée, relue, appliquée, `down()` testé — terminé |
| verificateur | haiku (Haiku 5.5) | contrôle de l'étape : OK |

**Échecs et reprises** :
- Première exécution d'`architecte` interrompue par l'utilisateur, sans fichier écrit ; relancée de zéro.
- Deux écritures d'`architecte` refusées puis acceptées par le système d'autorisations ; contenu final complet.

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-modele-de-donnees.md` — créé
- `src/Enum/OrderStatus.php` — créé
- `src/Enum/InstrumentFamily.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/ShippingAddress.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Repository/OrderItemRepository.php` — créé
- `config/packages/vich_uploader.yaml` — modifié
- `migrations/Version20261203093730.php` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_10-55_Modele-de-donnees.md` — créé

## Résumé des changements

- **Options validées par l'utilisateur (Q1 à Q7)** :
  - Q1 : enum `InstrumentFamily`, sans entité `Category` ;
  - Q2 : adresse `ShippingAddress` embarquée dans `Order` ;
  - Q3 : URL `/produit/{uuid}/{slug}`, slug décoratif ;
  - Q4 : référence lisible `CMD-AAAAMMJJ-XXXXXX` ;
  - Q5 : Vich conserve les anciennes images ;
  - Q6 : prix TTC ;
  - Q7 : compte client obligatoire.
- **Invariants (ADR 0001)** :
  - UUIDv7 (`BINARY(16)`) ;
  - montants en `INT UNSIGNED` (centimes) ;
  - `OrderItem` en `readOnly` sans setter (snapshot `productName`, `productImage`, `unitPriceInCents`) ;
  - table `customer_order` ;
  - statut écrit seulement par `setWorkflowMarking()`, réservé au workflow, sans `setStatus()` ;
  - `#[ORM\Version]` sur `Order` ;
  - stock à décrémenter par une requête atomique (étape 10).
- **Clés étrangères** :
  - `customer_order.customer_id` en `RESTRICT` ;
  - `order_item.order_id` en `CASCADE` ;
  - `order_item.product_id` en `SET NULL`.
- **Migration** : une seule migration « schéma initial » au lieu des trois lots prévus, puisque la base était vide. Le `down()` a été testé, puis la migration réappliquée.
- **Écarts documentés dans `database-schema.md`** :
  - index `idx_product_slug`, déclaré dans l'entité mais pas prévu au départ, conservé car inoffensif ;
  - migration unique (§ 10).
- **Écarts d'implémentation (`dev-symfony`)** :
  - `OrderItem::fromProduct()` n'appelle pas `Order::addItem()` : l'appelant doit le faire (étape 9) ;
  - pas encore de plafond de 99 articles par ligne (étape 8) ;
  - `Product::instrumentFamily` nullable en PHP, mais `NOT NULL` en base et en validation ;
  - ajout de `Order::recordPayment()` et `Order::markAsPaid()`. `markAsPaid()` ne renseigne que `paidAt`, pas le statut ; elle est à renommer peut-être à l'étape 9.

## Raison

Étape 4 de `PLAN.md` : figer le modèle de données et ses invariants (`CLAUDE.md` §4.1 et §4.3) avant le catalogue, le panier, la commande et le paiement.

## Vérification

Verdict de `verificateur` : **OK**.
- `lint:container`, `lint:twig` (1 fichier), `lint:yaml` (32 fichiers) : OK.
- `doctrine:schema:validate` : mapping correct et base synchronisée.
- `doctrine:migrations:status` : 1 migration exécutée, 0 nouvelle.
- `php -l` et `declare(strict_types=1);` : OK sur les 12 fichiers PHP.
- Règles de `CLAUDE.md` :
  - aucun `float` dans les entités et les enums ;
  - aucun `setStatus` ;
  - `setWorkflowMarking()` appelé nulle part en dehors de sa définition ;
  - `OrderItem` en `readOnly`, sans setter ;
  - UUIDv7 sur `User`, `Product` et `Order`.
- `php bin/phpunit` : exit 0, aucun test (tests à écrire, `CLAUDE.md` §5.1).

Points ouverts :
- `setWorkflowMarking()` est `public`, comme l'exige le composant Workflow. Un test devra garantir que seul le workflow l'appelle.
- `.claude/settings.local.json` est non suivi : à exclure du commit.

## Mémoire

`.claude/MEMORY.md` mis à jour :
- « Décisions » (par `architecte`) : ADR 0001 et Q1 à Q7 ;
- « Points ouverts » : point « Catégorie » fermé ;
- « Point de reprise » et « À faire » (par la session principale).

## Message de commit proposé

```
feat: modèle de données (entités, enums, migration initiale, ADR 0001)
```
