<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\InstrumentGroup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Images d'accueil et de familles (lot 5 du design) : textes alternatifs et fichiers présents. */
final class InstrumentGroupImagesTest extends TestCase
{
    /** @return iterable<string, array{InstrumentGroup}> */
    public static function groupes(): iterable
    {
        foreach (InstrumentGroup::cases() as $groupe) {
            yield $groupe->value => [$groupe];
        }
    }

    #[DataProvider('groupes')]
    public function testChaqueGroupeADuTexteAlternatifEtSonImage(InstrumentGroup $groupe): void
    {
        self::assertNotSame('', trim($groupe->imageAlt()), 'Le texte alternatif ne doit pas être vide.');
        self::assertFileExists(
            \dirname(__DIR__, 2).'/assets/images/familles/'.$groupe->value.'.jpg',
            'Image du groupe '.$groupe->value.' manquante.',
        );
    }

    public function testLesTextesAlternatifsSontDistincts(): void
    {
        $textes = array_map(static fn (InstrumentGroup $g): string => $g->imageAlt(), InstrumentGroup::cases());

        self::assertCount(5, array_unique($textes));
    }

    public function testLImageDuHeroExiste(): void
    {
        self::assertFileExists(\dirname(__DIR__, 2).'/assets/images/accueil/hero.jpg');
    }
}
