<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\InstrumentFamily;
use App\Enum\InstrumentGroup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstrumentGroupTest extends TestCase
{
    /** @return iterable<string, array{InstrumentFamily}> */
    public static function familles(): iterable
    {
        foreach (InstrumentFamily::cases() as $famille) {
            yield $famille->value => [$famille];
        }
    }

    #[DataProvider('familles')]
    public function testChaqueFamilleAUnGroupeQuiLaContient(InstrumentFamily $famille): void
    {
        self::assertContains($famille, $famille->group()->families(), sprintf('Le groupe de « %s » doit la lister.', $famille->label()));
    }

    public function testLesCinqGroupesCouvrentLesSeptFamillesSansRecouvrement(): void
    {
        self::assertCount(5, InstrumentGroup::cases());
        self::assertCount(7, InstrumentFamily::cases());

        $couvertes = [];
        foreach (InstrumentGroup::cases() as $groupe) {
            foreach ($groupe->families() as $famille) {
                $couvertes[] = $famille->value;
            }
        }
        $attendues = array_map(static fn (InstrumentFamily $f): string => $f->value, InstrumentFamily::cases());

        self::assertCount(7, $couvertes, 'Aucune famille ne doit apparaître dans deux groupes.');
        self::assertEqualsCanonicalizing($attendues, $couvertes, 'Les groupes doivent couvrir toutes les familles.');
    }

    public function testLesTroisGuitaresFormentLeGroupeGuitare(): void
    {
        self::assertSame(InstrumentGroup::Guitare, InstrumentFamily::GuitareClassique->group());
        self::assertSame(InstrumentGroup::Guitare, InstrumentFamily::GuitareElectrique->group());
        self::assertSame(InstrumentGroup::Guitare, InstrumentFamily::Basse->group());
    }

    public function testLesLibellesEtAccrochesNeSontPasVides(): void
    {
        foreach (InstrumentGroup::cases() as $groupe) {
            self::assertNotSame('', trim($groupe->label()), sprintf('Libellé vide pour %s.', $groupe->name));
            self::assertNotSame('', trim($groupe->tagline()), sprintf('Accroche vide pour %s.', $groupe->name));
        }
    }
}
