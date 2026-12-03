<?php

declare(strict_types=1);

namespace App\Story;

use App\Enum\InstrumentFamily as F;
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
 * Images : sources versionnées dans fixtures/images/ (générées par
 * fixtures/generate-demo-images.php), copiées dans public/uploads/products/ (ignoré par git).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public const ADMIN_EMAIL = 'admin@example.test';
    public const CLIENT_EMAIL = 'client@example.test';
    public const NB_CLIENTS_ALEATOIRES = 10;

    /**
     * Catalogue : [famille, nom, description, prix en centimes, stock, variante d'image (1, 2 ou null), actif].
     *
     * @return list<array{F, string, string, int, int, int|null, bool}>
     */
    private static function catalogue(): array
    {
        return [
            // --- Lyres ---
            [F::Lyre, 'Lyre de table Calliope', "Lyre à 16 cordes en érable et épicéa, accordée en diatonique. Caisse légère, idéale pour l'accompagnement du chant.", 18900, 8, 1, true],
            [F::Lyre, "Lyre d'Orphée 24 cordes", 'Grande lyre en noyer massif à 24 cordes en boyau synthétique, étendue de trois octaves. Livrée avec housse matelassée.', 32000, 3, 2, true],
            [F::Lyre, "Lyre d'étude Mnémosyne", 'Petite lyre à 7 cordes en bouleau, parfaite pour découvrir l\'instrument. Accordage par chevilles en bois.', 8900, 15, 1, true],
            [F::Lyre, 'Lyre ancienne Thalie', 'Reproduction d\'une lyre à 10 cordes en bois de rose et frêne. Série limitée, actuellement épuisée.', 27500, 0, 2, true],

            // --- Ukulélés ---
            [F::Ukulele, 'Ukulélé soprano Alizé', 'Ukulélé soprano en acajou, 4 cordes en nylon, diapason de 34 cm. Léger et facile à jouer pour débuter.', 4900, 25, 1, true],
            [F::Ukulele, 'Ukulélé concert Lagon', 'Table en épicéa, fond et éclisses en acajou, 15 frettes, diapason de 38 cm. Cordes en fluorocarbone.', 11900, 12, 2, true],
            [F::Ukulele, 'Ukulélé ténor Marée', 'Ukulélé ténor tout acacia massif, diapason de 43 cm, mécaniques à friction. Son chaleureux et ample.', 19900, 7, 1, true],
            [F::Ukulele, 'Ukulélé baryton Récif', 'Baryton accordé ré-sol-si-mi, diapason de 48 cm, table en cèdre. Un pont idéal pour les guitaristes.', 22900, 4, 2, true],
            [F::Ukulele, 'Ukulélé électro-acoustique Vague', 'Ukulélé concert avec préampli et accordeur intégrés, pan coupé, table en épicéa massif.', 24000, 0, null, true],
            [F::Ukulele, 'Ukulélé soprano Corail (ancien modèle)', 'Fin de série en tilleul, 4 cordes nylon. Retiré du catalogue.', 3900, 6, 1, false],

            // --- Luths ---
            [F::Luth, 'Luth renaissance 8 chœurs Dowland', "Luth à 8 chœurs, caisse en côtes d'érable ondé, table en épicéa, rosace sculptée à la main. Diapason de 59 cm.", 89000, 2, 1, true],
            [F::Luth, 'Oud arabe Samarcande', 'Oud à 11 cordes (5 chœurs doubles et une corde grave), caisse en noyer, sillet en os. Fabrication artisanale.', 64500, 3, 2, true],
            [F::Luth, 'Théorbe de voyage Basilic', 'Théorbe à 14 chœurs, manche double, caisse en bois de prunier. Instrument pour continuo baroque, sur commande.', 179000, 1, 1, true],
            [F::Luth, "Luth d'étude Ménestrel", 'Luth à 6 chœurs en tilleul et épicéa, vernis mat, diapason de 56 cm. Un premier luth accessible.', 45000, 0, null, true],

            // --- Guitares classiques ---
            [F::GuitareClassique, 'Guitare classique Sérénade 4/4', 'Table en cèdre massif, fond et éclisses en acajou, touche en palissandre, diapason de 650 mm. Cordes en nylon.', 14900, 20, 1, true],
            [F::GuitareClassique, 'Guitare classique Andalouse', 'Table en épicéa massif, fond en cyprès, manche en cèdre, diapason de 650 mm. Son flamenco percutant.', 39900, 6, 2, true],
            [F::GuitareClassique, 'Guitare classique Concertiste', 'Table en épicéa double, fond et éclisses en palissandre des Indes, touche en ébène. Lutherie de concert.', 119000, 2, 1, true],
            [F::GuitareClassique, 'Guitare classique 3/4 Élève', 'Format 3/4 pour jeunes musiciens, diapason de 580 mm, table en épicéa, finition satinée.', 9000, 14, null, true],
            [F::GuitareClassique, 'Guitare classique Romance', 'Table en cèdre, éclisses en merisier, diapason de 650 mm, rosace marquetée. Très bon rapport qualité-prix.', 24900, 9, 2, true],
            [F::GuitareClassique, 'Guitare classique Vieille Ville (retirée)', 'Ancien modèle en tilleul laminé, plus produit.', 7900, 5, 1, false],

            // --- Guitares électriques ---
            [F::GuitareElectrique, 'Guitare électrique Aurore S', 'Corps en aulne, manche et touche en érable, 22 frettes, trois micros simple bobinage. Diapason de 648 mm.', 49900, 11, 1, true],
            [F::GuitareElectrique, 'Guitare électrique Orage HH', 'Corps en acajou, table en érable flammé, deux humbuckers, chevalet fixe, diapason de 628 mm. Son épais et sustain long.', 89900, 5, 2, true],
            [F::GuitareElectrique, 'Guitare électrique Minuit Semi-Hollow', 'Caisse semi-creuse en érable, deux micros à bobinage large, diapason de 628 mm. Idéale pour le jazz et le blues.', 119900, 3, 1, true],
            [F::GuitareElectrique, 'Guitare électrique Éclair 7 cordes', 'Sept cordes, corps en tilleul, manche vissé en érable, deux micros haute sortie, diapason de 673 mm.', 79900, 0, 2, true],
            [F::GuitareElectrique, 'Guitare électrique Rivage Pack Débutant', 'Guitare simple coupe, petit ampli de 10 W, câble et sangle. Tout pour commencer.', 29900, 18, null, true],
            [F::GuitareElectrique, 'Guitare électrique Prestige Custom', 'Corps en frêne marbré, manche en érable cuit, micros à aimants alnico, électronique câblée à la main. Série signature.', 149900, 1, 1, true],

            // --- Basses ---
            [F::Basse, 'Basse électrique Tempo 4 cordes', 'Corps en aulne, manche en érable, touche en palissandre, 20 frettes, diapason de 864 mm. Deux micros split.', 34900, 10, 1, true],
            [F::Basse, 'Basse électrique Pulsation 5 cordes', 'Cinq cordes avec si grave, corps en frêne, électronique active à deux bandes, diapason de 864 mm.', 69900, 6, 2, true],
            [F::Basse, 'Basse fretless Velours', 'Quatre cordes sans frettes, touche en ébène vernie, corps en acajou, micros à bobinage chaud. Pour les amateurs de glissandos.', 94900, 2, 1, true],
            [F::Basse, 'Basse acoustique Contrebande', 'Basse acoustique électro-amplifiée, table en épicéa, diapason de 762 mm, cordes en nylon enroulé.', 54900, 0, null, true],
            [F::Basse, 'Basse électrique Racine 120', 'Basse courte à 4 cordes, diapason de 762 mm, corps en bouleau. Légère et compacte. Retirée du catalogue.', 21900, 8, 2, false],

            // --- Harpes ---
            [F::Harpe, 'Harpe celtique Brocéliande 22 cordes', "Harpe de 22 cordes en érable, leviers de demi-ton sur chaque corde, hauteur de 105 cm. Livrée avec clé d'accord.", 69000, 4, 1, true],
            [F::Harpe, 'Harpe celtique Écume 36 cordes', 'Harpe en noyer de 36 cordes, leviers, table en épicéa, hauteur de 140 cm. Cordes en nylon et boyau.', 189000, 2, 2, true],
            [F::Harpe, 'Harpe de voyage Mélusine 19 cordes', 'Petite harpe en bouleau de 19 cordes, légère (3,5 kg), housse et sangle incluses.', 39000, 9, 1, true],
            [F::Harpe, 'Harpe à pédales Symphonie 47 cordes', 'Harpe de concert à pédales, 47 cordes, caisse en érable, mécanique à fourchettes. Livraison par transporteur spécialisé.', 390000, 1, 2, true],
            [F::Harpe, "Harpe d'étude Sylvestre 26 cordes", 'Harpe de 26 cordes en hêtre, hauteur de 120 cm, leviers de demi-ton. Pour élèves de conservatoire.', 98000, 0, null, true],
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

        foreach (self::catalogue() as [$famille, $nom, $description, $prix, $stock, $image, $actif]) {
            ProductFactory::createOne([
                'name' => $nom,
                'description' => $description,
                'instrumentFamily' => $famille,
                'priceInCents' => $prix,
                'stock' => $stock,
                'imageFilename' => null === $image ? null : self::nomImage($famille, $image),
                'isActive' => $actif,
            ]);
        }
    }

    private static function nomImage(F $famille, int $variante): string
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

        foreach (F::cases() as $famille) {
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
