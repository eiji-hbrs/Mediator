<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Tests\Support\FichiersImageTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Règle partagée `ProductImageFile` : appliquée à `Product::imageFile` et à `ProductImage::imageFile`. */
final class ProductImageFileTest extends KernelTestCase
{
    use FichiersImageTrait;

    protected function tearDown(): void
    {
        $this->nettoyerImages();
        parent::tearDown();
    }

    /** @return iterable<string, array{class-string}> */
    public static function cibles(): iterable
    {
        yield 'Product::imageFile' => [Product::class];
        yield 'ProductImage::imageFile' => [ProductImage::class];
    }

    private function nombreDeViolations(string $classe, File $fichier): int
    {
        $objet = new $classe();
        $objet->setImageFile($fichier);

        return \count(self::getContainer()->get(ValidatorInterface::class)->validateProperty($objet, 'imageFile'));
    }

    #[DataProvider('cibles')]
    public function testUnPngValideEstAccepte(string $classe): void
    {
        self::assertSame(0, $this->nombreDeViolations($classe, $this->imagePng()), 'Un PNG valide doit être accepté.');
    }

    #[DataProvider('cibles')]
    public function testUnJpegEtUnWebpValidesSontAcceptes(string $classe): void
    {
        self::assertSame(0, $this->nombreDeViolations($classe, $this->imageJpeg()), 'Un JPEG valide doit être accepté.');
        self::assertSame(0, $this->nombreDeViolations($classe, $this->imageWebp()), 'Un WebP valide doit être accepté.');
    }

    #[DataProvider('cibles')]
    public function testLesDimensionsAuxBornesSontAcceptees(string $classe): void
    {
        self::assertSame(0, $this->nombreDeViolations($classe, $this->imagePng(4000, 10)), '4000 px de large est autorisé.');
        self::assertSame(0, $this->nombreDeViolations($classe, $this->imagePng(10, 4000, 'haute.png')), '4000 px de haut est autorisé.');
    }

    #[DataProvider('cibles')]
    public function testUnGifEstRefuse(string $classe): void
    {
        self::assertGreaterThan(0, $this->nombreDeViolations($classe, $this->imageGif()), 'Le GIF n\'est pas un type autorisé.');
    }

    #[DataProvider('cibles')]
    public function testUnFichierPhpRenommeEnJpgEstRefuse(string $classe): void
    {
        self::assertGreaterThan(0, $this->nombreDeViolations($classe, $this->fichierTexte()), 'Le type réel du fichier prime sur son extension.');
    }

    #[DataProvider('cibles')]
    public function testUnSvgEstRefuse(string $classe): void
    {
        $chemin = $this->dossierImages().'/dessin.svg';
        file_put_contents($chemin, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>');

        self::assertGreaterThan(0, $this->nombreDeViolations($classe, new File($chemin)), 'Le SVG doit être refusé.');
    }

    #[DataProvider('cibles')]
    public function testUneImageDeBeaucoupPlusDeDeuxMoEstRefusee(string $classe): void
    {
        self::assertGreaterThan(0, $this->nombreDeViolations($classe, $this->imageTropLourde()), 'Plus de 2 Mo doit être refusé.');
    }

    #[DataProvider('cibles')]
    public function testUneImageTropLargeEstRefusee(string $classe): void
    {
        self::assertGreaterThan(0, $this->nombreDeViolations($classe, $this->imagePng(4001, 10)), '4001 px de large doit être refusé.');
    }

    #[DataProvider('cibles')]
    public function testUneImageTropHauteEstRefusee(string $classe): void
    {
        self::assertGreaterThan(0, $this->nombreDeViolations($classe, $this->imagePng(10, 4001)), '4001 px de haut doit être refusé.');
    }

    #[DataProvider('cibles')]
    public function testUneImageTronqueeEstRefusee(string $classe): void
    {
        self::assertGreaterThan(0, $this->nombreDeViolations($classe, $this->imageTronquee()), 'Une image corrompue doit être refusée.');
    }

    #[DataProvider('cibles')]
    public function testAucunFichierNEstPasUneViolationDeLaRegleDeFichier(string $classe): void
    {
        $objet = new $classe();

        self::assertCount(0, self::getContainer()->get(ValidatorInterface::class)->validateProperty($objet, 'imageFile'), 'L\'absence de fichier relève d\'une autre règle.');
    }
}
