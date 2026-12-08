# Étape 9 : commande et workflow `order_process`, et nom du site « Mediator »

- **Date** : 2026-12-08 16:06
- **Branche** : feature/08-panier (déjà fusionnée par la PR #7 ; contenu = `main`). Avant de committer, déplacer les changements sur `feature/09-commande`.

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | orchestration, recueil des choix métier de l'utilisateur, arrêt d'une tâche shell bloquée de l'architecte, renommage du site (`site_name`), rédaction de la fiche |
| architecte | opus | ADR 0003 (plan de l'étape 9), puis ajout des réponses de l'utilisateur (D8) |
| dev-symfony | sonnet | workflow, tunnel `/commande`, `OrderPlacer`, voter, « Mes commandes », forfait de livraison, 17 tests : 87/98 OK en attendant la migration |
| migrations | sonnet | `Version20261208144612` (2 colonnes), appliquée en dev et en test : 3 échecs restants, signalés |
| dev-symfony (reprise) | sonnet | correction de `findForCustomer()` (paramètre UUID typé) : 98 tests OK |
| testeur | sonnet | 32 tests (workflow, entités, architecture, repository, panier, double soumission) : 130 tests OK, aucun bug |
| verificateur | haiku | verdict OK |

**Échecs et reprises** :
- Une commande shell de l'architecte est restée bloquée (console Python interactive) sans rien modifier. La session principale l'a arrêtée.
- Bug de `OrderRepository::findForCustomer()` : l'entité `User` passée en paramètre DQL n'était pas liée comme UUID binaire, si bien que la requête ne renvoyait aucune commande et que 3 tests échouaient. `dev-symfony` l'a corrigé avec `setParameter(..., $customer->getId(), UuidType::NAME)`.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0003-commande-et-workflow-order-process.md` — créé
- `migrations/Version20261208144612.php` — créé
- `config/packages/workflow.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `config/services.yaml` — modifié
- `src/Entity/Order.php` — modifié
- `src/Entity/OrderItem.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Service/OrderPlacer.php` — créé
- `src/Exception/OrderPlacementException.php` — créé
- `src/Dto/CheckoutData.php` — créé
- `src/Form/CheckoutFormType.php` — créé
- `src/Controller/CheckoutController.php` — créé
- `src/Controller/OrderController.php` — créé
- `src/Security/Voter/OrderVoter.php` — créé
- `src/Twig/CatalogExtension.php` — modifié
- `src/Twig/Components/CartLiveComponent.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/components/CartLive.html.twig` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/checkout/index.html.twig` — créé
- `templates/order/index.html.twig` — créé
- `templates/order/show.html.twig` — créé
- `assets/styles/app.css` — modifié
- `tests/Service/OrderPlacerTest.php` — créé
- `tests/Controller/CheckoutControllerTest.php` — créé
- `tests/Security/OrderVoterTest.php` — créé
- `tests/Workflow/OrderProcessDefinitionTest.php` — créé
- `tests/Entity/OrderTest.php` — créé
- `tests/Entity/OrderItemTest.php` — créé
- `tests/Architecture/WorkflowMarkingUsageTest.php` — créé
- `tests/Repository/OrderRepositoryTest.php` — créé
- `tests/Twig/CartComponentsTest.php` — modifié
- `documentation-dev/2026-12-08_16-06_Commande-workflow-order-process.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Workflow** : `state_machine` `order_process` dont les places sont `OrderStatus::*`, avec le marking store `method` sur `workflowMarking`. Transitions :
  - `submit` : cart → pending_payment, avec une garde qui exige au moins une ligne ;
  - `pay` : pending_payment → paid ;
  - `ship` : paid → shipped ;
  - `cancel` : pending_payment → cancelled ;
  - `refund` : paid ou shipped → refunded.
- **Commande** :
  - Aucune commande `cart` n'est enregistrée en base.
  - `OrderPlacer::place()` vérifie d'abord que le panier n'est pas vide et que son empreinte n'a pas changé (SHA-256 de uuid, quantité et prix). Dans une transaction, il recrée ensuite l'`Order`, y ajoute les `OrderItem` en snapshot (nom, image, prix et **marque**), fige les frais de livraison et applique `submit`. Le panier n'est vidé qu'après le commit.
  - Le stock n'est pas touché à la création de la commande : il le sera au paiement, à l'étape 10.
- **Choix de l'utilisateur** (ADR 0003, D8) :
  - forfait de livraison de 9,90 € (990 centimes, paramètre `app.shipping_flat_fee_in_cents`), ajouté au total ;
  - pays de livraison limités à BE, FR, LU, NL et ES ;
  - en cas de rupture de stock au paiement : `cancel` ;
  - pas d'expiration automatique des commandes en attente ;
  - `refund` possible depuis paid et shipped, sans remise en stock automatique.
- **Pages** :
  - `/commande` (réservée à ROLE_USER) : récapitulatif, adresse de livraison, CSRF, réponse 422 si le formulaire est invalide ;
  - `/compte/commandes` et `/compte/commandes/{uuid}` : « Mes commandes » ;
  - `OrderVoter` (`ORDER_VIEW`) réserve chaque commande à son propriétaire et renvoie 403 aux autres clients ;
  - le panier affiche maintenant la livraison, le total et un bouton « Passer commande ».
- **Migration** : `customer_order.shipping_in_cents` INT UNSIGNED NOT NULL et `order_item.product_brand` VARCHAR(80) NOT NULL. Elle ne supprime aucune donnée.
- **Nom du site** : « Mediator », nom final choisi par l'utilisateur. Il passe par la globale Twig `site_name` (`config/packages/twig.yaml`) dans le titre, l'en-tête et le pied de page. « Maison Cordes Pincées » est supprimé.

## Raison

Le module Commande du cahier des charges (création depuis le panier, lignes figées, transaction), l'étape 9 du `PLAN.md` et `CLAUDE.md` §4.1 et §4.3 imposent tous trois le même cadre : statut piloté uniquement par le workflow et snapshot `OrderItem`. L'ADR 0002 laissait ouverte la question de la marque dans le snapshot ; elle est tranchée ici (D4).

## Vérification

Verdict de `verificateur` : **OK**.
- PHPUnit : 130 tests, 788 assertions, OK deux fois de suite.
- Migrations à jour en dev et en test, `schema:validate` OK.
- `lint:container`, `lint:twig` (14 fichiers) et `lint:yaml` (32 fichiers) : OK.
- `workflow:dump` est conforme.
- Routes : `app_checkout`, `app_orders`, `app_order_show` (UUID).
- Aucun `setStatus(`, `float` ou `fetch(` ; `strict_types` présent partout.
- `/` et `/panier` répondent 200 ; `/commande` en anonyme redirige (302) vers `/connexion`.
- Le titre et l'en-tête affichent « Mediator ».

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » réécrit ;
- « À faire » : étape 9 et question de la marque cochées ;
- décisions ADR 0003 (ajoutées par `architecte`) et nom du site ajoutés.

## Message de commit proposé

```
feat: commande et workflow order_process (checkout, OrderPlacer, frais de livraison, historique client, voter), migration et nom du site Mediator
```
