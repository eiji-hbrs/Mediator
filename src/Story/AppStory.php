<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Enum\InstrumentFamily;
use App\Enum\InstrumentType as T;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Jeu de données de démo : comptes, catalogue d'instruments à corde pincée.
 *
 * COMPTES DE DÉMO — RÉSERVÉS AU DÉVELOPPEMENT ET AUX TESTS (mot de passe connu : « password ») :
 *  - admin@example.test  (ROLE_ADMIN)
 *  - client@example.test (ROLE_USER)
 * Ne jamais charger ces fixtures en préproduction ou en production.
 *
 * Aucune commande n'est créée : le statut d'une commande ne change que par le workflow
 * « order_process » (voir CLAUDE.md §4.3).
 *
 * Marques : celles du fichier « Projet Mediator (TI Mika) » ; les noms de modèles sont inventés.
 * Images : sources versionnées dans fixtures/images/ (générées par
 * fixtures/generate-demo-images.php), copiées dans public/uploads/products/ (ignoré par git).
 * Galeries : photos par sous-type et par vue dans fixtures/images/galerie/ (générées par
 * fixtures/generate-gallery-images.php), copiées sous le nom demo-galerie-<sous-type>-<vue>.jpg.
 * Références MED-<CODE>-<NNN> (numérotation par code, dans l'ordre du catalogue).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public const ADMIN_EMAIL = 'admin@example.test';
    public const CLIENT_EMAIL = 'client@example.test';
    public const NB_CLIENTS_ALEATOIRES = 10;
    public const NB_PRODUITS = 38;

    /** Ordre d'affichage des vues de galerie. */
    private const VUES = ['face' => 'vue de face', 'face2' => 'autre vue de face', 'profil' => 'vue de profil', 'detail' => 'détail'];

    /**
     * Catalogue : [sous-type, marque, nom, description, prix en centimes, stock, variante d'image générée de secours (1, 2 ou null), actif].
     * La famille se déduit du sous-type.
     *
     * @return list<array{T, string, string, string, int, int, int|null, bool}>
     */
    private static function catalogue(): array
    {
        return [
            // --- Lyres ---
            [T::Lyre4Cordes, 'Choroi', 'Lyre Calliope 4 cordes', "Petite lyre à 4 cordes en érable et épicéa, accordée en pentatonique. Légère et facile à tenir, idéale pour l'éveil musical et l'accompagnement du chant.", 11900, 10, 1, true],
            [T::Lyre7Cordes, 'Auris', 'Lyre Mnémosyne 7 cordes', "Lyre à 7 cordes en noyer, accordée en mode dorien, chevilles en bois. Un instrument d'étude fidèle à la tradition antique.", 18900, 8, 2, true],
            [T::Lyre7Cordes, 'Choroi', 'Lyre Thalie 7 cordes', 'Lyre à 7 cordes en bouleau et frêne, caisse bombée pour un son rond. Série limitée, actuellement épuisée.', 15900, 0, 1, true],
            [T::Lyre8Cordes, 'Gartner', "Lyre d'Orphée 8 cordes", 'Grande lyre à 8 cordes en noyer massif, cordes en boyau synthétique, étendue d\'une octave diatonique. Livrée avec housse matelassée.', 27500, 4, 2, true],

            // --- Ukulélés ---
            [T::UkuleleSoprano, 'Flight', 'Ukulélé soprano Alizé', 'Ukulélé soprano en acajou, 4 cordes en nylon, diapason de 34 cm, accordé sol-do-mi-la. Léger et facile à jouer pour débuter.', 4900, 25, 1, true],
            [T::UkuleleSoprano, 'Ohana', 'Ukulélé soprano Corail (ancien modèle)', 'Fin de série en tilleul, 4 cordes nylon, diapason de 34 cm. Retiré du catalogue.', 3900, 6, 1, false],
            [T::UkuleleConcert, 'Ohana', 'Ukulélé concert Lagon', 'Table en épicéa, fond et éclisses en acajou, 15 frettes, diapason de 38 cm. Cordes en fluorocarbone, son plus rond que le soprano.', 11900, 12, 2, true],
            [T::UkuleleConcert, 'Kala', 'Ukulélé concert électro-acoustique Vague', 'Ukulélé concert avec préampli et accordeur intégrés, pan coupé, table en épicéa massif, diapason de 38 cm.', 24000, 0, null, true],
            [T::UkuleleTenor, 'Kala', 'Ukulélé ténor Marée', 'Ukulélé ténor tout acacia massif, diapason de 43 cm, mécaniques à friction. Tessiture étendue, son chaleureux et ample.', 19900, 7, 1, true],
            [T::UkuleleBaryton, 'Flight', 'Ukulélé baryton Récif', 'Baryton accordé ré-sol-si-mi, diapason de 48 cm, table en cèdre. Tessiture proche de la guitare, idéal pour les guitaristes.', 22900, 4, 2, true],

            // --- Luths ---
            [T::LuthMedieval, 'Roosebeck', 'Luth médiéval Ménestrel', "Luth médiéval à 5 chœurs, caisse en côtes d'érable, table en épicéa, joué au plectre. Un instrument de troubadour fidèle aux XIIIe et XIVe siècles.", 45000, 3, 1, true],
            [T::LuthRenaissance, 'Le Luth Doré', 'Luth renaissance Dowland 8 chœurs', "Luth de la Renaissance à 8 chœurs, caisse en côtes d'érable ondé, rosace sculptée à la main. Diapason de 59 cm, accord en sol.", 89000, 2, 2, true],
            [T::LuthRenaissance, 'Muzikkon', 'Luth renaissance Elisabeth 6 chœurs', "Luth d'étude à 6 chœurs en tilleul et épicéa, vernis mat, diapason de 56 cm. Un premier luth renaissance accessible.", 54000, 0, null, true],
            [T::LuthBaroque, 'Muzikkon', 'Luth baroque Silvius 13 chœurs', 'Luth baroque à 13 chœurs, caisse en bois de prunier, double chevillier. Instrument de continuo et de répertoire du XVIIIe siècle, sur commande.', 179000, 1, 1, true],

            // --- Guitares classiques ---
            [T::GuitareClassique, 'Alhambra', 'Guitare classique Sérénade 4/4', 'Table en cèdre massif, fond et éclisses en acajou, touche en palissandre, diapason de 650 mm. Cordes en nylon.', 14900, 20, 1, true],
            [T::GuitareClassique, 'Alhambra', 'Guitare classique Andalouse', 'Table en épicéa massif, fond en cyprès, manche en cèdre, diapason de 650 mm. Son flamenco percutant.', 39900, 6, 2, true],
            [T::GuitareClassique, 'Ortega', 'Guitare classique 3/4 Élève', 'Format 3/4 pour jeunes musiciens, diapason de 580 mm, table en épicéa, finition satinée.', 9000, 14, null, true],
            [T::GuitareClassique, 'Ortega', 'Guitare classique Vieille Ville (retirée)', 'Ancien modèle en tilleul laminé, plus produit.', 7900, 5, 1, false],
            [T::GuitareClassique, 'Hanika', 'Guitare classique Concertiste', 'Table en épicéa double, fond et éclisses en palissandre des Indes, touche en ébène. Lutherie de concert.', 119000, 2, 1, true],
            [T::GuitareClassique, 'Hanika', 'Guitare classique Romance', 'Table en cèdre, éclisses en merisier, diapason de 650 mm, rosace marquetée. Très bon rapport qualité-prix.', 24900, 9, 2, true],

            // --- Guitares électriques ---
            [T::GuitareElectrique, 'Fender', 'Guitare électrique Aurore S', 'Corps en aulne, manche et touche en érable, 22 frettes, trois micros simple bobinage. Diapason de 648 mm.', 49900, 11, 1, true],
            [T::GuitareElectrique, 'Fender', 'Guitare électrique Rivage Pack Débutant', 'Guitare simple coupe, petit ampli de 10 W, câble et sangle. Tout pour commencer.', 29900, 18, null, true],
            [T::GuitareElectrique, 'Gibson', 'Guitare électrique Orage HH', 'Corps en acajou, table en érable flammé, deux humbuckers, chevalet fixe, diapason de 628 mm. Son épais et sustain long.', 89900, 5, 2, true],
            [T::GuitareElectrique, 'Gibson', 'Guitare électrique Minuit Semi-Hollow', 'Caisse semi-creuse en érable, deux micros à bobinage large, diapason de 628 mm. Idéale pour le jazz et le blues.', 119900, 3, 1, true],
            [T::GuitareElectrique, 'Schecter', 'Guitare électrique Éclair 7 cordes', 'Sept cordes, corps en tilleul, manche vissé en érable, deux micros haute sortie, diapason de 673 mm.', 79900, 0, 2, true],
            [T::GuitareElectrique, 'Schecter', 'Guitare électrique Prestige Custom', 'Corps en frêne marbré, manche en érable cuit, micros à aimants alnico, électronique câblée à la main. Série signature.', 149900, 1, 1, true],

            // --- Basses ---
            [T::Basse, 'Fender', 'Basse électrique Tempo 4 cordes', 'Corps en aulne, manche en érable, touche en palissandre, 20 frettes, diapason de 864 mm. Deux micros split.', 34900, 10, 1, true],
            [T::Basse, 'Fender', 'Basse électrique Pulsation 5 cordes', 'Cinq cordes avec si grave, corps en frêne, électronique active à deux bandes, diapason de 864 mm.', 69900, 6, 2, true],
            [T::Basse, 'Fender', 'Basse électrique Racine 120', 'Basse courte à 4 cordes, diapason de 762 mm, corps en bouleau. Légère et compacte. Retirée du catalogue.', 21900, 8, 2, false],
            [T::Basse, 'Music Man', 'Basse fretless Velours', 'Quatre cordes sans frettes, touche en ébène vernie, corps en acajou, micros à bobinage chaud. Pour les amateurs de glissandos.', 94900, 2, 1, true],
            [T::Basse, 'Music Man', 'Basse acoustique Contrebande', 'Basse acoustique électro-amplifiée, table en épicéa, diapason de 762 mm, cordes en nylon enroulé.', 54900, 0, null, true],

            // --- Harpes ---
            [T::HarpeClassique, 'Salvi Harps', 'Harpe à pédales Symphonie 47 cordes', 'Harpe de concert à pédales, 47 cordes, caisse en érable, mécanique à fourchettes à 7 pédales. Livraison par transporteur spécialisé.', 390000, 1, 2, true],
            [T::HarpeClassique, 'Camac', "Harpe d'étude Sylvestre 40 cordes", "Harpe classique d'étude à 40 cordes, mécanisme à pédales simplifié, hauteur de 150 cm. Pour élèves de conservatoire.", 198000, 0, null, true],
            [T::HarpeCeltique, 'Camac', 'Harpe celtique Brocéliande 22 cordes', "Harpe de 22 cordes en érable, leviers de demi-ton sur chaque corde, hauteur de 105 cm. Livrée avec clé d'accord.", 69000, 4, 1, true],
            [T::HarpeCeltique, 'Dusty Strings', 'Harpe celtique Écume 36 cordes', 'Harpe en noyer de 36 cordes, leviers, table en épicéa, hauteur de 140 cm. Cordes en nylon et boyau.', 189000, 2, 2, true],
            [T::HarpeCeltique, 'Dusty Strings', 'Harpe de voyage Mélusine 19 cordes', 'Petite harpe celtique en bouleau de 19 cordes à leviers, légère (3,5 kg), housse et sangle incluses.', 39000, 9, 1, true],
            [T::HarpeChromatique, 'Pleyel', 'Harpe chromatique Arc-en-ciel 66 cordes', 'Harpe chromatique à cordes croisées, une corde par demi-ton, sans pédales ni leviers. Table en épicéa, 66 cordes, hauteur de 160 cm.', 295000, 1, 1, true],
            [T::HarpeChromatique, 'Camac', 'Harpe chromatique Aurore Boréale 72 cordes', "Harpe chromatique à double rang de cordes croisées, 72 cordes accordées au demi-ton, sans pédales ni leviers. Caisse en érable, table en épicéa, hauteur de 165 cm. Livraison par transporteur spécialisé.", 342000, 2, 2, true],
        ];
    }

    /**
     * Pays d'origine (pays seul) par marque ; les marques absentes de la liste n'ont pas d'origine affichée
     * (doute sur la provenance réelle : on reste générique). Les modèles étant inventés, aucune affirmation
     * vérifiable n'est faite sur la marque réelle.
     *
     * @return array<string, string>
     */
    private static function origines(): array
    {
        return [
            'Choroi' => 'Allemagne', 'Auris' => 'Allemagne', 'Gartner' => 'Allemagne',
            'Flight' => 'Chine', 'Ohana' => 'Chine',
            'Le Luth Doré' => 'France', 'Alhambra' => 'Espagne', 'Hanika' => 'Allemagne',
            'Fender' => 'États-Unis', 'Gibson' => 'États-Unis', 'Schecter' => 'États-Unis', 'Music Man' => 'États-Unis',
            'Salvi Harps' => 'Italie', 'Camac' => 'France', 'Dusty Strings' => 'États-Unis', 'Pleyel' => 'France',
        ];
    }

    /**
     * Fiches enrichies par nom de produit : résumé, points forts (libellé => valeur), caractéristiques
     * (libellé => valeur) et nombre d'images de galerie (0 à 3). Cohérentes avec la description du catalogue.
     * Les produits absents de la liste, ou aux listes vides, illustrent l'état « fiche sobre ».
     *
     * @return array<string, array{resume: string, points: array<string, string>, caracs: array<string, string>, galerie: int}>
     */
    private static function fiches(): array
    {
        return [
            'Lyre Calliope 4 cordes' => [
                'resume' => "Petite lyre pentatonique à 4 cordes, légère et facile à tenir : l'éveil musical en douceur.",
                'points' => ['Cordes' => '4, accord pentatonique', 'Bois' => 'Érable et épicéa', 'Usage' => "Éveil musical et accompagnement du chant", 'Prise en main' => 'Légère, facile à tenir'],
                'caracs' => ['Nombre de cordes' => '4', 'Accord' => 'Pentatonique', 'Bois' => 'Érable et épicéa', 'Niveau' => 'Débutant, éveil musical', 'Prise en main' => 'Légère et facile à tenir'],
                'galerie' => 3,
            ],
            'Lyre Mnémosyne 7 cordes' => [
                'resume' => "Lyre d'étude à 7 cordes en noyer, accordée en mode dorien, fidèle à la tradition antique.",
                'points' => ['Cordes' => '7, mode dorien', 'Bois' => 'Noyer', 'Chevilles' => 'En bois', 'Inspiration' => 'Tradition antique'],
                'caracs' => ['Nombre de cordes' => '7', 'Accord' => 'Mode dorien', 'Bois' => 'Noyer', 'Chevilles' => 'Bois', 'Niveau' => "Instrument d'étude"],
                'galerie' => 2,
            ],
            'Lyre Thalie 7 cordes' => [
                'resume' => 'Lyre à 7 cordes à caisse bombée pour un son rond. Série limitée, actuellement épuisée.',
                'points' => ['Cordes' => '7', 'Bois' => 'Bouleau et frêne', 'Caisse' => 'Bombée, son rond', 'Série' => 'Limitée'],
                'caracs' => ['Nombre de cordes' => '7', 'Bois' => 'Bouleau et frêne', 'Caisse' => 'Bombée', 'Série' => 'Limitée', 'Disponibilité' => 'Actuellement épuisée'],
                'galerie' => 1,
            ],
            "Lyre d'Orphée 8 cordes" => [
                'resume' => "Grande lyre en noyer massif à 8 cordes, livrée avec housse matelassée.",
                'points' => ['Cordes' => '8, une octave diatonique', 'Bois' => 'Noyer massif', 'Cordage' => 'Boyau synthétique', 'Livrée avec' => 'Housse matelassée'],
                'caracs' => ['Nombre de cordes' => '8', 'Étendue' => 'Une octave diatonique', 'Bois' => 'Noyer massif', 'Cordage' => 'Boyau synthétique', 'Accessoire' => 'Housse matelassée'],
                'galerie' => 3,
            ],
            'Ukulélé soprano Alizé' => [
                'resume' => 'Ukulélé soprano en acajou, léger et facile à jouer pour débuter.',
                'points' => ['Taille' => 'Soprano, diapason de 34 cm', 'Bois' => 'Acajou', 'Cordes' => '4 en nylon', 'Accord' => 'Sol-do-mi-la'],
                'caracs' => ['Format' => 'Soprano', 'Bois' => 'Acajou', 'Diapason' => '34 cm', 'Nombre de cordes' => '4', 'Cordes' => 'Nylon', 'Accord' => 'Sol-do-mi-la'],
                'galerie' => 3,
            ],
            'Ukulélé soprano Corail (ancien modèle)' => [
                'resume' => 'Fin de série en tilleul, retiré du catalogue.',
                'points' => ['Taille' => 'Soprano, diapason de 34 cm', 'Bois' => 'Tilleul', 'Cordes' => '4 en nylon', 'Statut' => 'Fin de série'],
                'caracs' => ['Format' => 'Soprano', 'Bois' => 'Tilleul', 'Diapason' => '34 cm', 'Nombre de cordes' => '4', 'Cordes' => 'Nylon'],
                'galerie' => 1,
            ],
            'Ukulélé concert Lagon' => [
                'resume' => 'Ukulélé concert à table en épicéa et cordes en fluorocarbone, au son plus rond que le soprano.',
                'points' => ['Table' => 'Épicéa', 'Fond et éclisses' => 'Acajou', 'Cordes' => 'Fluorocarbone', 'Son' => 'Plus rond que le soprano'],
                'caracs' => ['Format' => 'Concert', 'Table' => 'Épicéa', 'Fond et éclisses' => 'Acajou', 'Frettes' => '15', 'Diapason' => '38 cm', 'Cordes' => 'Fluorocarbone'],
                'galerie' => 2,
            ],
            'Ukulélé concert électro-acoustique Vague' => [
                'resume' => 'Ukulélé concert électro-acoustique à pan coupé, avec préampli et accordeur intégrés.',
                'points' => ['Électronique' => 'Préampli et accordeur intégrés', 'Forme' => 'Pan coupé', 'Table' => 'Épicéa massif', 'Format' => 'Concert'],
                'caracs' => ['Format' => 'Concert', 'Table' => 'Épicéa massif', 'Diapason' => '38 cm', 'Électronique' => 'Préampli et accordeur intégrés', 'Forme' => 'Pan coupé'],
                'galerie' => 0,
            ],
            'Ukulélé ténor Marée' => [
                'resume' => 'Ukulélé ténor tout acacia massif, au son chaleureux et à la tessiture étendue.',
                'points' => ['Bois' => 'Tout acacia massif', 'Diapason' => '43 cm', 'Mécaniques' => 'À friction', 'Son' => 'Chaleureux et ample'],
                'caracs' => ['Format' => 'Ténor', 'Bois' => 'Acacia massif', 'Diapason' => '43 cm', 'Mécaniques' => 'À friction', 'Tessiture' => 'Étendue'],
                'galerie' => 3,
            ],
            'Ukulélé baryton Récif' => [
                'resume' => 'Baryton accordé ré-sol-si-mi, proche de la guitare : idéal pour les guitaristes.',
                'points' => ['Accord' => 'Ré-sol-si-mi', 'Diapason' => '48 cm', 'Table' => 'Cèdre', 'Public' => 'Guitaristes'],
                'caracs' => ['Format' => 'Baryton', 'Accord' => 'Ré-sol-si-mi', 'Diapason' => '48 cm', 'Table' => 'Cèdre', 'Tessiture' => 'Proche de la guitare'],
                'galerie' => 0,
            ],
            'Luth médiéval Ménestrel' => [
                'resume' => 'Luth à 5 chœurs joué au plectre, fidèle aux instruments de troubadour des XIIIe et XIVe siècles.',
                'points' => ['Chœurs' => '5', 'Jeu' => 'Au plectre', 'Époque' => 'XIIIe et XIVe siècles', 'Caisse' => "Côtes d'érable"],
                'caracs' => ['Nombre de chœurs' => '5', 'Caisse' => "Côtes d'érable", 'Table' => 'Épicéa', 'Jeu' => 'Au plectre', 'Époque' => 'XIIIe et XIVe siècles'],
                'galerie' => 3,
            ],
            'Luth renaissance Dowland 8 chœurs' => [
                'resume' => "Luth de la Renaissance à 8 chœurs, caisse en érable ondé et rosace sculptée à la main.",
                'points' => ['Chœurs' => '8', 'Caisse' => 'Érable ondé', 'Rosace' => 'Sculptée à la main', 'Accord' => 'En sol'],
                'caracs' => ['Nombre de chœurs' => '8', 'Caisse' => "Côtes d'érable ondé", 'Rosace' => 'Sculptée à la main', 'Diapason' => '59 cm', 'Accord' => 'En sol'],
                'galerie' => 2,
            ],
            'Luth renaissance Elisabeth 6 chœurs' => [
                'resume' => "Luth d'étude à 6 chœurs, un premier luth renaissance accessible.",
                'points' => ['Chœurs' => '6', 'Bois' => 'Tilleul et épicéa', 'Vernis' => 'Mat', 'Niveau' => "Luth d'étude"],
                'caracs' => ['Nombre de chœurs' => '6', 'Bois' => 'Tilleul et épicéa', 'Vernis' => 'Mat', 'Diapason' => '56 cm', 'Niveau' => "Étude"],
                'galerie' => 0,
            ],
            'Luth baroque Silvius 13 chœurs' => [
                'resume' => 'Luth baroque à 13 chœurs et double chevillier, pour le continuo et le répertoire du XVIIIe siècle.',
                'points' => ['Chœurs' => '13', 'Caisse' => 'Bois de prunier', 'Chevillier' => 'Double', 'Répertoire' => 'Continuo, XVIIIe siècle'],
                'caracs' => ['Nombre de chœurs' => '13', 'Caisse' => 'Bois de prunier', 'Chevillier' => 'Double', 'Répertoire' => 'Continuo et XVIIIe siècle', 'Disponibilité' => 'Sur commande'],
                'galerie' => 3,
            ],
            'Guitare classique Sérénade 4/4' => [
                'resume' => 'Guitare classique 4/4 à table en cèdre massif et cordes en nylon.',
                'points' => ['Table' => 'Cèdre massif', 'Touche' => 'Palissandre', 'Diapason' => '650 mm', 'Cordes' => 'Nylon'],
                'caracs' => ['Format' => '4/4', 'Table' => 'Cèdre massif', 'Fond et éclisses' => 'Acajou', 'Touche' => 'Palissandre', 'Diapason' => '650 mm', 'Cordes' => 'Nylon'],
                'galerie' => 2,
            ],
            'Guitare classique Andalouse' => [
                'resume' => 'Table en épicéa massif et fond en cyprès : un son flamenco percutant.',
                'points' => ['Table' => 'Épicéa massif', 'Fond' => 'Cyprès', 'Manche' => 'Cèdre', 'Son' => 'Flamenco percutant'],
                'caracs' => ['Table' => 'Épicéa massif', 'Fond' => 'Cyprès', 'Manche' => 'Cèdre', 'Diapason' => '650 mm', 'Style' => 'Flamenco'],
                'galerie' => 3,
            ],
            'Guitare classique 3/4 Élève' => [
                'resume' => 'Guitare 3/4 pour jeunes musiciens, table en épicéa et finition satinée.',
                'points' => [],
                'caracs' => [],
                'galerie' => 0,
            ],
            'Guitare classique Vieille Ville (retirée)' => [
                'resume' => 'Ancien modèle en tilleul laminé, plus produit.',
                'points' => ['Bois' => 'Tilleul laminé', 'Statut' => 'Plus produit', 'Format' => 'Guitare classique', 'Catalogue' => 'Retiré'],
                'caracs' => ['Bois' => 'Tilleul laminé', 'Format' => 'Guitare classique', 'Statut' => 'Ancien modèle, plus produit', 'Catalogue' => 'Retiré', 'Cordes' => 'Nylon'],
                'galerie' => 1,
            ],
            'Guitare classique Concertiste' => [
                'resume' => 'Lutherie de concert : table en épicéa double, fond et éclisses en palissandre des Indes.',
                'points' => ['Table' => 'Épicéa double', 'Fond et éclisses' => 'Palissandre des Indes', 'Touche' => 'Ébène', 'Gamme' => 'Lutherie de concert'],
                'caracs' => ['Table' => 'Épicéa double', 'Fond et éclisses' => 'Palissandre des Indes', 'Touche' => 'Ébène', 'Gamme' => 'Concert', 'Cordes' => 'Nylon'],
                'galerie' => 3,
            ],
            'Guitare classique Romance' => [
                'resume' => 'Table en cèdre, éclisses en merisier et rosace marquetée, très bon rapport qualité-prix.',
                'points' => ['Table' => 'Cèdre', 'Éclisses' => 'Merisier', 'Rosace' => 'Marquetée', 'Diapason' => '650 mm'],
                'caracs' => ['Table' => 'Cèdre', 'Éclisses' => 'Merisier', 'Rosace' => 'Marquetée', 'Diapason' => '650 mm', 'Cordes' => 'Nylon'],
                'galerie' => 1,
            ],
            'Guitare électrique Aurore S' => [
                'resume' => 'Guitare à corps en aulne et manche en érable, trois micros simple bobinage.',
                'points' => ['Corps' => 'Aulne', 'Manche et touche' => 'Érable', 'Micros' => '3 simple bobinage', 'Frettes' => '22'],
                'caracs' => ['Corps' => 'Aulne', 'Manche et touche' => 'Érable', 'Frettes' => '22', 'Micros' => 'Trois simple bobinage', 'Diapason' => '648 mm'],
                'galerie' => 3,
            ],
            'Guitare électrique Rivage Pack Débutant' => [
                'resume' => 'Guitare simple coupe, petit ampli de 10 W, câble et sangle : tout pour commencer.',
                'points' => [],
                'caracs' => [],
                'galerie' => 0,
            ],
            'Guitare électrique Orage HH' => [
                'resume' => 'Corps en acajou et table en érable flammé, deux humbuckers pour un son épais et un long sustain.',
                'points' => ['Corps' => 'Acajou', 'Table' => 'Érable flammé', 'Micros' => '2 humbuckers', 'Son' => 'Épais, sustain long'],
                'caracs' => ['Corps' => 'Acajou', 'Table' => 'Érable flammé', 'Micros' => 'Deux humbuckers', 'Chevalet' => 'Fixe', 'Diapason' => '628 mm'],
                'galerie' => 2,
            ],
            'Guitare électrique Minuit Semi-Hollow' => [
                'resume' => 'Caisse semi-creuse en érable, idéale pour le jazz et le blues.',
                'points' => ['Caisse' => 'Semi-creuse en érable', 'Micros' => '2 à bobinage large', 'Diapason' => '628 mm', 'Styles' => 'Jazz et blues'],
                'caracs' => ['Caisse' => 'Semi-creuse', 'Bois' => 'Érable', 'Micros' => 'Deux à bobinage large', 'Diapason' => '628 mm', 'Styles' => 'Jazz et blues'],
                'galerie' => 1,
            ],
            'Guitare électrique Éclair 7 cordes' => [
                'resume' => 'Sept cordes, corps en tilleul et manche vissé en érable, deux micros haute sortie.',
                'points' => ['Cordes' => '7', 'Corps' => 'Tilleul', 'Micros' => '2 haute sortie', 'Manche' => 'Érable, vissé'],
                'caracs' => ['Nombre de cordes' => '7', 'Corps' => 'Tilleul', 'Manche' => 'Érable, vissé', 'Micros' => 'Deux haute sortie', 'Diapason' => '673 mm'],
                'galerie' => 2,
            ],
            'Guitare électrique Prestige Custom' => [
                'resume' => 'Série signature : corps en frêne marbré, manche en érable cuit, électronique câblée à la main.',
                'points' => ['Corps' => 'Frêne marbré', 'Manche' => 'Érable cuit', 'Micros' => 'Aimants alnico', 'Électronique' => 'Câblée à la main'],
                'caracs' => ['Corps' => 'Frêne marbré', 'Manche' => 'Érable cuit', 'Micros' => 'Aimants alnico', 'Électronique' => 'Câblée à la main', 'Série' => 'Signature'],
                'galerie' => 3,
            ],
            'Basse électrique Tempo 4 cordes' => [
                'resume' => 'Basse 4 cordes à corps en aulne et manche en érable, deux micros split.',
                'points' => ['Cordes' => '4', 'Corps' => 'Aulne', 'Micros' => '2 split', 'Diapason' => '864 mm'],
                'caracs' => ['Nombre de cordes' => '4', 'Corps' => 'Aulne', 'Manche' => 'Érable', 'Touche' => 'Palissandre', 'Frettes' => '20', 'Diapason' => '864 mm'],
                'galerie' => 3,
            ],
            'Basse électrique Pulsation 5 cordes' => [
                'resume' => 'Cinq cordes avec si grave, électronique active à deux bandes.',
                'points' => ['Cordes' => '5, avec si grave', 'Corps' => 'Frêne', 'Électronique' => 'Active, 2 bandes', 'Diapason' => '864 mm'],
                'caracs' => ['Nombre de cordes' => '5', 'Corps' => 'Frêne', 'Électronique' => 'Active à deux bandes', 'Diapason' => '864 mm', 'Type' => 'Basse électrique'],
                'galerie' => 2,
            ],
            'Basse électrique Racine 120' => [
                'resume' => 'Basse courte, légère et compacte. Retirée du catalogue.',
                'points' => ['Cordes' => '4', 'Diapason' => '762 mm (basse courte)', 'Corps' => 'Bouleau', 'Poids' => 'Léger et compacte'],
                'caracs' => ['Nombre de cordes' => '4', 'Diapason' => '762 mm', 'Corps' => 'Bouleau', 'Format' => 'Basse courte', 'Catalogue' => 'Retirée'],
                'galerie' => 1,
            ],
            'Basse fretless Velours' => [
                'resume' => 'Quatre cordes sans frettes, touche en ébène vernie : pour les amateurs de glissandos.',
                'points' => ['Cordes' => '4', 'Frettes' => 'Aucune (fretless)', 'Touche' => 'Ébène vernie', 'Corps' => 'Acajou'],
                'caracs' => ['Nombre de cordes' => '4', 'Frettes' => 'Aucune', 'Touche' => 'Ébène vernie', 'Corps' => 'Acajou', 'Micros' => 'Bobinage chaud'],
                'galerie' => 2,
            ],
            'Basse acoustique Contrebande' => [
                'resume' => 'Basse acoustique électro-amplifiée à table en épicéa et cordes en nylon enroulé.',
                'points' => ['Type' => 'Acoustique électro-amplifiée', 'Table' => 'Épicéa', 'Cordes' => 'Nylon enroulé', 'Diapason' => '762 mm'],
                'caracs' => ['Type' => 'Acoustique électro-amplifiée', 'Table' => 'Épicéa', 'Cordes' => 'Nylon enroulé', 'Diapason' => '762 mm', 'Famille' => 'Basse'],
                'galerie' => 0,
            ],
            'Harpe à pédales Symphonie 47 cordes' => [
                'resume' => 'Harpe de concert à 47 cordes et 7 pédales, livrée par transporteur spécialisé.',
                'points' => ['Cordes' => '47', 'Pédales' => '7, mécanique à fourchettes', 'Caisse' => 'Érable', 'Usage' => 'Concert'],
                'caracs' => ['Nombre de cordes' => '47', 'Pédales' => '7', 'Mécanique' => 'À fourchettes', 'Caisse' => 'Érable', 'Livraison' => 'Transporteur spécialisé'],
                'galerie' => 3,
            ],
            "Harpe d'étude Sylvestre 40 cordes" => [
                'resume' => "Harpe classique d'étude pour élèves de conservatoire, à mécanisme à pédales simplifié.",
                'points' => ['Cordes' => '40', 'Mécanisme' => 'Pédales simplifié', 'Hauteur' => '150 cm', 'Public' => 'Élèves de conservatoire'],
                'caracs' => ['Nombre de cordes' => '40', 'Mécanisme' => 'Pédales simplifié', 'Hauteur' => '150 cm', 'Niveau' => 'Étude', 'Famille' => 'Harpe classique'],
                'galerie' => 0,
            ],
            'Harpe celtique Brocéliande 22 cordes' => [
                'resume' => "Harpe celtique de 22 cordes en érable, avec leviers de demi-ton et clé d'accord.",
                'points' => ['Cordes' => '22', 'Leviers' => 'De demi-ton sur chaque corde', 'Bois' => 'Érable', 'Hauteur' => '105 cm'],
                'caracs' => ['Nombre de cordes' => '22', 'Leviers' => 'Demi-ton, sur chaque corde', 'Bois' => 'Érable', 'Hauteur' => '105 cm', 'Accessoire' => "Clé d'accord"],
                'galerie' => 2,
            ],
            'Harpe celtique Écume 36 cordes' => [
                'resume' => 'Harpe celtique en noyer de 36 cordes à leviers, table en épicéa.',
                'points' => ['Cordes' => '36', 'Bois' => 'Noyer', 'Table' => 'Épicéa', 'Hauteur' => '140 cm'],
                'caracs' => ['Nombre de cordes' => '36', 'Bois' => 'Noyer', 'Table' => 'Épicéa', 'Leviers' => 'Oui', 'Hauteur' => '140 cm', 'Cordes' => 'Nylon et boyau'],
                'galerie' => 3,
            ],
            'Harpe de voyage Mélusine 19 cordes' => [
                'resume' => 'Petite harpe celtique à leviers, légère (3,5 kg), housse et sangle incluses.',
                'points' => ['Cordes' => '19, à leviers', 'Bois' => 'Bouleau', 'Poids' => '3,5 kg', 'Fournie avec' => 'Housse et sangle'],
                'caracs' => ['Nombre de cordes' => '19', 'Bois' => 'Bouleau', 'Leviers' => 'Oui', 'Poids' => '3,5 kg', 'Accessoires' => 'Housse et sangle'],
                'galerie' => 1,
            ],
            'Harpe chromatique Arc-en-ciel 66 cordes' => [
                'resume' => 'Harpe chromatique à cordes croisées, une corde par demi-ton, sans pédales ni leviers.',
                'points' => ['Cordes' => '66, croisées', 'Accord' => 'Une corde par demi-ton', 'Mécanique' => 'Sans pédales ni leviers', 'Table' => 'Épicéa'],
                'caracs' => ['Nombre de cordes' => '66', 'Disposition' => 'Cordes croisées', 'Accord' => 'Une corde par demi-ton', 'Table' => 'Épicéa', 'Hauteur' => '160 cm'],
                'galerie' => 3,
            ],
            'Harpe chromatique Aurore Boréale 72 cordes' => [
                'resume' => 'Harpe chromatique à double rang de cordes croisées, 72 cordes accordées au demi-ton.',
                'points' => ['Cordes' => '72, double rang croisé', 'Accord' => 'Au demi-ton', 'Mécanique' => 'Sans pédales ni leviers', 'Caisse' => 'Érable'],
                'caracs' => ['Nombre de cordes' => '72', 'Disposition' => 'Double rang de cordes croisées', 'Caisse' => 'Érable', 'Table' => 'Épicéa', 'Hauteur' => '165 cm', 'Livraison' => 'Transporteur spécialisé'],
                'galerie' => 2,
            ],
        ];
    }

    public function build(): void
    {
        UserFactory::new()->admin()->create([
            'email' => self::ADMIN_EMAIL,
            'firstName' => 'Adèle',
            'lastName' => 'Administratrice',
        ]);
        UserFactory::createOne([
            'email' => self::CLIENT_EMAIL,
            'firstName' => 'Clément',
            'lastName' => 'Client',
        ]);
        UserFactory::createMany(self::NB_CLIENTS_ALEATOIRES);

        $this->copierImages();

        $compteurs = [];
        $fiches = self::fiches();
        $origines = self::origines();

        foreach (self::catalogue() as [$type, $marque, $nom, $description, $prix, $stock, $image, $actif]) {
            $code = self::codeReference($type);
            $compteurs[$code] = ($compteurs[$code] ?? 0) + 1;
            $fiche = $fiches[$nom] ?? ['resume' => null, 'points' => [], 'caracs' => [], 'galerie' => 0];
            // Image principale : toujours une photo Stitch (face du sous-type ; voir imagePrincipale()).
            $imageFilename = self::imagePrincipale($type);
            $nbGalerie = $fiche['galerie'];

            ProductFactory::new()
                ->afterInstantiate(function (Product $produit) use ($type, $nom, $nbGalerie, $imageFilename): void {
                    foreach (self::vuesGalerie($type, $nbGalerie, $imageFilename) as $position => $vue) {
                        $produit->addImage(
                            (new ProductImage())
                                ->setImageFilename(self::nomGalerie($type, $vue))
                                ->setAlt(sprintf('%s — %s', $nom, self::VUES[$vue]))
                                ->setPosition($position),
                        );
                    }
                })
                ->create([
                    'name' => $nom,
                    'description' => $description,
                    'instrumentType' => $type,
                    'brand' => $marque,
                    'priceInCents' => $prix,
                    'stock' => $stock,
                    'imageFilename' => $imageFilename,
                    'isActive' => $actif,
                    'reference' => sprintf('MED-%s-%03d', $code, $compteurs[$code]),
                    'summary' => $fiche['resume'],
                    'origin' => $origines[$marque] ?? null,
                    'highlights' => self::paires($fiche['points']),
                    'specifications' => self::paires($fiche['caracs']),
                ]);
        }
    }

    /** Code à trois lettres de la référence. */
    private static function codeReference(T $type): string
    {
        return match ($type->family()) {
            InstrumentFamily::Lyre => 'LYR',
            InstrumentFamily::Ukulele => 'UKU',
            InstrumentFamily::Luth => 'LUT',
            InstrumentFamily::GuitareClassique => 'GCL',
            InstrumentFamily::GuitareElectrique => 'GEL',
            InstrumentFamily::Basse => 'BAS',
            InstrumentFamily::Harpe => 'HAR',
        };
    }

    /**
     * @param array<string, string> $associatif
     *
     * @return list<array{label: string, value: string}>
     */
    private static function paires(array $associatif): array
    {
        $paires = [];
        foreach ($associatif as $libelle => $valeur) {
            $paires[] = ['label' => $libelle, 'value' => $valeur];
        }

        return $paires;
    }

    /**
     * Vues photo disponibles pour le sous-type, dans l'ordre d'affichage.
     *
     * @return list<string>
     */
    private static function vuesDisponibles(T $type): array
    {
        $vues = [];
        foreach (array_keys(self::VUES) as $vue) {
            if (is_file(dirname(__DIR__, 2).'/fixtures/images/galerie/'.sprintf('%s-%s.jpg', $type->value, $vue))) {
                $vues[] = $vue;
            }
        }

        return $vues;
    }

    /**
     * Nom du fichier d'image principale (toujours une photo Stitch, jamais une vignette générée) :
     * vue « face » du sous-type ; harpe celtique : « profil » (trois-quarts face) ; sans vue de face
     * (guitare classique, luth renaissance, ukulélé concert) : « detail » du sous-type ; ukulélé
     * baryton (aucune photo propre) : « face2 » du ténor.
     */
    private static function imagePrincipale(T $type): string
    {
        if (T::UkuleleBaryton === $type) {
            return self::nomGalerie(T::UkuleleTenor, 'face2');
        }
        $vues = self::vuesDisponibles($type);
        foreach (T::HarpeCeltique === $type ? ['profil'] : ['face', 'detail'] as $vue) {
            if (in_array($vue, $vues, true)) {
                return self::nomGalerie($type, $vue);
            }
        }

        throw new \LogicException(sprintf('Aucune photo exploitable pour le sous-type « %s ».', $type->value));
    }

    /**
     * Vues de galerie du sous-type (au plus $nombre), sans la photo de l'image principale.
     *
     * @return list<string>
     */
    private static function vuesGalerie(T $type, int $nombre, string $principale): array
    {
        $vues = array_values(array_filter(self::vuesDisponibles($type), fn (string $v): bool => self::nomGalerie($type, $v) !== $principale));

        return array_slice($vues, 0, $nombre);
    }

    private static function nomGalerie(T $type, string $vue): string
    {
        return sprintf('demo-galerie-%s-%s.jpg', $type->value, $vue);
    }

    private static function nomImage(InstrumentFamily $famille, int $variante): string
    {
        return sprintf('demo-%s-%d.jpg', $famille->value, $variante);
    }

    /** Copie fixtures/images/<famille>-<n>.jpg vers public/uploads/products/demo-<famille>-<n>.jpg. */
    private function copierImages(): void
    {
        $racine = dirname(__DIR__, 2);
        $destination = $racine.'/public/uploads/products';
        $filesystem = new Filesystem();
        $filesystem->mkdir($destination);

        foreach (InstrumentFamily::cases() as $famille) {
            foreach ([1, 2] as $variante) {
                $filesystem->copy(
                    sprintf('%s/fixtures/images/%s-%d.jpg', $racine, $famille->value, $variante),
                    $destination.'/'.self::nomImage($famille, $variante),
                    true,
                );
            }
        }

        // Galeries : fixtures/images/galerie/<sous-type>-<vue>.jpg => demo-galerie-<sous-type>-<vue>.jpg.
        foreach (glob($racine.'/fixtures/images/galerie/*.jpg') ?: [] as $source) {
            $filesystem->copy($source, $destination.'/demo-galerie-'.basename($source), true);
        }
    }
}
