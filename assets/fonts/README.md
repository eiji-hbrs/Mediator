# Polices locales

Aucune police n'est chargée depuis un hôte tiers : tout est servi par AssetMapper (`assets/styles/fonts.css`).

| Police | Source | Version | Licence |
|---|---|---|---|
| Cormorant Upright 400/500/600 | fontsource `@fontsource/cormorant-upright` | 5.3.1 | OFL 1.1 |
| Raleway 400/500/600/700 | fontsource `@fontsource/raleway` | 5.3.1 | OFL 1.1 |
| Source Code Pro 500 | fontsource `@fontsource/source-code-pro` | 5.3.2 | OFL 1.1 |
| Material Symbols Outlined (sous-ensemble) | Google Fonts | v389 (2026-12-10) | Apache 2.0 |

Les textes des licences sont dans `LICENSES/`. Sous-ensembles `latin` et `latin-ext`, woff2.

## Régénérer les polices fontsource

```
curl -fsSL -o <id>-<sous-ensemble>-<poids>-normal.woff2 \
  "https://cdn.jsdelivr.net/fontsource/fonts/<id>@<version>/<sous-ensemble>-<poids>-normal.woff2"
```

Vérifier la version : `https://data.jsdelivr.com/v1/packages/npm/@fontsource/<id>`.

## Régénérer le sous-ensemble Material Symbols

Icônes utilisées (liste triée, à tenir à jour dès qu'un template en ajoute une) :

```
add, arrow_back, arrow_forward, assignment_return, call, check_circle, chevron_right, close,
delete, done, error, event, expand_more, handyman, info, local_shipping, location_on, lock,
logout, mail, menu, person, receipt_long, remove, schedule, send, shopping_bag,
verified_user, visibility, visibility_off
```

1. Demander le CSS avec un User-Agent de navigateur récent (sinon Google renvoie du ttf) :
   `https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&icon_names=<liste triée, séparée par des virgules>&display=block`
2. Télécharger l'URL `woff2` indiquée dans ce CSS vers `material-symbols-outlined-subset.woff2`.
3. Vérifier avec `file` (woff2) et la taille (quelques Ko).

Les axes (opsz 24, wght 400, FILL 0, GRAD 0) sont figés : pas de variante pleine.
