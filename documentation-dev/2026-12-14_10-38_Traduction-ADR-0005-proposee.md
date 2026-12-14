# Étape 15 — Traduction : ADR 0005 au statut « proposée »

- **Date** : 2026-12-14 10:38
- **Branche** : feature/15-traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | constat (site 100 % français, `translations/` vide), brief de l'architecte, transmission des choix de l'utilisateur, mise à jour de la mémoire, rédaction de la fiche |
| architecte | opus (Claude Opus 5.5) | ADR 0005 rédigé (14 décisions D1–D14, 8 lots, 8 questions à trancher, risques, volumétrie) |
| architecte (lot 0) | opus (Claude Opus 5.5) | l'utilisateur valide les 8 recommandations : ADR 0005 passée « acceptée », questions transformées en décisions, ligne « Traduction (ADR 0005) » ajoutée dans « Décisions » de `.claude/MEMORY.md` |

**Échecs et reprises** : aucun. Deux précisions transmises en cours de mission : boutons de langue dans l'en-tête, puis langues corrigées en FR / EN / ES (l'utilisateur avait confondu néerlandais et anglais).

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0005-traduction.md` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_10-38_Traduction-ADR-0005-proposee.md` — créé

## Résumé des changements

- Langues retenues par l'utilisateur : français (défaut), anglais, espagnol ; pas de néerlandais ; boutons FR / EN / ES dans l'en-tête.
- ADR 0005 « proposée » : préfixes de route localisés (`/en/`, `/es/`, français sans préfixe), admin en français et sans préfixe, route Live préfixée, `access_control` réécrit pour les préfixes, sélecteur par `_canonical_route`, `hreflang`/`canonical`, `Order::locale` pour les emails envoyés par le worker, `ProductTranslation` pour le contenu produit (optionnel), formats sans float via `NumberFormatter`, catalogues `+intl-icu` YAML, test de complétude des clés.
- Volume estimé : ~470 clés d'interface (~940 traductions), ~1 900 champs produit si le contenu est traduit.

## Raison

Demande de l'utilisateur : lancer l'étape traduction en commençant par la conception (architecte), sans implémentation avant validation.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

`.claude/MEMORY.md` : « Décisions », ligne des langues remplacée (fr, en, es ; pas de nl ; boutons dans l'en-tête ; ADR 0005). Ligne « Traduction (ADR 0005) » ajoutée par `architecte` après validation (lot 0).

## Message de commit proposé

```
docs: ADR 0005 traduction (fr, en, es) acceptée
```
