# Étape 15 — Traduction, lot 1 : socle (routes localisées, sélecteur, formats)

- **Date** : 2026-12-14 11:50
- **Branche** : feature/15-traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | briefs, enchaînement, rédaction de la fiche et du point de reprise |
| dev-symfony | sonnet (Sonnet 5.5) | socle du lot 1 + 31 tests ; linters OK, 685 tests verts ; a démarré Docker Desktop (éteint) |
| testeur | sonnet (Sonnet 5.5) | 27 tests de parcours (Live en/es, paiement factice en /en, panier, sélecteur, voter, connexion) ; 712 tests verts ; aucun bug |
| verificateur | haiku (Haiku 5.5) | **OK** : lint:container, lint:twig, lint:yaml, lint:translations, debug:router (aucune route admin localisée), PHPUnit 712 tests / 4053 assertions, sans float, strict_types partout |

**Échecs et reprises** : aucun (un premier lancement de PHPUnit par `verificateur` a échoué sur une redirection de log côté Git Bash, relancé sans incidence).

## Fichier(s) modifié(s)

- `config/routes.yaml` — modifié
- `config/routes/ux_live_component.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `src/Twig/CatalogExtension.php` — modifié
- `src/Twig/LocaleExtension.php` — créé
- `templates/_partials/language_switcher.html.twig` — créé
- `templates/_partials/header.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `templates/order/index.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `tests/Controller/LocalisationSocleTest.php` — créé
- `tests/Controller/LocalisationParcoursTest.php` — créé
- `tests/Twig/PrixLocalisesTest.php` — créé
- `tests/Twig/LocaleExtensionTest.php` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `enabled_locales: [fr, en, es]`, `fallbacks: [fr]` ; contrôleurs publics chargés avec le préfixe localisé (fr sans préfixe, `/en`, `/es`), `src/Controller/Admin/` sans préfixe ; route Live localisée.
- `access_control` : `^/(?:(?:en|es)/)?compte` et `^/(?:(?:en|es)/)?commande`.
- Sélecteur FR / EN / ES (bureau et mobile) via `locale_url()` (`_route` + `_route_params`, repli accueil) ; `<html lang>`, canonical, hreflang, x-default sur les requêtes GET.
- Filtres `price` localisé en arithmétique entière (`NumberFormatter`, motif ICU), `country_name` en langue courante, `local_datetime`.
- Le site reste entièrement en français (aucun catalogue, textes non extraits).

## Écarts par rapport à l'ADR 0005

- D7/D8 : `_canonical_route` n'est pas présent dans les attributs de la requête (le `UrlMatcher` pose `_route` au nom canonique) ; tout lit `_route` / `app.current_route`. ADR à corriger.
- D13 : en espagnol, ICU du conteneur donne « 1.890,00 € » (l'ADR attendait « 1890,00 € » sous 10 000) ; valeur figée par le test, à confirmer par l'utilisateur.

## Raison

Lot 1 de l'ADR 0005 (acceptée) : poser la mécanique multilingue sans changer le rendu français.

## Vérification

`verificateur` : **OK** (712 tests, 4053 assertions, 0 échec, 0 dépréciation).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » (lot 1 terminé) et « À faire » (écarts ADR, page 404 habillée, recette navigateur Live en/es).

## Message de commit proposé

```
feat: socle de traduction (routes localisées fr/en/es, sélecteur de langue, formats localisés, access_control par langue)
```
