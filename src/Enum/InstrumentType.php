<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sous-type d'instrument (ADR 0002). Chaque famille de guitare n'a qu'un seul cas,
 * de même valeur que la famille : le type est donc toujours renseigné.
 * Stocké en VARCHAR(30) : ajouter un cas ne nécessite pas de migration.
 */
enum InstrumentType: string implements TranslatableInterface
{
    case Lyre4Cordes = 'lyre_4_cordes';
    case Lyre7Cordes = 'lyre_7_cordes';
    case Lyre8Cordes = 'lyre_8_cordes';
    case UkuleleSoprano = 'ukulele_soprano';
    case UkuleleConcert = 'ukulele_concert';
    case UkuleleTenor = 'ukulele_tenor';
    case UkuleleBaryton = 'ukulele_baryton';
    case LuthMedieval = 'luth_medieval';
    case LuthRenaissance = 'luth_renaissance';
    case LuthBaroque = 'luth_baroque';
    case GuitareClassique = 'guitare_classique';
    case GuitareElectrique = 'guitare_electrique';
    case Basse = 'basse';
    case HarpeClassique = 'harpe_classique';
    case HarpeCeltique = 'harpe_celtique';
    case HarpeChromatique = 'harpe_chromatique';

    /** Libellé traduit dans la langue courante (clé « enum.instrument_type.<valeur> », ADR 0005 D14). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.instrument_type.'.$this->value, [], null, $locale);
    }

    /** Libellé français : conservé pour le back-office, les validations de saisie admin et l'objet de l'email de contact. */
    public function label(): string
    {
        return match ($this) {
            self::Lyre4Cordes => 'Lyre 4 cordes',
            self::Lyre7Cordes => 'Lyre 7 cordes',
            self::Lyre8Cordes => 'Lyre 8 cordes',
            self::UkuleleSoprano => 'Ukulélé soprano',
            self::UkuleleConcert => 'Ukulélé concert',
            self::UkuleleTenor => 'Ukulélé ténor',
            self::UkuleleBaryton => 'Ukulélé baryton',
            self::LuthMedieval => 'Luth médiéval',
            self::LuthRenaissance => 'Luth renaissance',
            self::LuthBaroque => 'Luth baroque',
            self::GuitareClassique => 'Guitare classique',
            self::GuitareElectrique => 'Guitare électrique',
            self::Basse => 'Basse',
            self::HarpeClassique => 'Harpe classique',
            self::HarpeCeltique => 'Harpe celtique',
            self::HarpeChromatique => 'Harpe chromatique',
        };
    }

    public function family(): InstrumentFamily
    {
        return match ($this) {
            self::Lyre4Cordes, self::Lyre7Cordes, self::Lyre8Cordes => InstrumentFamily::Lyre,
            self::UkuleleSoprano, self::UkuleleConcert, self::UkuleleTenor, self::UkuleleBaryton => InstrumentFamily::Ukulele,
            self::LuthMedieval, self::LuthRenaissance, self::LuthBaroque => InstrumentFamily::Luth,
            self::GuitareClassique => InstrumentFamily::GuitareClassique,
            self::GuitareElectrique => InstrumentFamily::GuitareElectrique,
            self::Basse => InstrumentFamily::Basse,
            self::HarpeClassique, self::HarpeCeltique, self::HarpeChromatique => InstrumentFamily::Harpe,
        };
    }

    /**
     * Types d'une famille, dans l'ordre de déclaration.
     *
     * @return list<self>
     */
    public static function forFamily(InstrumentFamily $family): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $type): bool => $type->family() === $family,
        ));
    }
}
