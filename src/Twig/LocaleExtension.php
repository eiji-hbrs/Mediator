<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Sélecteur de langue et référencement (ADR 0005 D7 et D9) : URL de la page courante dans une autre langue.
 *
 * Seules des routes nommées sont générées (jamais d'URL lue dans la requête) : aucune redirection ouverte.
 */
final class LocaleExtension
{
    /** Noms de langue, écrits dans leur propre langue (libellé accessible du sélecteur). */
    private const NOMS = ['fr' => 'Français', 'en' => 'English', 'es' => 'Español'];

    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%kernel.enabled_locales%')]
        private readonly array $enabledLocales,
        #[Autowire('%kernel.default_locale%')]
        private readonly string $defaultLocale,
    ) {
    }

    /** @return list<string> langues activées, dans l'ordre de la configuration */
    #[AsTwigFunction('enabled_locales')]
    public function locales(): array
    {
        return array_values($this->enabledLocales);
    }

    /** Nom de la langue dans cette langue (« Français », « English », « Español »). */
    #[AsTwigFunction('locale_name')]
    public function name(string $locale): string
    {
        return self::NOMS[$locale] ?? $locale;
    }

    /**
     * URL de la page courante dans la langue demandée : même route, mêmes paramètres de route et même chaîne
     * de requête. Le routeur remplace `_route` par le nom canonique (sans suffixe « .en ») et ne conserve pas
     * `_canonical_route` dans la requête : `_route` suffit. Repli sur l'accueil quand la page n'a pas de route
     * (page d'erreur) ou n'est pas une lecture (réponse d'un POST, ex. formulaire invalide).
     */
    #[AsTwigFunction('locale_url')]
    public function url(string $locale, bool $absolute = false): string
    {
        $type = $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH;

        if (!\in_array($locale, $this->enabledLocales, true)) {
            $locale = $this->defaultLocale;
        }

        $request = $this->requestStack->getMainRequest();
        $canonique = $request?->attributes->get('_route');

        if ($request !== null && \is_string($canonique) && $request->isMethodSafe()) {
            /** @var array<string, mixed> $parametres */
            $parametres = (array) $request->attributes->get('_route_params', []);
            // Les paramètres techniques (_locale, _live_component…) sont recalculés, jamais recopiés.
            $parametres = array_filter($parametres, static fn (string|int $cle): bool => !str_starts_with((string) $cle, '_'), \ARRAY_FILTER_USE_KEY);
            $parametres = array_merge($request->query->all(), $parametres, ['_locale' => $locale]);

            try {
                return $this->urlGenerator->generate($canonique, $parametres, $type);
            } catch (ExceptionInterface) {
                // Route sans variante pour cette langue : repli sur l'accueil ci-dessous.
            }
        }

        return $this->urlGenerator->generate('app_home', ['_locale' => $locale], $type);
    }
}
