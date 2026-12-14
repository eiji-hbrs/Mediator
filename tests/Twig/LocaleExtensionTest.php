<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\LocaleExtension;
use App\Twig\CatalogExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\LocaleSwitcher;

/** `locale_url()` : repli sur l'accueil, langue inconnue, requêtes non sûres ; `local_datetime` : fuseau (ADR 0005 D7, D13). */
final class LocaleExtensionTest extends KernelTestCase
{
    private function extension(Request $requete): LocaleExtension
    {
        self::bootKernel();
        $pile = self::getContainer()->get(RequestStack::class);
        $pile->push($requete);

        return self::getContainer()->get(LocaleExtension::class);
    }

    public function testRepliSurLAccueilQuandLaPageNAPasDeRoute(): void
    {
        // Page d'erreur 404 : aucune route n'a été résolue.
        $extension = $this->extension(Request::create('/en/page-inexistante'));

        self::assertSame('/', $extension->url('fr'));
        self::assertSame('/en/', $extension->url('en'));
        self::assertSame('/es/', $extension->url('es'));
        self::assertSame('http://localhost/es/', $extension->url('es', true));
    }

    public function testRepliSurLAccueilPourUneRequeteNonSure(): void
    {
        $requete = Request::create('/en/inscription', 'POST');
        $requete->attributes->set('_route', 'app_register');
        $requete->attributes->set('_route_params', ['_locale' => 'en']);

        self::assertSame('/es/', $this->extension($requete)->url('es'));
    }

    public function testUneLangueNonActiveeRetombeSurLaLangueParDefaut(): void
    {
        $requete = Request::create('/en/maisons');
        $requete->attributes->set('_route', 'app_brands');
        $requete->attributes->set('_route_params', ['_locale' => 'en']);

        self::assertSame('/maisons', $this->extension($requete)->url('de'));
    }

    public function testLesParametresTechniquesNeSontPasRecopies(): void
    {
        $requete = Request::create('/en/maisons?a=1');
        $requete->attributes->set('_route', 'app_brands');
        $requete->attributes->set('_route_params', ['_locale' => 'en', '_live_component' => 'X']);

        self::assertSame('/es/maisons?a=1', $this->extension($requete)->url('es'));
    }

    public function testLHeureEstConvertieDansLeFuseauDeLApplication(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(CatalogExtension::class);
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('fr');
        $fuseau = date_default_timezone_get();

        $utc = new \DateTimeImmutable('2026-12-14 23:30:00', new \DateTimeZone('UTC'));
        $attendu = (new \IntlDateFormatter('fr', \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT, $fuseau))
            ->format($utc->setTimezone(new \DateTimeZone($fuseau)));

        self::assertSame($attendu, $extension->localDatetime($utc), 'Un instant UTC est affiché à l\'heure du fuseau de l\'application.');
        // Même instant exprimé dans un autre fuseau : même affichage.
        $newYork = $utc->setTimezone(new \DateTimeZone('America/New_York'));
        self::assertSame($extension->localDatetime($utc), $extension->localDatetime($newYork));
    }
}
