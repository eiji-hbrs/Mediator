# Étape 14 — Lot 8 : audit de sécurité du design et corrections

- **Date** : 2026-12-10 16:09
- **Branche** : feature/14-design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| auditeur-securite | opus (Claude Opus 5.5) | audit en lecture seule de toute la branche : 0 critique/haute/moyenne, 5 basses (B1–B5), 7 infos (I1–I7) ; `composer audit` sans vulnérabilité |
| session principale | opus (Claude Opus 5.5) | choix soumis à l'utilisateur (« corriger les 5 ») ; infos reportées dans la mémoire ; namer aléatoire étendu à l'image principale (choix de l'utilisateur) + adaptation de `ProductUploadTest` ; fiche |
| dev-symfony | sonnet (Sonnet 5.5) | B1, B2, I1, I4 — OK |
| devops | sonnet (Sonnet 5.5) | B3, B4, B5 (tout en local, rien mis en ligne) — OK |
| testeur | sonnet (Sonnet 5.5) | tests de non-régression ; suite 642 tests OK, aucun bug |
| verificateur | haiku (Claude Haiku 5.5) | lints, schéma, migrations, config Vich, fixtures, PHPUnit seul, nginx en local, préprod sans `CONTACT_RECIPIENT` en échec — OK |

**Échecs et reprises** :
- B3 : premier essai de `devops` en 413 sur `/admin` (nginx applique la limite de la location finale après `try_files`) ; la location `/admin` passe directement en FastCGI.
- La session principale a lancé un fichier de test pendant la suite de `testeur` (base `app_test` partagée) : une erreur isolée, puis suites relancées seules et vertes. Rappel : un seul PHPUnit à la fois.

## Fichier(s) modifié(s)

- `src/Controller/Admin/ProductCrudController.php` — modifié
- `config/packages/vich_uploader.yaml` — modifié
- `src/Entity/ProductImage.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/EventListener/ProtegerFichiersDemoListener.php` — créé
- `src/Dto/ContactData.php` — modifié
- `templates/catalog/show.html.twig` — modifié
- `docker/nginx/default.conf` — modifié
- `docker/nginx/preprod.conf` — modifié
- `compose.yaml` — modifié
- `compose.preprod.yaml` — modifié
- `.env.preprod.dist` — modifié
- `docs/devops/docker-setup.md` — modifié
- `tests/Support/UploadsProduitsTrait.php` — créé
- `tests/Controller/Admin/ProductGalerieTransactionTest.php` — créé
- `tests/Controller/Admin/ProductGalerieSuppressionFichiersTest.php` — créé
- `tests/Controller/Admin/ProductUploadTest.php` — modifié
- `tests/Entity/ProductFinDeLigneTest.php` — créé
- `tests/Controller/FicheProduitAltTest.php` — créé
- `tests/Architecture/InfraLot8Test.php` — créé
- `tests/Dto/ContactDataTest.php` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **B1** : ajustement de stock refusé → transaction manuelle annulée (`rollBack()` + `clear()`), rien d'écrit (produit, galerie, fichiers).
- **B2** : mapping Vich `product_gallery` (suppression des fichiers retirés ou remplacés) ; `ProtegerFichiersDemoListener` conserve les fichiers `demo-*` partagés ; noms aléatoires `Base64Namer` (24 caractères) pour la galerie **et** l'image principale ; l'image principale n'est jamais supprimée (ADR 0001 Q5).
- **B3** : `client_max_body_size 1M` au niveau `server`, `16M` seulement dans `location ^~ /admin` (en-têtes de sécurité inclus en préprod).
- **B4** : `CONTACT_RECIPIENT` obligatoire en préprod (`:?`), vide dans `.env.preprod.dist`.
- **B5** : le service `tailwind` passe par `docker/tailwind/install.sh` (SHA-256 vérifiée) avant `tailwind:build --watch`.
- **I1** : regex en `\z` ; **I4** : `alt` saisi affiché sur la fiche.
- Reportés « avant la production » (mémoire) : I2, I3, I5, I6, I7.
- Limite connue : une suppression SQL directe d'un produit laisse ses fichiers de galerie sur disque (la suppression est désactivée dans le back-office) — à documenter au lot 9.

## Raison

Audit imposé avant de committer (CLAUDE.md §5.1) ; l'utilisateur a choisi de tout corriger.

## Vérification

`verificateur` : **OK** — lints (31 Twig, 33 YAML), schéma dev et test, 0 migration en attente, Vich conforme, fixtures OK, PHPUnit 642 tests, 3580 assertions (suite seule), POST 2 Mo sur `/contact` → 413, 12 Mo sur `/admin` → pas 413, pages et image de démo en 200, `compose.preprod.yaml` en échec sans `CONTACT_RECIPIENT`, aucun fichier de test résiduel.

## Message de commit proposé

```
fix: corrections de l'audit du design (galerie annulée avec un ajustement refusé, fichiers de galerie supprimés et noms aléatoires, limite d'envoi 1M hors /admin, CONTACT_RECIPIENT obligatoire en préprod, binaire Tailwind vérifié en dev, regex \z, alt de galerie) (étape 14, lot 8)
```
