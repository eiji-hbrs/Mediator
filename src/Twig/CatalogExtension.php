<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\InstrumentFamily;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** Affichage du catalogue : prix (centimes -> euros) et familles de navigation. */
final class CatalogExtension
{
    /**
     * Formate des centimes en euros à la française (ex. 189000 -> « 1 890,00 € »).
     * Arithmétique entière uniquement : aucune valeur flottante.
     */
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);
        $euros = (string) intdiv($cents, 100);
        $euros = preg_replace('/\B(?=(\d{3})+(?!\d))/', "\u{202F}", $euros) ?? $euros;

        return sprintf("%s%s,%02d\u{00A0}€", $sign, $euros, $cents % 100);
    }

    /** @return list<InstrumentFamily> */
    #[AsTwigFunction('instrument_families')]
    public function families(): array
    {
        return InstrumentFamily::cases();
    }
}
