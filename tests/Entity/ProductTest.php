<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Product;
use App\Enum\InstrumentFamily;
use App\Enum\InstrumentType;
use App\Service\StockManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProductTest extends KernelTestCase
{
    public function testSetInstrumentTypeRenseigneLaFamille(): void
    {
        $produit = (new Product())->setInstrumentType(InstrumentType::HarpeCeltique);

        self::assertSame(InstrumentType::HarpeCeltique, $produit->getInstrumentType());
        self::assertSame(InstrumentFamily::Harpe, $produit->getInstrumentFamily(), 'La famille doit être déduite du type.');
    }

    public function testUneIncoherenceFamilleTypeEstRefusee(): void
    {
        $produit = $this->produitValide();
        $propriete = new \ReflectionProperty(Product::class, 'instrumentFamily');
        $propriete->setValue($produit, InstrumentFamily::Lyre);

        $chemins = $this->chemins($this->valider($produit));

        self::assertContains('instrumentType', $chemins, 'Une famille incohérente avec le type doit produire une violation sur instrumentType.');
    }

    public function testUnProduitCoherentEstValide(): void
    {
        self::assertCount(0, $this->valider($this->produitValide()), 'Le produit de référence doit être valide.');
    }

    public function testUneMarqueVideEstRefusee(): void
    {
        $produit = $this->produitValide()->setBrand('   ');

        self::assertContains('brand', $this->chemins($this->valider($produit)), 'Une marque vide doit être refusée.');
    }

    public function testLaMarqueEstNettoyeeEtLaCasseConservee(): void
    {
        $produit = (new Product())->setBrand("  Music   Man \t");

        self::assertSame('Music Man', $produit->getBrand(), 'Les espaces doivent être nettoyés sans toucher à la casse.');
    }

    public function testLaConstanteDeStockDuGestionnaireEstUnAliasDeCelleDuProduit(): void
    {
        self::assertSame(Product::MAX_STOCK, StockManager::MAX_STOCK, 'Une seule source de vérité pour le plafond de stock.');
    }

    public function testLesBornesHautesDuPrixEtDuStockSontAppliquees(): void
    {
        $limites = $this->produitValide()->setPriceInCents(Product::MAX_PRICE_IN_CENTS)->setStock(100_000);
        self::assertCount(0, $this->valider($limites), 'Les valeurs aux bornes restent valides.');

        $trop = $this->produitValide()->setPriceInCents(Product::MAX_PRICE_IN_CENTS + 1)->setStock(100_001);
        $chemins = $this->chemins($this->valider($trop));
        self::assertContains('priceInCents', $chemins);
        self::assertContains('stock', $chemins);
    }

    private function produitValide(): Product
    {
        return (new Product())
            ->setName('Harpe de test')
            ->setReference('TST-HARPE-001')
            ->setDescription('Description de test.')
            ->setInstrumentType(InstrumentType::HarpeCeltique)
            ->setBrand('Camac')
            ->setPriceInCents(10000)
            ->setStock(1);
    }

    /** Liste des violations du validateur. */
    private function valider(Product $produit): ConstraintViolationListInterface
    {
        return self::getContainer()->get(ValidatorInterface::class)->validate($produit);
    }

    /**
     * @param ConstraintViolationListInterface $violations
     *
     * @return list<string>
     */
    private function chemins(ConstraintViolationListInterface $violations): array
    {
        $chemins = [];
        foreach ($violations as $violation) {
            $chemins[] = $violation->getPropertyPath();
        }

        return $chemins;
    }
}
