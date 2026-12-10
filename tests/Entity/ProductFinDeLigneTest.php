<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;

/** Audit du lot 8, I1 (regex en `\z`) sur Product::reference, et I4 (textes alternatifs de la galerie). */
final class ProductFinDeLigneTest extends KernelTestCase
{
    use Factories;

    /** @return list<string> */
    private function messagesReference(Product $produit): array
    {
        $messages = [];
        foreach (self::getContainer()->get(ValidatorInterface::class)->validateProperty($produit, 'reference') as $v) {
            $messages[] = (string) $v->getMessage();
        }

        return $messages;
    }

    public function testSetReferenceRetireLeSautDeLigneFinalDoncLaValeurEstValide(): void
    {
        // setReference() normalise (retire tous les espaces, dont \n) : le « \n » final n'atteint jamais le validateur par ce chemin.
        $produit = ProductFactory::new()->withoutPersisting()->create();
        $produit->setReference("MED-LYR-007\n");

        self::assertSame('MED-LYR-007', $produit->getReference());
        self::assertSame([], $this->messagesReference($produit));
    }

    public function testLaRegexDeReferenceRefuseUnSautDeLigneFinalAuNiveauDuValidateur(): void
    {
        // On contourne le setter (réflexion) pour atteindre la contrainte : `$` aurait accepté « \n » final, `\z` non.
        self::bootKernel();
        $produit = ProductFactory::new()->withoutPersisting()->create();
        $propriete = new \ReflectionProperty(Product::class, 'reference');
        $propriete->setValue($produit, "MED-LYR-007\n");

        self::assertContains(
            'La référence ne peut contenir que des lettres, des chiffres et des tirets (ex. MED-LYR-007).',
            $this->messagesReference($produit),
            'Une référence terminée par un saut de ligne doit être refusée.',
        );
    }

    public function testUneReferenceValideNeProduitAucuneViolationDeFormat(): void
    {
        self::bootKernel();
        $produit = ProductFactory::new()->withoutPersisting()->create();
        $produit->setReference('MED-LYR-007');

        self::assertSame([], $this->messagesReference($produit));
    }

    public function testLesTextesAlternatifsSaisisSontIndexesParNomDeFichier(): void
    {
        $produit = new Product();
        $produit->addImage((new ProductImage())->setImageFilename('a.jpg')->setAlt('Vue de dos'));
        $produit->addImage((new ProductImage())->setImageFilename('b.jpg')->setAlt('   '));
        $produit->addImage((new ProductImage())->setImageFilename('c.jpg'));

        self::assertSame(['a.jpg' => 'Vue de dos'], $produit->getGalleryAlts(), 'Seuls les alt non vides sont retournés.');
    }
}
