<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\InstrumentFamily;
use App\Enum\InstrumentType;
use PHPUnit\Framework\TestCase;

final class InstrumentTypeTest extends TestCase
{
    public function testChaqueCasADesormaisUneFamille(): void
    {
        foreach (InstrumentType::cases() as $type) {
            self::assertInstanceOf(InstrumentFamily::class, $type->family(), sprintf('Le type « %s » n\'a pas de famille.', $type->value));
        }
    }

    public function testForFamilyRepartitTousLesCasSansPerteNiDoublon(): void
    {
        $reunis = [];
        foreach (InstrumentFamily::cases() as $famille) {
            foreach (InstrumentType::forFamily($famille) as $type) {
                self::assertSame($famille, $type->family(), 'forFamily() renvoie un type d\'une autre famille.');
                $reunis[] = $type->value;
            }
        }

        self::assertCount(count(InstrumentType::cases()), $reunis, 'Un type est perdu ou dupliqué par forFamily().');
        self::assertSame(count($reunis), count(array_unique($reunis)), 'Un type apparaît dans plusieurs familles.');
    }

    public function testChaqueFamilleADesAuMoinsUnSousType(): void
    {
        foreach (InstrumentFamily::cases() as $famille) {
            self::assertNotEmpty(InstrumentType::forFamily($famille), sprintf('La famille « %s » n\'a aucun sous-type.', $famille->label()));
        }
    }

    public function testChaqueGuitareAExactementUnSousType(): void
    {
        foreach ([InstrumentFamily::GuitareClassique, InstrumentFamily::GuitareElectrique, InstrumentFamily::Basse] as $famille) {
            self::assertCount(1, InstrumentType::forFamily($famille), sprintf('« %s » doit avoir un seul sous-type.', $famille->label()));
        }
    }

    public function testAucuneValeurNeDepasseTrenteCaracteres(): void
    {
        foreach (InstrumentType::cases() as $type) {
            self::assertLessThanOrEqual(30, strlen($type->value), sprintf('La valeur « %s » dépasse la colonne VARCHAR(30).', $type->value));
        }
    }

    public function testHasSubtypesEstFauxPourLesGuitaresEtVraiPourLesAutres(): void
    {
        $guitares = [InstrumentFamily::GuitareClassique, InstrumentFamily::GuitareElectrique, InstrumentFamily::Basse];

        foreach (InstrumentFamily::cases() as $famille) {
            if (in_array($famille, $guitares, true)) {
                self::assertFalse($famille->hasSubtypes(), sprintf('« %s » ne doit pas avoir de sous-types.', $famille->label()));
            } else {
                self::assertTrue($famille->hasSubtypes(), sprintf('« %s » doit avoir des sous-types.', $famille->label()));
            }
        }
    }
}
