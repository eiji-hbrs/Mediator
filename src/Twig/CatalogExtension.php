<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\InstrumentFamily;
use App\Enum\InstrumentGroup;
use App\Service\CatalogOverview;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Intl\Countries;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** Affichage du catalogue : prix (centimes -> euros) et familles de navigation. */
final class CatalogExtension
{
    public function __construct(private readonly CatalogOverview $overview)
    {
    }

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

    /** Nom français d'un pays d'après son code ISO (le code est renvoyé tel quel s'il est inconnu). */
    #[AsTwigFilter('country_name')]
    public function countryName(string $code): string
    {
        return Countries::exists($code) ? Countries::getName($code, 'fr') : $code;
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
