# TP-WEB2026-Symfony-With-Claude

Création d'un site d'e-commerce sur les instruments de musique à corde pincée.

[Aller au JOURNAL.md](JOURNAL.md)

## Projet instruments de musique

Choix de la famille ou des sortes d'instruments :

Lyre, Ukulélé, Luth, Guitare (- classique,- électrique,- basse), Harpe.

## Liste des commandes claudes

- [Complètes](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md)
- [Résumé](RESUME.md)

## Prérequis à installer

[Prérequis à installer pour le projet](PREREQUIS.md)

## Plan pour bien débuter

[Plan pour débuter](PLAN.md)

# Mediator — E-Commerce Sandbox (Symfony 7.4 LTS)

**Objectif** : présenter une famille d'instruments de musique à corde pincée. Le dépôt contient une plateforme e-commerce factice (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**. L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails).

**Projet pédagogique** : aucune vente ni aucun paiement réel n'a lieu. Les mentions légales, les conditions de vente et la politique de données personnelles du site sont marquées « (démo) » ; le site ne contient ni société, ni adresse, ni numéro d'immatriculation réels.

**Public cible** : passionnés de musique et connaisseurs.

**Langue du projet** : ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Il sera dans un second temps traduit en anglais, néerlandais et espagnol (les textes de produit restent pour l'instant en français).

**Stack** : Symfony 7.4 LTS `--webapp` | PHP 8.5 | MariaDB 11.4 | Docker en développement | AssetMapper (sans Node.js) | Symfony UX (Live, Twig Components, Turbo installé mais désactivé) | Stimulus | Tailwind CSS v3 (binaire autonome) | VichUploaderBundle + LiipImagineBundle | EasyAdmin 5 | Messenger (emails asynchrones) | Mailpit en développement.

## Pages du site

| Page | Adresse | Contenu |
| --- | --- | --- |
| Accueil | `/` | Présentation, les cinq groupes d'instruments, aperçu des maisons |
| Instruments | `/instruments` | Catalogue complet sur une page, en sections, avec filtre |
| Fiche produit | `/produit/{id}/{slug}` | Galerie, points forts, caractéristiques, référence, livraison |
| Maisons | `/maisons` | Marques présentes au catalogue, avec leurs instruments |
| Contact | `/contact` | Formulaire d'envoi de message (envoi asynchrone, rien n'est enregistré en base) |
| Panier, commande, compte | `/panier`, `/commande`, `/compte` | Panier de session, checkout, paiement factice, commandes |
| Administration | `/admin` | Back-office EasyAdmin, réservé à `ROLE_ADMIN` |

## Design

L'interface suit le design produit avec Google Stitch, puis nettoyé : palette et typographie dans `tailwind.config.js`, styles dans `assets/styles/`, polices et images servies localement (aucun appel à un hôte tiers). La source du design est dans `design/stitch/` (archive `mediator-symfony.zip` ; les pages HTML exportées `code.html` ne sont pas versionnées).

Le CSS est compilé par Tailwind CSS v3 (binaire autonome téléchargé par `docker/tailwind/install.sh`, empreinte SHA-256 vérifiée), sans Node.js.

## Documentation

- [Vue d'ensemble de l'architecture](docs/architecture/overview.md) : modules, pages et routes, parcours d'une commande, sécurité, front-end.
- [Schéma de la base de données](docs/architecture/database-schema.md) : entités, galerie des produits, migrations, workflow `order_process`.
- [Décisions d'architecture (ADR)](docs/architecture/decisions/) : [0001](docs/architecture/decisions/0001-modele-de-donnees.md), [0002](docs/architecture/decisions/0002-marque-et-sous-type.md), [0003](docs/architecture/decisions/0003-commande-et-workflow-order-process.md), [0004](docs/architecture/decisions/0004-design-mediator-et-fiche-produit-enrichie.md) (design et fiche produit enrichie).
- [Stack Docker de développement](docs/devops/docker-setup.md) : services, ports, premier lancement, commandes utiles.
- [CI GitHub Actions](docs/devops/github-actions.md) : tests, lints, compilation Tailwind, migrations et construction des images de préproduction.
- [Préproduction sur VPS](docs/devops/vps-preprod.md) : mise en service générique, variables, déploiement, sauvegardes, checklist d'ouverture.

## Démarrage en développement

Les commandes PHP, Composer et Symfony s'exécutent dans le conteneur `php`. Stack Docker : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit), `worker` (Messenger) et `tailwind` (compilation du CSS).

```bash
docker compose up -d --build
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n
docker compose restart worker
```

Si le service `tailwind` est en échec avant l'installation de `vendor/`, le relancer : `docker compose restart tailwind`. Avant PHPUnit sur un clone neuf, le CSS compilé doit exister (`docker compose logs tailwind`, ou `docker compose exec php php bin/console tailwind:build`).

Adresses de développement (liées à `127.0.0.1`) :

- site : http://localhost:8000 ;
- phpMyAdmin : http://localhost:8081 ;
- Mailpit : http://localhost:8025. Les emails de confirmation de commande et les messages du formulaire de contact (destinataire `CONTACT_RECIPIENT`, `boutique@mediator.test` dans `.env`) y arrivent ; le worker les envoie.

Comptes de démonstration (développement et tests uniquement, mot de passe `password`) : `admin@example.test` (administrateur), `client@example.test` (client).

Tests : `docker compose exec php php bin/phpunit` (une seule suite à la fois : des exécutions simultanées vident la base de test).

## Crédits et licences

- **Polices** (servies depuis `assets/fonts/`) : Cormorant Upright et Raleway (SIL Open Font License 1.1), Source Code Pro (SIL Open Font License 1.1) et Material Symbols Outlined, en sous-ensemble (Apache License 2.0). Les textes des licences sont dans `assets/fonts/LICENSES/`.
- **Photos** : les photos d'instruments (accueil, familles, galeries des fiches de démonstration) proviennent de l'export Stitch du design, fourni par l'auteur du projet ; elles sont réencodées dans le dépôt.
- **Tailwind CSS** : binaire autonome téléchargé à la demande, empreinte vérifiée.

## Préproduction

La préproduction est décrite dans `docs/devops/vps-preprod.md` ; elle n'est mise en ligne qu'avec la permission explicite de l'utilisateur, et il n'existe pas encore de serveur.
