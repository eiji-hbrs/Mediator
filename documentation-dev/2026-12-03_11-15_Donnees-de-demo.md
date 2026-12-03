# Étape 5 — Données de démo (factories Foundry, story, images)

- **Date** : 2026-12-03 11:15
- **Branche** : feature/04-modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | mise à jour de `main` local (`git fetch origin main:main`, à la demande de l'utilisateur), orchestration, choix « aucune commande de démo avant le workflow », rédaction de la fiche et du point de reprise |
| testeur | sonnet (Sonnet 5.5) | factories, story, fixtures, images de remplacement, base de test, premier test PHPUnit — terminé |
| verificateur | haiku (Haiku 5.5) | contrôle de l'étape : OK |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `src/Factory/UserFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Story/AppStory.php` — modifié
- `src/DataFixtures/AppFixtures.php` — modifié
- `fixtures/generate-demo-images.php` — créé
- `fixtures/images/basse-1.jpg` — créé
- `fixtures/images/basse-2.jpg` — créé
- `fixtures/images/guitare_classique-1.jpg` — créé
- `fixtures/images/guitare_classique-2.jpg` — créé
- `fixtures/images/guitare_electrique-1.jpg` — créé
- `fixtures/images/guitare_electrique-2.jpg` — créé
- `fixtures/images/harpe-1.jpg` — créé
- `fixtures/images/harpe-2.jpg` — créé
- `fixtures/images/luth-1.jpg` — créé
- `fixtures/images/luth-2.jpg` — créé
- `fixtures/images/lyre-1.jpg` — créé
- `fixtures/images/lyre-2.jpg` — créé
- `fixtures/images/ukulele-1.jpg` — créé
- `fixtures/images/ukulele-2.jpg` — créé
- `tests/Story/AppStoryTest.php` — créé
- `phpunit.dist.xml` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_11-15_Donnees-de-demo.md` — créé

## Résumé des changements

- **Factories Foundry** :
  - `UserFactory` : mot de passe haché via `UserPasswordHasherInterface`, état `admin()` ;
  - `ProductFactory` : montants en `int`, états `inactive()` et `outOfStock()` ;
  - aucune factory pour `Order` ni `OrderItem`.
- **`AppStory`**, chargée par `AppFixtures` :
  - 12 utilisateurs :
    - `admin@example.test` (`ROLE_ADMIN`) ;
    - `client@example.test` ;
    - 10 clients `client-NNNN@example.test` ;
    - mot de passe `password` pour tous, réservé au dev ;
  - 36 produits inventés, en français, sans marque réelle : basse 5, guitare classique 6, guitare électrique 6, harpe 5, luth 4, lyre 4, ukulélé 6 ;
  - 6 produits en rupture, 3 inactifs, 6 sans image ;
  - **aucune commande** : le statut ne s'écrit que par le workflow `order_process`, qui n'existe pas avant l'étape 9.
- **Images** :
  - 14 JPEG 800×800 (14 à 36 Ko), générés avec GD par `fixtures/generate-demo-images.php` (`docker compose exec php php fixtures/generate-demo-images.php`) ;
  - sources versionnées dans `fixtures/images/` ;
  - la story les copie dans `public/uploads/products/` (dossier ignoré par git) et renseigne `imageFilename`.
- **Tests** :
  - `tests/Story/AppStoryTest.php` : 4 tests, 89 assertions (comptes et hachage, catalogue, images présentes, aucune commande) ;
  - `phpunit.dist.xml` force `APP_ENV=test`, car `compose.yaml` fixe `APP_ENV=dev` dans le conteneur `php` et PHPUnit démarrait sinon en `dev`.
- **Base de test `app_test`** :
  - créée en root dans le conteneur `database`, avec `GRANT ALL ON app_test.*` pour `app`, puis migrée en `--env=test` ;
  - c'est un état local du volume, non versionné, effacé par `docker compose down -v`.

## Raison

Étape 5 de `PLAN.md` : des données de démo réalistes pour le catalogue (étape 6), réutilisables par les tests et par `doctrine:fixtures:load -n`.

## Vérification

Verdict de `verificateur` : **OK**.
- `lint:container`, `lint:twig` (1 fichier), `lint:yaml` (32 fichiers) : OK.
- `php bin/phpunit` : 4 tests, 89 assertions, tous verts.
- `doctrine:schema:validate` : OK en `dev` et en `test`.
- `doctrine:fixtures:load -n` rejoué deux fois sans erreur.
- Contrôle SQL :
  - 12 utilisateurs et 36 produits, répartition conforme ;
  - 0 commande et 0 ligne de commande ;
  - les 14 fichiers images référencés existent.
- `php -l` et `declare(strict_types=1);` : OK sur les 6 fichiers PHP.
- Règles de `CLAUDE.md` :
  - aucun `float` ;
  - aucun appel à `setWorkflowMarking()` ni `setStatus()` ;
  - aucune marque réelle dans le catalogue.
- Toutes les images font moins de 100 Ko, et `public/uploads/` reste ignoré.

Points ouverts :
- **Base de test non reproductible** : les droits sur `app_test` sont à rendre durables par un script d'initialisation MariaDB (`docker/`, agent `devops`).
- **Copie des images pendant les tests** : la story copie aussi les images dans `public/uploads/products/` en environnement `test` (sans gravité).
- `.claude/settings.local.json` : non suivi, à exclure du commit.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » et « À faire ».

## Message de commit proposé

```
feat: factories Foundry, story de démo (36 produits, comptes) et images de remplacement
```
