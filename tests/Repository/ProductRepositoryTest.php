<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Product;
use App\Enum\InstrumentFamily;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ProductRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function depot(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    /** @param list<Product> $produits @return list<string> */
    private function ids(array $produits): array
    {
        return array_map(static fn (Product $p): string => $p->getId()->toRfc4122(), $produits);
    }

    // ---- findActiveForCatalog ----------------------------------------------------

    public function testLeCatalogueExclutLesProduitsInactifs(): void
    {
        $actif = ProductFactory::createOne();
        $inactif = ProductFactory::new()->inactive()->create();

        $ids = $this->ids($this->depot()->findActiveForCatalog());

        self::assertContains($actif->getId()->toRfc4122(), $ids);
        self::assertNotContains($inactif->getId()->toRfc4122(), $ids, 'Un produit inactif ne doit pas apparaître au catalogue.');
    }

    public function testLeCatalogueEstTrieParTypePuisNouveautesDAbord(): void
    {
        $ukulele = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano]);
        $basse = ProductFactory::createOne(['instrumentType' => InstrumentType::Basse]);
        $luth = ProductFactory::createOne(['instrumentType' => InstrumentType::LuthBaroque]);

        $ids = $this->ids($this->depot()->findActiveForCatalog());

        self::assertSame(
            [$basse->getId()->toRfc4122(), $luth->getId()->toRfc4122(), $ukulele->getId()->toRfc4122()],
            $ids,
            'Tri attendu sur la valeur du type : basse, luth_baroque, ukulele_soprano.',
        );
    }

    public function testLeCatalogueEstPlafonneA500Produits(): void
    {
        ProductFactory::createMany(501, ['instrumentType' => InstrumentType::UkuleleSoprano]);

        self::assertCount(500, $this->depot()->findActiveForCatalog(), 'Le garde-fou limite le catalogue à 500 produits.');
    }

    // ---- findRelatedActive -------------------------------------------------------

    public function testLesProduitsVoisinsExcluentLeProduitLuiMemeLesInactifsEtLesAutresGroupes(): void
    {
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::GuitareClassique]);
        $memeFamille = ProductFactory::createOne(['instrumentType' => InstrumentType::GuitareClassique]);
        $memeGroupe = ProductFactory::createOne(['instrumentType' => InstrumentType::Basse]);
        $inactif = ProductFactory::new()->inactive()->create(['instrumentType' => InstrumentType::GuitareClassique]);
        $autreGroupe = ProductFactory::createOne(['instrumentType' => InstrumentType::HarpeCeltique]);

        $ids = $this->ids($this->depot()->findRelatedActive($produit));

        self::assertNotContains($produit->getId()->toRfc4122(), $ids, 'Le produit lui-même est exclu.');
        self::assertNotContains($inactif->getId()->toRfc4122(), $ids, 'Les inactifs sont exclus.');
        self::assertNotContains($autreGroupe->getId()->toRfc4122(), $ids, 'Une harpe n\'est pas voisine d\'une guitare.');
        self::assertEqualsCanonicalizing([$memeFamille->getId()->toRfc4122(), $memeGroupe->getId()->toRfc4122()], $ids);
    }

    public function testLesProduitsVoisinsDeLaMemeFamilleSontEnPremier(): void
    {
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::GuitareClassique]);
        // Les basses sont créées d'abord : seul le tri « même famille d'abord » place les classiques devant.
        $basses = ProductFactory::createMany(3, ['instrumentType' => InstrumentType::Basse]);
        $classiques = ProductFactory::createMany(3, ['instrumentType' => InstrumentType::GuitareClassique]);

        $ids = $this->ids($this->depot()->findRelatedActive($produit));

        self::assertCount(4, $ids, 'La limite par défaut est de 4.');
        $classiquesIds = array_map(static fn ($p): string => $p->getId()->toRfc4122(), $classiques);
        self::assertEqualsCanonicalizing($classiquesIds, array_slice($ids, 0, 3), 'Les trois guitares classiques viennent d\'abord.');
        self::assertContains($ids[3], array_map(static fn ($p): string => $p->getId()->toRfc4122(), $basses), 'La quatrième place revient à une basse.');
    }

    public function testLaLimiteDesProduitsVoisinsEstRespectee(): void
    {
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::Lyre4Cordes]);
        ProductFactory::createMany(5, ['instrumentType' => InstrumentType::Lyre7Cordes]);

        self::assertCount(2, $this->depot()->findRelatedActive($produit, 2));
        self::assertCount(1, $this->depot()->findRelatedActive($produit, 0), 'Une limite nulle est ramenée à 1.');
    }

    public function testUnProduitSansVoisinRetourneUneListeVide(): void
    {
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::HarpeCeltique]);

        self::assertSame([], $this->depot()->findRelatedActive($produit));
    }

    // ---- findActiveBrandsByFamily ------------------------------------------------

    public function testLesMarquesSontDistinctesParFamilleEtSansProduitInactif(): void
    {
        ProductFactory::createMany(3, ['instrumentType' => InstrumentType::UkuleleSoprano, 'brand' => 'Kala']);
        ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleTenor, 'brand' => 'Kala']);
        ProductFactory::createOne(['instrumentType' => InstrumentType::Basse, 'brand' => 'Fender']);
        ProductFactory::createOne(['instrumentType' => InstrumentType::GuitareElectrique, 'brand' => 'Fender']);
        ProductFactory::new()->inactive()->create(['instrumentType' => InstrumentType::HarpeCeltique, 'brand' => 'Camac']);

        $resultat = $this->depot()->findActiveBrandsByFamily();

        $couples = array_map(static fn (array $l): string => $l['brand'].'/'.$l['family']->value, $resultat);
        self::assertSame(['Fender/basse', 'Fender/guitare_electrique', 'Kala/ukulele'], $couples, 'Un couple (marque, famille) par ligne, sans doublon ni inactif.');
        self::assertContainsOnlyInstancesOf(InstrumentFamily::class, array_column($resultat, 'family'));
    }

    public function testUneMarqueDontTousLesProduitsSontInactifsDisparait(): void
    {
        ProductFactory::new()->inactive()->create(['brand' => 'Fantôme']);

        self::assertSame([], $this->depot()->findActiveBrandsByFamily());
    }
}
