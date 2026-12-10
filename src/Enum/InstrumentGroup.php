<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Groupe d'affichage du catalogue (5 sections) : les trois guitares sont réunies.
 * Déduit de la famille, sans colonne en base.
 */
enum InstrumentGroup: string
{
    case Lyre = 'lyre';
    case Ukulele = 'ukulele';
    case Luth = 'luth';
    case Guitare = 'guitare';
    case Harpe = 'harpe';

    public function label(): string
    {
        return match ($this) {
            self::Lyre => 'Lyres',
            self::Ukulele => 'Ukulélés',
            self::Luth => 'Luths',
            self::Guitare => 'Guitares',
            self::Harpe => 'Harpes',
        };
    }

    public function tagline(): string
    {
        return match ($this) {
            self::Lyre => '4, 7 et 8 cordes',
            self::Ukulele => 'Du soprano au baryton',
            self::Luth => 'Médiéval, Renaissance et baroque',
            self::Guitare => 'Classique, électrique et basse',
            self::Harpe => 'Celtique, classique et chromatique',
        };
    }

    /** Texte alternatif de l'image de groupe `assets/images/familles/<groupe>.jpg`. */
    public function imageAlt(): string
    {
        return match ($this) {
            self::Lyre => 'Lyre à sept cordes en bois clair, posée sur un support transparent',
            self::Ukulele => 'Ukulélé de concert en bois de koa, vu en perspective',
            self::Luth => 'Luth à caisse en forme de poire, avec une rosace sculptée',
            self::Guitare => 'Guitare classique à table claire et éclisses en palissandre',
            self::Harpe => 'Harpe celtique en érable clair à cordes tendues',
        };
    }

    /** @return list<InstrumentFamily> */
    public function families(): array
    {
        return match ($this) {
            self::Lyre => [InstrumentFamily::Lyre],
            self::Ukulele => [InstrumentFamily::Ukulele],
            self::Luth => [InstrumentFamily::Luth],
            self::Guitare => [InstrumentFamily::GuitareClassique, InstrumentFamily::GuitareElectrique, InstrumentFamily::Basse],
            self::Harpe => [InstrumentFamily::Harpe],
        };
    }
}
