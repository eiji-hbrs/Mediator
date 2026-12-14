<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Objet d'une demande de contact (liste fermée : seul le libellé entre dans l'objet de l'email). */
enum ContactSubject: string implements TranslatableInterface
{
    case ConseilLyre = 'conseil_lyre';
    case ConseilUkulele = 'conseil_ukulele';
    case ConseilLuth = 'conseil_luth';
    case ConseilGuitare = 'conseil_guitare';
    case ConseilHarpe = 'conseil_harpe';
    case SuiviCommande = 'suivi_commande';
    case Autre = 'autre';

    /** Libellé traduit dans la langue courante (clé « enum.contact_subject.<valeur> », ADR 0005 D14). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('enum.contact_subject.'.$this->value, [], null, $locale);
    }

    /** Libellé français : conservé pour le back-office, les validations de saisie admin et l'objet de l'email de contact. */
    public function label(): string
    {
        return match ($this) {
            self::ConseilLyre => 'Conseil : lyres',
            self::ConseilUkulele => 'Conseil : ukulélés',
            self::ConseilLuth => 'Conseil : luths',
            self::ConseilGuitare => 'Conseil : guitares',
            self::ConseilHarpe => 'Conseil : harpes',
            self::SuiviCommande => 'Suivi de commande',
            self::Autre => 'Autre demande',
        };
    }
}
