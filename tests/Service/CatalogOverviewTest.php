<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\InstrumentGroup;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Service\CatalogOverview;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Vue d'ensemble du catalogue : marques et produits par groupe, maisons, mémoïsation. */
final class CatalogOverviewTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function vue(): CatalogOverview
    {
        return self::getContainer()->get(CatalogOverview::class);
    }

    /** @param array<string, mixed> $extra */
    private function produit(string $marque, InstrumentType $type, array $extra = []): void
    {
        ProductFactory::createOne($extra + ['brand' => $marque, 'instrumentType' => $type, 'isActive' => true]);
    }

    /** @param list<array{name: string}> $marques @return list<string> */
    private static function noms(array $marques): array
    {
        return array_map(static fn (array $m): string => $m['name'], $marques);
    }

    public function testTousLesGroupesSontPresentsMemeSansProduit(): void
    {
        $marques = $this->vue()->brandsByGroup();
        $produits = $this->vue()->productsByGroup();
        $attendus = array_map(static fn (InstrumentGroup $g): string => $g->value, InstrumentGroup::cases());

        self::assertSame($attendus, array_keys($marques), 'Les 5 groupes doivent figurer dans l\'ordre, même vides.');
        self::assertSame($attendus, array_keys($produits));
        self::assertSame([], array_filter($marques), 'Aucune marque sans produit.');
        self::assertSame([], $this->vue()->homeHouses());
        self::assertSame($attendus, array_keys($this->vue()->housesByGroup()));
    }

    public function testLesMarquesSontRegroupeesParGroupeEtDedoublonnees(): void
    {
        $this->produit('Camac', InstrumentType::HarpeCeltique);
        $this->produit('Camac', InstrumentType::HarpeClassique);
        $this->produit('Salvi Harps', InstrumentType::HarpeClassique);
        $this->produit('Fender', InstrumentType::GuitareElectrique);
        $this->produit('Fender', InstrumentType::Basse);

        $marques = $this->vue()->brandsByGroup();

        self::assertSame(['Camac', 'Salvi Harps'], self::noms($marques['harpe']), 'Camac n\'apparaît qu\'une fois dans le groupe Harpes.');
        self::assertSame(['Fender'], self::noms($marques['guitare']), 'Fender (électrique et basse) n\'apparaît qu\'une fois dans le groupe Guitares.');
        self::assertSame([], $marques['lyre']);
        self::assertSame('salvi-harps', $marques['harpe'][1]['slug']);
    }

    public function testLesProduitsInactifsSontExclus(): void
    {
        $this->produit('Fantôme', InstrumentType::Lyre7Cordes, ['isActive' => false]);
        $this->produit('Visible', InstrumentType::Lyre7Cordes);

        self::assertSame(['Visible'], self::noms($this->vue()->brandsByGroup()['lyre']));
        self::assertCount(1, $this->vue()->productsByGroup()['lyre']);
        $maisons = $this->vue()->housesByGroup()['lyre'];
        self::assertSame(['Visible'], self::noms($maisons));
        self::assertSame(['visible'], array_column($this->vue()->homeHouses(), 'slug'));
    }

    public function testLesProduitsSontRepartisParGroupe(): void
    {
        $this->produit('Kala', InstrumentType::UkuleleTenor);
        $this->produit('Fender', InstrumentType::Basse);

        $produits = $this->vue()->productsByGroup();

        self::assertCount(1, $produits['ukulele']);
        self::assertCount(1, $produits['guitare'], 'La basse appartient au groupe Guitares.');
        self::assertCount(0, $produits['harpe']);
    }

    public function testLeResultatEstMemoiseJusquAuReset(): void
    {
        $this->produit('Camac', InstrumentType::HarpeCeltique);
        $vue = $this->vue();
        $premier = $vue->brandsByGroup();
        $premiersProduits = $vue->productsByGroup();

        // Un produit créé entre deux appels n'est pas vu tant que le résultat est mémorisé (pas de nouvelle requête).
        $this->produit('Pleyel', InstrumentType::HarpeChromatique);

        self::assertSame($premier, $vue->brandsByGroup(), 'Le second appel doit réutiliser le résultat mémorisé.');
        self::assertSame($premiersProduits, $vue->productsByGroup());

        $vue->reset();

        self::assertSame(['Camac', 'Pleyel'], self::noms($vue->brandsByGroup()['harpe']), 'Après reset(), les données sont relues.');
        self::assertCount(2, $vue->productsByGroup()['harpe']);
    }

    public function testUneMarqueDansDeuxGroupesNAQuUneAncreUnique(): void
    {
        $this->produit('Camac', InstrumentType::GuitareClassique);
        $this->produit('Camac', InstrumentType::HarpeCeltique);

        $maisons = $this->vue()->housesByGroup();

        self::assertSame('camac', $maisons['guitare'][0]['anchorId'], 'Première occurrence (ordre des groupes) : porte l\'ancre.');
        self::assertNull($maisons['harpe'][0]['anchorId'], 'Seconde occurrence : pas d\'identifiant dupliqué dans la page.');
        self::assertSame('camac', $maisons['harpe'][0]['slug']);
    }

    public function testLesMaisonsSontTrieesSansTenirCompteDeLaCasseEtListentTypesEtProduits(): void
    {
        $this->produit('Hanika', InstrumentType::GuitareClassique);
        $this->produit('alhambra', InstrumentType::GuitareClassique);
        $this->produit('alhambra', InstrumentType::GuitareElectrique);
        $this->produit('alhambra', InstrumentType::GuitareElectrique);

        $maisons = $this->vue()->housesByGroup()['guitare'];

        self::assertSame(['alhambra', 'Hanika'], self::noms($maisons));
        self::assertCount(3, $maisons[0]['products']);
        self::assertSame(
            [InstrumentType::GuitareClassique, InstrumentType::GuitareElectrique],
            $maisons[0]['types'],
            'Les types sont dédoublonnés.',
        );
    }

    public function testLAccueilMetEnAvantSixMaisonsAuPlusUneParGroupeDAbord(): void
    {
        $this->produit('Auris', InstrumentType::Lyre7Cordes);
        $this->produit('Choroi', InstrumentType::Lyre7Cordes);
        $this->produit('Gartner', InstrumentType::Lyre4Cordes);
        $this->produit('Kala', InstrumentType::UkuleleTenor);
        $this->produit('Muzikkon', InstrumentType::LuthBaroque);
        $this->produit('Alhambra', InstrumentType::GuitareClassique);
        $this->produit('Camac', InstrumentType::HarpeCeltique);

        $maisons = $this->vue()->homeHouses();

        self::assertCount(6, $maisons, '6 maisons au plus sur l\'accueil.');
        self::assertSame(
            ['auris', 'kala', 'muzikkon', 'alhambra', 'camac', 'choroi'],
            array_column($maisons, 'slug'),
            'Une maison par groupe d\'abord, puis la suivante du premier groupe.',
        );
        self::assertSame(
            [InstrumentGroup::Lyre, InstrumentGroup::Ukulele, InstrumentGroup::Luth, InstrumentGroup::Guitare, InstrumentGroup::Harpe, InstrumentGroup::Lyre],
            array_column($maisons, 'group'),
        );
    }

    public function testLAccueilNeRepetePasUneMarquePresenteDansDeuxGroupes(): void
    {
        $this->produit('Camac', InstrumentType::GuitareClassique);
        $this->produit('Camac', InstrumentType::HarpeCeltique);

        self::assertSame(['camac'], array_column($this->vue()->homeHouses(), 'slug'));
    }
}
