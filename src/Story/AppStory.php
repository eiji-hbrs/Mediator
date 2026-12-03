<?php

declare(strict_types=1);

namespace App\Story;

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
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public const ADMIN_EMAIL = 'admin@example.test';
    public const CLIENT_EMAIL = 'client@example.test';
    public const NB_CLIENTS_ALEATOIRES = 10;
    public const NB_PRODUITS = 38;

    /**
     * Catalogue : [sous-type, marque, nom, description, prix en centimes, stock, variante d'image (1, 2 ou null), actif].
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

        foreach (self::catalogue() as [$type, $marque, $nom, $description, $prix, $stock, $image, $actif]) {
            ProductFactory::createOne([
                'name' => $nom,
                'description' => $description,
                'instrumentType' => $type,
                'brand' => $marque,
                'priceInCents' => $prix,
                'stock' => $stock,
                'imageFilename' => null === $image ? null : self::nomImage($type->family(), $image),
                'isActive' => $actif,
            ]);
        }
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
    }
}
