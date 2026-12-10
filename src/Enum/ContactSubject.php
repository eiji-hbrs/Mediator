<?php

declare(strict_types=1);

namespace App\Enum;

/** Objet d'une demande de contact (liste fermée : seul le libellé entre dans l'objet de l'email). */
enum ContactSubject: string
{
    case ConseilLyre = 'conseil_lyre';
    case ConseilUkulele = 'conseil_ukulele';
    case ConseilLuth = 'conseil_luth';
    case ConseilGuitare = 'conseil_guitare';
    case ConseilHarpe = 'conseil_harpe';
    case SuiviCommande = 'suivi_commande';
    case Autre = 'autre';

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
