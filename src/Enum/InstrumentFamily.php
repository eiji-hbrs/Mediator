<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Famille d'instrument à corde pincée (catégorie du catalogue).
 * Stockée en VARCHAR : ajouter un cas ne nécessite pas de migration de type.
 */
enum InstrumentFamily: string
{
    case Lyre = 'lyre';
    case Ukulele = 'ukulele';
    case Luth = 'luth';
    case GuitareClassique = 'guitare_classique';
    case GuitareElectrique = 'guitare_electrique';
    case Basse = 'basse';
    case Harpe = 'harpe';

    public function label(): string
    {
        return match ($this) {
            self::Lyre => 'Lyre',
            self::Ukulele => 'Ukulélé',
            self::Luth => 'Luth',
            self::GuitareClassique => 'Guitare classique',
            self::GuitareElectrique => 'Guitare électrique',
            self::Basse => 'Basse',
            self::Harpe => 'Harpe',
        };
    }

    /** Vrai si la famille compte plusieurs sous-types (faux pour les trois guitares). */
    public function hasSubtypes(): bool
    {
        return count(InstrumentType::forFamily($this)) > 1;
    }

    /** Groupe d'affichage du catalogue (sans hiérarchie en base). */
    public function group(): InstrumentGroup
    {
        return match ($this) {
            self::Lyre => InstrumentGroup::Lyre,
            self::Ukulele => InstrumentGroup::Ukulele,
            self::Luth => InstrumentGroup::Luth,
            self::GuitareClassique, self::GuitareElectrique, self::Basse => InstrumentGroup::Guitare,
            self::Harpe => InstrumentGroup::Harpe,
        };
    }
}
