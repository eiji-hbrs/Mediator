<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Enum\InstrumentType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Fiche produit enrichie (ADR 0004) : validation et normalisation, sans base de données. */
final class ProductFicheEnrichieTest extends KernelTestCase
{
    private function produit(): Product
    {
        return (new Product())
            ->setName('Harpe de test')
            ->setReference('TST-001')
            ->setDescription('Description de test.')
            ->setInstrumentType(InstrumentType::HarpeCeltique)
            ->setBrand('Camac')
            ->setPriceInCents(10000)
            ->setStock(1);
    }

    /** @return list<string> */
    private function chemins(Product $produit): array
    {
        $chemins = [];
        foreach (self::getContainer()->get(ValidatorInterface::class)->validate($produit) as $violation) {
            $chemins[] = $violation->getPropertyPath();
        }

        return $chemins;
    }

    private function image(string $nom, int $position = 0): ProductImage
    {
        return (new ProductImage())->setImageFilename($nom)->setPosition($position);
    }

    // ---- Galerie -----------------------------------------------------------------

    public function testCinqImagesDeGalerieSontAcceptees(): void
    {
        $produit = $this->produit();
        for ($i = 1; $i <= Product::MAX_GALLERY_IMAGES; ++$i) {
            $produit->addImage($this->image("g$i.jpg", $i));
        }

        self::assertSame([], $this->chemins($produit), 'Cinq images de galerie sont autorisées.');
    }

    public function testSixImagesDeGalerieSontRefusees(): void
    {
        $produit = $this->produit();
        for ($i = 1; $i <= Product::MAX_GALLERY_IMAGES + 1; ++$i) {
            $produit->addImage($this->image("g$i.jpg", $i));
        }

        self::assertContains('images', $this->chemins($produit), 'Une sixième image doit être refusée.');
    }

    public function testUneImageInvalideDeLaGalerieEstSignalee(): void
    {
        $produit = $this->produit()->addImage(new ProductImage());

        self::assertContains('images[0].imageFile', $this->chemins($produit), 'La validation doit descendre dans les images.');
    }

    public function testAddImageLieLeProduitEtIgnoreLesDoublons(): void
    {
        $produit = $this->produit();
        $image = $this->image('a.jpg');

        $produit->addImage($image)->addImage($image);

        self::assertSame($produit, $image->getProduct(), 'addImage() doit lier l\'image au produit.');
        self::assertCount(1, $produit->getImages(), 'La même image ne doit pas être ajoutée deux fois.');
    }

    public function testRemoveImageRetireLImageDeLaCollection(): void
    {
        $produit = $this->produit();
        $image = $this->image('a.jpg');
        $produit->addImage($image)->removeImage($image);

        self::assertCount(0, $produit->getImages());
    }

    // ---- getGalleryFilenames -----------------------------------------------------

    public function testLaGaleriePlaceLImagePrincipaleEnPremierPuisLOrdreDesImages(): void
    {
        $produit = $this->produit()->setImageFilename('principale.jpg');
        $produit->addImage($this->image('b.jpg', 1))->addImage($this->image('c.jpg', 2));

        self::assertSame(['principale.jpg', 'b.jpg', 'c.jpg'], $produit->getGalleryFilenames());
    }

    public function testLaGalerieNeRepetePasLImagePrincipale(): void
    {
        $produit = $this->produit()->setImageFilename('principale.jpg');
        $produit->addImage($this->image('principale.jpg', 1))->addImage($this->image('b.jpg', 2))->addImage($this->image('b.jpg', 3));

        self::assertSame(['principale.jpg', 'b.jpg'], $produit->getGalleryFilenames(), 'Les doublons sont retirés, liste réindexée.');
    }

    public function testLaGalerieSansImagePrincipale(): void
    {
        $produit = $this->produit();
        $produit->addImage($this->image('b.jpg', 1))->addImage($this->image('c.jpg', 2));

        self::assertSame(['b.jpg', 'c.jpg'], $produit->getGalleryFilenames());
    }

    public function testLaGalerieDUnProduitSansAucuneImageEstVide(): void
    {
        self::assertSame([], $this->produit()->getGalleryFilenames());
        self::assertSame([], $this->produit()->setImageFilename('')->getGalleryFilenames(), 'Un nom vide est ignoré.');
    }

    // ---- Référence ---------------------------------------------------------------

    /** @return iterable<string, array{string, string}> */
    public static function referencesNormalisees(): iterable
    {
        yield 'minuscules' => ['med-lyr-007', 'MED-LYR-007'];
        yield 'espaces autour' => ['  med-lyr-007  ', 'MED-LYR-007'];
        yield 'espaces internes retirés' => ['med lyr 007', 'MEDLYR007'];
        yield 'tabulation' => ["med\t-1", 'MED-1'];
    }

    #[DataProvider('referencesNormalisees')]
    public function testLaReferenceEstNormalisee(string $saisie, string $attendu): void
    {
        self::assertSame($attendu, (new Product())->setReference($saisie)->getReference());
    }

    /** @return iterable<string, array{string}> */
    public static function referencesInvalides(): iterable
    {
        yield 'souligné' => ['MED_LYR'];
        yield 'tiret initial' => ['-MED'];
        yield 'tiret final' => ['MED-'];
        yield 'double tiret' => ['MED--LYR'];
        yield 'accent' => ['MÉD-1'];
        yield 'point' => ['MED.1'];
        yield 'vide' => [''];
        yield 'seulement des espaces' => ['   '];
        yield 'deux caractères' => ['AB'];
        yield '33 caractères' => [str_repeat('A', 33)];
    }

    #[DataProvider('referencesInvalides')]
    public function testUneReferenceInvalideEstRefusee(string $saisie): void
    {
        self::assertContains('reference', $this->chemins($this->produit()->setReference($saisie)), sprintf('« %s » doit être refusée.', $saisie));
    }

    /** @return iterable<string, array{string}> */
    public static function referencesValides(): iterable
    {
        yield '3 caractères' => ['ABC'];
        yield '32 caractères' => [str_repeat('A', 32)];
        yield 'avec tirets' => ['MED-LYR-007'];
        yield 'chiffres seuls' => ['123'];
    }

    #[DataProvider('referencesValides')]
    public function testUneReferenceValideEstAcceptee(string $saisie): void
    {
        self::assertNotContains('reference', $this->chemins($this->produit()->setReference($saisie)), sprintf('« %s » doit être acceptée.', $saisie));
    }

    // ---- summary / origin --------------------------------------------------------

    public function testLeResumeEstBorneA200Caracteres(): void
    {
        self::assertNotContains('summary', $this->chemins($this->produit()->setSummary(str_repeat('a', 200))));
        self::assertContains('summary', $this->chemins($this->produit()->setSummary(str_repeat('a', 201))), '201 caractères doit être refusé.');
    }

    public function testLOrigineEstBorneeA120Caracteres(): void
    {
        self::assertNotContains('origin', $this->chemins($this->produit()->setOrigin(str_repeat('a', 120))));
        self::assertContains('origin', $this->chemins($this->produit()->setOrigin(str_repeat('a', 121))), '121 caractères doit être refusé.');
    }

    public function testResumeEtOrigineVidesDeviennentNull(): void
    {
        $produit = $this->produit()->setSummary('')->setOrigin('   ');

        self::assertNull($produit->getSummary());
        self::assertNull($produit->getOrigin());
        self::assertNull($produit->setSummary(null)->getSummary());
        self::assertSame('Italie', $produit->setOrigin('  Italie ')->getOrigin(), 'Les espaces autour sont retirés.');
    }

    // ---- highlights / specifications ---------------------------------------------

    /** @return iterable<string, array{string, int, int, int}> propriété, nombre max, longueur max du libellé, de la valeur */
    public static function listesDePaires(): iterable
    {
        yield 'points forts' => ['highlights', Product::MAX_HIGHLIGHTS, 40, 120];
        yield 'caractéristiques' => ['specifications', Product::MAX_SPECIFICATIONS, 60, 255];
    }

    /** @param list<mixed> $paires */
    private function avecPaires(string $propriete, array $paires): Product
    {
        $produit = $this->produit();

        return 'highlights' === $propriete ? $produit->setHighlights($paires) : $produit->setSpecifications($paires);
    }

    /** @return list<array{label: string, value: string}> */
    private function paires(int $nombre): array
    {
        $paires = [];
        for ($i = 1; $i <= $nombre; ++$i) {
            $paires[] = ['label' => "Libellé $i", 'value' => "Valeur $i"];
        }

        return $paires;
    }

    #[DataProvider('listesDePaires')]
    public function testLeNombreDePairesEstBorne(string $propriete, int $max, int $maxLibelle, int $maxValeur): void
    {
        self::assertNotContains($propriete, $this->chemins($this->avecPaires($propriete, $this->paires($max))), "$max paires sont autorisées.");
        self::assertContains($propriete, $this->chemins($this->avecPaires($propriete, $this->paires($max + 1))), ($max + 1).' paires doivent être refusées.');
    }

    public function testSeptPointsFortsEtVingtEtUneCaracteristiquesSontRefuses(): void
    {
        self::assertContains('highlights', $this->chemins($this->produit()->setHighlights($this->paires(7))));
        self::assertContains('specifications', $this->chemins($this->produit()->setSpecifications($this->paires(21))));
    }

    #[DataProvider('listesDePaires')]
    public function testLesLongueursDuLibelleEtDeLaValeurSontBornees(string $propriete, int $max, int $maxLibelle, int $maxValeur): void
    {
        $limites = $this->avecPaires($propriete, [['label' => str_repeat('a', $maxLibelle), 'value' => str_repeat('b', $maxValeur)]]);
        self::assertSame([], $this->chemins($limites), 'Les longueurs maximales sont acceptées.');

        $libelleTrop = $this->avecPaires($propriete, [['label' => str_repeat('a', $maxLibelle + 1), 'value' => 'ok']]);
        self::assertNotSame([], $this->chemins($libelleTrop), 'Un libellé trop long doit être refusé.');

        $valeurTrop = $this->avecPaires($propriete, [['label' => 'ok', 'value' => str_repeat('b', $maxValeur + 1)]]);
        self::assertNotSame([], $this->chemins($valeurTrop), 'Une valeur trop longue doit être refusée.');
    }

    #[DataProvider('listesDePaires')]
    public function testLesPairesSontNettoyeesVideRetireesEtReindexees(string $propriete, int $max, int $maxLibelle, int $maxValeur): void
    {
        $produit = $this->avecPaires($propriete, [
            3 => ['label' => '  Bois ', 'value' => ' Érable '],
            7 => ['label' => '', 'value' => ''],
            9 => ['label' => '   ', 'value' => "\t"],
            12 => ['label' => 'Cordes', 'value' => '47'],
        ]);

        $attendu = [['label' => 'Bois', 'value' => 'Érable'], ['label' => 'Cordes', 'value' => '47']];
        self::assertSame($attendu, 'highlights' === $propriete ? $produit->getHighlights() : $produit->getSpecifications());
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function pairesMalFormees(): iterable
    {
        foreach (['highlights', 'specifications'] as $propriete) {
            yield "$propriete : clé en trop" => [$propriete, ['label' => 'a', 'value' => 'b', 'extra' => 'c']];
            yield "$propriete : valeur manquante" => [$propriete, ['label' => 'a']];
            yield "$propriete : libellé manquant" => [$propriete, ['value' => 'b']];
            yield "$propriete : valeur vide avec libellé" => [$propriete, ['label' => 'a', 'value' => '']];
            yield "$propriete : libellé vide avec valeur" => [$propriete, ['label' => '', 'value' => 'b']];
            yield "$propriete : valeur entière" => [$propriete, ['label' => 'a', 'value' => 5]];
            yield "$propriete : libellé tableau" => [$propriete, ['label' => ['x'], 'value' => 'b']];
            yield "$propriete : élément chaîne" => [$propriete, 'texte'];
            yield "$propriete : élément entier" => [$propriete, 42];
            yield "$propriete : élément null" => [$propriete, null];
        }
    }

    #[DataProvider('pairesMalFormees')]
    public function testUnePaireMalFormeeEstRefusee(string $propriete, mixed $element): void
    {
        $chemins = $this->chemins($this->avecPaires($propriete, [$element]));

        self::assertNotSame([], array_filter($chemins, static fn (string $c): bool => str_starts_with($c, $propriete)), 'La paire mal formée doit produire une violation.');
    }
}
