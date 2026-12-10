<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\ProductImage;
use App\Tests\Support\FichiersImageTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProductImageTest extends KernelTestCase
{
    use FichiersImageTrait;

    protected function tearDown(): void
    {
        $this->nettoyerImages();
        parent::tearDown();
    }

    /** @return list<string> */
    private function chemins(ProductImage $image): array
    {
        $chemins = [];
        foreach (self::getContainer()->get(ValidatorInterface::class)->validate($image) as $violation) {
            $chemins[] = $violation->getPropertyPath();
        }

        return $chemins;
    }

    public function testUneImageSansFichierNiNomEstRefusee(): void
    {
        self::assertContains('imageFile', $this->chemins(new ProductImage()), 'Une image sans fichier ni nom doit être refusée.');
    }

    public function testUnNomDeFichierDejaEnregistreSuffit(): void
    {
        $image = (new ProductImage())->setImageFilename('existante.jpg');

        self::assertSame([], $this->chemins($image), 'Une image déjà stockée n\'a pas besoin d\'un nouveau fichier.');
    }

    public function testUnNouveauFichierSuffit(): void
    {
        $image = (new ProductImage())->setImageFile($this->imagePng());

        self::assertSame([], $this->chemins($image), 'Un nouveau fichier valide suffit.');
    }

    public function testUnNomDeFichierVideEstTraiteCommeAbsent(): void
    {
        self::assertContains('imageFile', $this->chemins((new ProductImage())->setImageFilename('')));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function positions(): iterable
    {
        yield 'zéro' => [0, true];
        yield '99' => [99, true];
        yield 'négative' => [-1, false];
        yield '100' => [100, false];
    }

    #[DataProvider('positions')]
    public function testLaPositionEstBornee(int $position, bool $valide): void
    {
        $image = (new ProductImage())->setImageFilename('a.jpg')->setPosition($position);

        self::assertSame($valide, [] === $this->chemins($image), sprintf('La position %d doit être %s.', $position, $valide ? 'acceptée' : 'refusée'));
    }

    public function testLeTexteAlternatifEstNettoyeEtBorne(): void
    {
        self::assertNull((new ProductImage())->setAlt('   ')->getAlt(), 'Un alt vide devient null.');
        self::assertSame('Vue de face', (new ProductImage())->setAlt('  Vue de face ')->getAlt());

        $image = (new ProductImage())->setImageFilename('a.jpg')->setAlt(str_repeat('a', 151));
        self::assertContains('alt', $this->chemins($image), 'Un alt de 151 caractères doit être refusé.');
    }

    /**
     * `updated_at` est stocké à la seconde : deux fichiers posés dans la même seconde doivent quand même
     * faire avancer `updatedAt`, sinon Doctrine ne voit aucun changement et Vich n'écrit pas le fichier.
     */
    public function testUnNouveauFichierFaitToujoursAvancerUpdatedAtALaSecondeSuivante(): void
    {
        $file = $this->imagePng();

        foreach ([new ProductImage(), new \App\Entity\Product()] as $entite) {
            $entite->setImageFile($file);
            $premier = $entite->getUpdatedAt()->getTimestamp();
            $entite->setImageFile($file);
            $second = $entite->getUpdatedAt()->getTimestamp();

            self::assertGreaterThan($premier, $second, $entite::class);
        }
    }
}
