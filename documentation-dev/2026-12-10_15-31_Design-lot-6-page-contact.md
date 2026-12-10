# Étape 14 — Lot 6 : page Contact

- **Date** : 2026-12-10 15:31
- **Branche** : feature/14-design

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| dev-symfony | sonnet (Sonnet 5.5) | formulaire de contact (DTO, enum, formulaire, message async, handler, service, contrôleur), limiteur, piège anti-robot, liens d'en-tête et de pied de page, 8 tests ; envoi réel vérifié dans Mailpit — OK |
| testeur | sonnet (Sonnet 5.5) | 30 tests (validation, handler : en-têtes sûrs, échappement, retry, logs sans données personnelles ; sécurité du formulaire ; rien en base ; rendu) ; suite 598 tests OK, aucun bug |
| verificateur | haiku (Claude Haiku 5.5) | lints, schéma, migrations, route, routage Messenger, PHPUnit, `compose.preprod.yaml` (valeurs factices, rien lancé), HTTP, worker — OK |
| session principale | opus (Claude Opus 5.5) | consignes, suppression du fichier d'environnement factice du scratchpad, fiche |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `src/Enum/ContactSubject.php` — créé
- `src/Dto/ContactData.php` — créé
- `src/Form/ContactFormType.php` — créé
- `src/Message/SendContactMessage.php` — créé
- `src/MessageHandler/SendContactMessageHandler.php` — créé
- `src/Service/ContactRequestSender.php` — créé
- `src/Controller/ContactController.php` — créé
- `templates/contact/index.html.twig` — créé
- `templates/email/contact.html.twig` — créé
- `templates/email/contact.txt.twig` — créé
- `templates/_partials/header.html.twig` — modifié
- `templates/_partials/footer.html.twig` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/cache.yaml` — modifié
- `config/packages/messenger.yaml` — modifié
- `config/services.yaml` — modifié
- `.env` — modifié
- `.env.preprod.dist` — modifié
- `compose.preprod.yaml` — modifié
- `tests/Controller/ContactControllerTest.php` — créé
- `tests/Controller/ContactSecuriteEtRenduTest.php` — créé
- `tests/Dto/ContactDataTest.php` — créé
- `tests/MessageHandler/SendContactMessageHandlerTest.php` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `/contact` (`app_contact`, GET/POST, PRG) : prénom, nom, email, téléphone facultatif, objet (enum : conseil par groupe ×5, suivi de commande, autre), message (10 à 3000 caractères), consentement.
- CSRF ; limiteur `contact` 5 messages valides/heure/IP (invalides non comptés, 429 au-delà) ; piège `website` (succès simulé, rien envoyé, quota non consommé).
- Message `SendContactMessage` sur le transport `async` (3 tentatives) ; un seul email `From` boutique → `CONTACT_RECIPIENT` (défaut `boutique@mediator.test`), visiteur en `Reply-To` nettoyé ; objet `[Contact] <libellé>` ; aucun accusé ; rien en base ; pas d'adresse ni de nom du visiteur dans les logs.
- Page sans coordonnées inventées, mention « démo » (message reçu dans Mailpit).
- Écart : templates d'email dans `templates/email/` (dossier existant) au lieu de `templates/emails/`.

## Raison

ADR 0004 D10.

## Vérification

`verificateur` : **OK** — `tailwind:build`, lints (29 Twig, 33 YAML), schéma dev et test, 0 migration en attente, route et routage `async` confirmés, PHPUnit 598 tests, 3381 assertions, `.env.preprod.dist` sans secret, `compose.preprod.yaml` valide (fichier factice hors dépôt, rien lancé), `/contact` en 200, worker actif.

## Message de commit proposé

```
feat: page Contact — formulaire, envoi asynchrone par email avec Reply-To, limiteur, piège anti-robot, sans stockage (étape 14, lot 6)
```
