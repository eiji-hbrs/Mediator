<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Enum\InstrumentGroup;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Twig\CatalogExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Fonctions Twig de navigation (`instrument_groups`, `catalog_brands`) et filtre `slug`. */
final class CatalogExtensionNavigationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function extension(): CatalogExtension
    {
        return self::getContainer()->get(CatalogExtension::class);
    }

    public function testLesCinqGroupesSontRenvoyesDansLOrdre(): void
    {
        self::assertSame(InstrumentGroup::cases(), $this->extension()->groups());
        self::assertSame(
            ['lyre', 'ukulele', 'luth', 'guitare', 'harpe'],
            array_map(static fn (InstrumentGroup $g): string => $g->value, $this->extension()->groups()),
        );
    }

    public function testLesMarquesDuMenuSontCellesDesProduitsActifs(): void
    {
        ProductFactory::createOne(['brand' => 'Camac', 'instrumentType' => InstrumentType::HarpeCeltique, 'isActive' => true]);
        ProductFactory::createOne(['brand' => 'Fantôme', 'instrumentType' => InstrumentType::HarpeCeltique, 'isActive' => false]);

        $marques = $this->extension()->brands();

        self::assertCount(5, $marques);
        self::assertSame('Camac', $marques['harpe'][0]['name']);
        self::assertCount(1, $marques['harpe']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function textes(): iterable
    {
        yield 'espaces et casse' => ['Maison Camac', 'maison-camac'];
        yield 'accents' => ['Le Luth Doré', 'le-luth-dore'];
        yield 'majuscules accentuées' => ['ÉCOLE Ôrgue', 'ecole-orgue'];
        yield 'espaces multiples et bords' => ['  Salvi   Harps  ', 'salvi-harps'];
        yield 'ponctuation' => ['Music Man (USA) !', 'music-man-usa'];
        yield 'déjà un slug' => ['dusty-strings', 'dusty-strings'];
    }

    #[DataProvider('textes')]
    public function testLeFiltreSlugProduitUneAncreAscii(string $texte, string $attendu): void
    {
        self::assertSame($attendu, $this->extension()->slug($texte));
    }

    public function testLeFiltreSlugNeProduitQueDesCaracteresSures(): void
    {
        $slug = $this->extension()->slug('Salvi & Fils / « L\'Été » <b>x</b>');

        self::assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug);
    }
}
