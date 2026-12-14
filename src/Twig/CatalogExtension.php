<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\InstrumentFamily;
use App\Enum\InstrumentGroup;
use App\Service\CatalogOverview;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** Affichage du catalogue : prix (centimes -> euros) et familles de navigation. */
final class CatalogExtension
{
    public function __construct(
        private readonly CatalogOverview $overview,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * Formate des centimes en euros selon la langue courante (ADR 0005 D13) :
     * fr « 1 890,00 € », en « €1,890.00 », es « 1890,00 € ».
     * Arithmétique entière uniquement : aucune valeur flottante. Seuls les séparateurs, le groupement
     * de la partie entière et la place du symbole sont lus dans les données de la langue (ICU).
     */
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents): string
    {
        $locale = $this->localeSwitcher->getLocale();
        $decimal = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
        $currency = new \NumberFormatter($locale . '@currency=EUR', \NumberFormatter::CURRENCY);

        $sign = $cents < 0 ? $decimal->getSymbol(\NumberFormatter::MINUS_SIGN_SYMBOL) : '';
        $cents = abs($cents);
        $entier = (string) $decimal->format(intdiv($cents, 100));
        $montant = sprintf('%s%s%02d', $entier, $decimal->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL), $cents % 100);
        $symbole = $currency->getSymbol(\NumberFormatter::CURRENCY_SYMBOL);

        // Place du symbole et espacement tels que le motif de la langue les prévoit (« ¤#,##0.00 » ou « #,##0.00 ¤ »).
        $motif = (string) preg_replace('/;.*$/s', '', $currency->getPattern());
        if (str_starts_with($motif, '¤')) {
            preg_match('/^¤(\s*)/u', $motif, $m);

            return $sign . $symbole . ($m[1] ?? '') . $montant;
        }
        preg_match('/(\s*)¤$/u', $motif, $m);

        return $sign . $montant . ($m[1] ?? '') . $symbole;
    }

    /** Nom d'un pays d'après son code ISO, dans la langue courante (le code est renvoyé tel quel s'il est inconnu). */
    #[AsTwigFilter('country_name')]
    public function countryName(string $code): string
    {
        return Countries::exists($code) ? Countries::getName($code, $this->localeSwitcher->getLocale()) : $code;
    }

    /** Date et heure (jour en style moyen, heure courte) dans la langue courante, fuseau par défaut de l'application. */
    #[AsTwigFilter('local_datetime')]
    public function localDatetime(\DateTimeInterface $date): string
    {
        $formatter = new \IntlDateFormatter(
            $this->localeSwitcher->getLocale(),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::SHORT,
            date_default_timezone_get(),
        );

        return (string) $formatter->format($date);
    }

    /** @return list<InstrumentFamily> */
    #[AsTwigFunction('instrument_families')]
    public function families(): array
    {
        return InstrumentFamily::cases();
    }

    /** @return list<InstrumentGroup> les 5 groupes d'instruments (menu et sections du catalogue) */
    #[AsTwigFunction('instrument_groups')]
    public function groups(): array
    {
        return $this->overview->groups();
    }

    /**
     * Marques des produits actifs par groupe (menu « Maisons »).
     *
     * @return array<string, list<array{name: string, family: string}>>
     */
    #[AsTwigFunction('catalog_brands')]
    public function brands(): array
    {
        return $this->overview->brandsByGroup();
    }

    /** Identifiant d'ancre ASCII (« Maison Camac » -> « maison-camac »). */
    #[AsTwigFilter('slug')]
    public function slug(string $texte): string
    {
        return strtolower((new AsciiSlugger('fr'))->slug($texte)->toString());
    }
}
