<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Fiche produit enrichie : comportements qui dépendent de la base (images, référence unique, JSON). */
final class ProductPersistanceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get('doctrine')->getManager();
    }

    private function nouveauProduit(string $reference): Product
    {
        return (new Product())
            ->setName('Luth de test')
            ->setReference($reference)
            ->setDescription('Description.')
            ->setInstrumentType(InstrumentType::LuthBaroque)
            ->setBrand('Muzikkon')
            ->setPriceInCents(25000)
            ->setStock(2);
    }

    private function image(string $nom, int $position): ProductImage
    {
        return (new ProductImage())->setImageFilename($nom)->setPosition($position);
    }

    private function compterImages(): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM product_image');
    }

    // ---- Images ------------------------------------------------------------------

    public function testLesImagesSontEnregistreesParCascadeEtRelieesAuProduit(): void
    {
        $produit = $this->nouveauProduit('IMG-001');
        $produit->addImage($this->image('a.jpg', 0))->addImage($this->image('b.jpg', 1));
        $this->em()->persist($produit);
        $this->em()->flush();

        self::assertSame(2, $this->compterImages(), 'Les deux images doivent être enregistrées par cascade.');
    }

    public function testRemoveImagePuisFlushSupprimeLaLigne(): void
    {
        $produit = $this->nouveauProduit('IMG-002');
        $aGarder = $this->image('a.jpg', 0);
        $aRetirer = $this->image('b.jpg', 1);
        $produit->addImage($aGarder)->addImage($aRetirer);
        $this->em()->persist($produit);
        $this->em()->flush();

        $produit->removeImage($aRetirer);
        $this->em()->flush();

        self::assertSame(1, $this->compterImages(), 'orphanRemoval doit supprimer la ligne retirée.');
        $this->em()->clear();
        $noms = $this->em()->getRepository(Product::class)->find($produit->getId())->getGalleryFilenames();
        self::assertSame(['a.jpg'], $noms);
    }

    public function testLesImagesRechargeesSontTrieesParPosition(): void
    {
        $produit = $this->nouveauProduit('IMG-003');
        $produit->addImage($this->image('deux.jpg', 2))->addImage($this->image('zero.jpg', 0))->addImage($this->image('un.jpg', 1));
        $this->em()->persist($produit);
        $this->em()->flush();
        $this->em()->clear();

        $recharge = $this->em()->getRepository(Product::class)->find($produit->getId());

        self::assertSame(['zero.jpg', 'un.jpg', 'deux.jpg'], $recharge->getGalleryFilenames(), 'L\'ordre doit suivre la position, pas l\'insertion.');
    }

    public function testSupprimerUnProduitSupprimeSesImagesParLaContrainteDeCle(): void
    {
        $produit = $this->nouveauProduit('IMG-004');
        $produit->addImage($this->image('a.jpg', 0))->addImage($this->image('b.jpg', 1));
        $this->em()->persist($produit);
        $this->em()->flush();

        // Suppression SQL directe : seule la clé étrangère ON DELETE CASCADE peut nettoyer les images.
        $this->em()->getConnection()->executeStatement('DELETE FROM product WHERE id = ?', [$produit->getId()->toBinary()]);

        self::assertSame(0, $this->compterImages(), 'La clé étrangère doit supprimer les images en cascade.');
    }

    public function testSupprimerUnProduitParLOrmSupprimeSesImages(): void
    {
        $produit = $this->nouveauProduit('IMG-005');
        $produit->addImage($this->image('a.jpg', 0));
        $this->em()->persist($produit);
        $this->em()->flush();

        $this->em()->remove($produit);
        $this->em()->flush();

        self::assertSame(0, $this->compterImages());
    }

    // ---- Référence unique --------------------------------------------------------

    public function testUneReferenceDejaUtiliseeEstRefuseeParLaValidation(): void
    {
        ProductFactory::createOne(['reference' => 'DUP-001']);

        $doublon = $this->nouveauProduit('dup-001');
        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($doublon);

        $chemins = [];
        foreach ($violations as $violation) {
            $chemins[$violation->getPropertyPath()] = $violation->getMessage();
        }
        self::assertArrayHasKey('reference', $chemins, 'UniqueEntity doit signaler le doublon (casse normalisée).');
        self::assertSame('Cette référence est déjà utilisée par un autre produit.', $chemins['reference']);
    }

    public function testUnProduitNeSeConfondPasAvecSaPropreReference(): void
    {
        $produit = ProductFactory::createOne(['reference' => 'DUP-002', 'name' => 'Luth', 'description' => 'D']);

        $violations = self::getContainer()->get(ValidatorInterface::class)->validateProperty($produit, 'reference');

        self::assertCount(0, $violations, 'Le produit déjà enregistré n\'est pas son propre doublon.');
    }

    public function testLaBaseRefuseUnDoublonDeReferenceMemeSansValidation(): void
    {
        ProductFactory::createOne(['reference' => 'DUP-003']);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em()->persist($this->nouveauProduit('DUP-003'));
        $this->em()->flush();
    }

    public function testLaBaseRefuseUnDoublonDeReferenceALaCasseProche(): void
    {
        ProductFactory::createOne(['reference' => 'DUP-004']);
        $autre = ProductFactory::createOne(['reference' => 'DUP-005']);

        $this->expectException(UniqueConstraintViolationException::class);
        // Insertion « directe » : la contrainte unique doit couvrir aussi la casse (collation insensible).
        $this->em()->getConnection()->executeStatement('UPDATE product SET reference = ? WHERE id = ?', ['dup-004', $autre->getId()->toBinary()]);
    }

    // ---- Aller-retour JSON -------------------------------------------------------

    public function testPointsFortsEtCaracteristiquesFontUnAllerRetourIdentique(): void
    {
        $points = [['label' => 'Bois', 'value' => 'Épicéa « massif »'], ['label' => 'Cordes', 'value' => '47 — nylon']];
        $caracteristiques = [['label' => 'Longueur', 'value' => '1,80 m'], ['label' => 'Poids', 'value' => '3,2 kg']];
        $produit = $this->nouveauProduit('JSON-001')
            ->setHighlights($points)
            ->setSpecifications($caracteristiques)
            ->setSummary('Une accroche')
            ->setOrigin('Espagne');
        $this->em()->persist($produit);
        $this->em()->flush();
        $this->em()->clear();

        $recharge = $this->em()->getRepository(Product::class)->find($produit->getId());

        self::assertSame($points, $recharge->getHighlights(), 'Les points forts doivent revenir à l\'identique.');
        self::assertSame($caracteristiques, $recharge->getSpecifications(), 'Les caractéristiques doivent revenir à l\'identique.');
        self::assertSame('Une accroche', $recharge->getSummary());
        self::assertSame('Espagne', $recharge->getOrigin());
    }

    public function testDesListesVidesEtDesChampsNullsFontUnAllerRetourIdentique(): void
    {
        $produit = $this->nouveauProduit('JSON-002');
        $this->em()->persist($produit);
        $this->em()->flush();
        $this->em()->clear();

        $recharge = $this->em()->getRepository(Product::class)->find($produit->getId());

        self::assertSame([], $recharge->getHighlights());
        self::assertSame([], $recharge->getSpecifications());
        self::assertNull($recharge->getSummary());
        self::assertNull($recharge->getOrigin());
    }
}
