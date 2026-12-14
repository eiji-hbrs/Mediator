<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Famille d'instrument à corde pincée (catégorie du catalogue).
 * Stockée en VARCHAR : ajouter un cas ne nécessite pas de migration de type.
 */
enum InstrumentFamily: string implements TranslatableInterface
{
    case Lyre = 'lyre';
    case Ukulele = 'ukulele';
    case Luth = 'luth';
    case GuitareClassique = 'guitare_classique';
    case GuitareElectrique = 'guitare_electrique';
    case Basse = 'basse';
    case Harpe = 'harpe';

    /** Libellé traduit dans la langue courante (clé « enum.instrument_family.<valeur> », ADR 0005 D14). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.instrument_family.'.$this->value, [], null, $locale);
    }

    /** Libellé français : conservé pour le back-office, les validations de saisie admin et l'objet de l'email de contact. */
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
