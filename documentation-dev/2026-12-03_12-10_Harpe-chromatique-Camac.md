# Données de démo — harpe chromatique Camac (38 produits)

- **Date** : 2026-12-03 12:10
- **Branche** : feature/06-catalogue

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | repérage de l'écart avec `Projet  Mediator (TI Mika).txt` (aucune harpe chromatique Camac), orchestration, suppression d'un fichier vide parasite, rédaction de la fiche et du point de reprise |
| testeur | sonnet (Sonnet 5.5) | ajout du produit dans `AppStory`, nouveau test de couverture des couples sous-type × marque, rechargement des fixtures — terminé |
| verificateur | haiku (Haiku 5.5) | contrôle : OK |

**Échecs et reprises** :
- Lors du contrôle précédent (fiche 12-02), un `curl -w` de `verificateur` a créé à la racine un fichier vide nommé `%{redirect_url}"`.
- Une première suppression par la session principale a échoué sans le signaler, à cause des guillemets passés entre PowerShell et WSL. Le fichier a été supprimé au second essai, après vérification qu'il était vide (0 octet, 12:01:42). Il n'a jamais été commité.

## Fichier(s) modifié(s)

- `src/Story/AppStory.php` — modifié (commité par l'utilisateur dans `6032551`)
- `tests/Story/AppStoryTest.php` — modifié (commité par l'utilisateur dans `6032551`)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_12-10_Harpe-chromatique-Camac.md` — créé

## Résumé des changements

- **Nouveau produit** : « Harpe chromatique Aurore Boréale 72 cordes », marque Camac. Prix 342 000 centimes (3 420 €), stock 2, active. Description : double rang de cordes croisées.
- **`AppStory::NB_PRODUITS`** passe à 38. Le test qui comptait les produits utilise désormais cette constante.
- **Nouveau test `testChaqueCoupleSousTypeMarqueEstRepresente`** : chaque couple marque × sous-type du fichier a au moins un produit. Le fichier donne les marques par famille pour les lyres, ukulélés et luths, et par sous-type pour les guitares et les harpes ; le test suit ce découpage.

## Raison

C'était le seul écart avec `Projet  Mediator (TI Mika).txt` relevé dans la fiche `2026-12-03_12-02` : Camac est listé pour les harpes chromatiques. L'utilisateur a demandé l'ajout.

## Vérification

Verdict de `verificateur` : **OK**.
- `lint:container`, `lint:twig` (4 fichiers), `lint:yaml` (32 fichiers) : OK.
- `php bin/phpunit` : 30 tests, 523 assertions, tous verts.
- `php -l` et `declare(strict_types=1);` : OK sur les deux fichiers.
- `doctrine:schema:validate` : OK.
- Contrôle SQL :
  - 38 produits ;
  - harpes : celtique (Camac 1, Dusty Strings 2), chromatique (Camac 1, Pleyel 1), classique (Camac 1, Salvi Harps 1) ;
  - 0 incohérence entre famille et sous-type ;
  - 0 marque provisoire.

Point ouvert : `verificateur` signale que « Aurore » pourrait évoquer une gamme réelle de Camac. Ce n'est pas vérifiable hors ligne. Même remarque pour « Mélusine » (harpe Dusty Strings des données de démo). Ces noms sont à confirmer ou à remplacer par des noms neutres.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise ».

## Message de commit proposé

```
docs: fiche et point de reprise après l'ajout de la harpe chromatique Camac
```
