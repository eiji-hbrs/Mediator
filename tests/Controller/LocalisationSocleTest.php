<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Socle de la traduction (ADR 0005, lot 1) : routes préfixées, accès protégés, connexion et sélecteur. */
final class LocalisationSocleTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @return iterable<string, array{string, string}> */
    public static function pagesProtegees(): iterable
    {
        yield 'fr compte' => ['/compte', '/connexion'];
        yield 'en compte' => ['/en/compte', '/en/connexion'];
        yield 'es compte' => ['/es/compte', '/es/connexion'];
        yield 'en commandes' => ['/en/compte/commandes', '/en/connexion'];
        yield 'es commande' => ['/es/commande', '/es/connexion'];
        yield 'en commande' => ['/en/commande', '/en/connexion'];
    }

    #[DataProvider('pagesProtegees')]
    public function testLesPagesProtegeesRedirigentVersLaConnexionDeLaMemeLangue(string $url, string $connexion): void
    {
        $client = self::createClient();
        $client->request('GET', $url);

        self::assertResponseRedirects($connexion);
    }

    #[DataProvider('pagesProtegees')]
    public function testUnClientConnecteAccedeAuxPagesProtegees(string $url, string $connexion): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', $url);

        self::assertStringNotContainsString('connexion', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testLesLanguesNonActiveesRepondent404(): void
    {
        $client = self::createClient();
        foreach (['/de/', '/nl/', '/en/admin'] as $url) {
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    public function testLeSelecteurPointeVersLaMemePageDansChaqueLangue(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/en/maisons');

        self::assertResponseIsSuccessful();
        self::assertSame('en', $crawler->filter('html')->attr('lang'));
        $liens = $crawler->filter('nav.language-switcher')->first()->filter('a');
        self::assertCount(3, $liens);
        self::assertSame('/maisons', $liens->eq(0)->attr('href'));
        self::assertSame('/en/maisons', $liens->eq(1)->attr('href'));
        self::assertSame('/es/maisons', $liens->eq(2)->attr('href'));
        self::assertSame('true', $liens->eq(1)->attr('aria-current'));
        self::assertNull($liens->eq(0)->attr('aria-current'));
    }

    public function testHreflangEtCanonical(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/es/maisons');

        self::assertSame('http://localhost/es/maisons', $crawler->filter('link[rel=canonical]')->attr('href'));
        self::assertSame('http://localhost/maisons', $crawler->filter('link[hreflang=x-default]')->attr('href'));
        self::assertSame('http://localhost/en/maisons', $crawler->filter('link[hreflang=en]')->attr('href'));
        self::assertSame('http://localhost/maisons', $crawler->filter('link[hreflang=fr]')->attr('href'));
    }

    public function testLEntreeActiveDuMenuNeDependPasDeLaLangue(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/es/contact');

        self::assertGreaterThan(0, $crawler->filter('header nav a[aria-current=page][href="/es/contact"]')->count());
    }

    public function testLeRouteurDesComposantsLiveEstLocalise(): void
    {
        $router = self::getContainer()->get('router');

        self::assertSame('/en/_components/Foo/bar', $router->generate('ux_live_component', ['_live_component' => 'Foo', '_live_action' => 'bar', '_locale' => 'en']));
        self::assertSame('/_components/Foo/bar', $router->generate('ux_live_component', ['_live_component' => 'Foo', '_live_action' => 'bar', '_locale' => 'fr']));
    }

    /** @return iterable<string, array{string}> */
    public static function langues(): iterable
    {
        yield 'en' => ['en'];
        yield 'es' => ['es'];
    }

    #[DataProvider('langues')]
    public function testConnexionPuisDeconnexionRestentDansLaLangue(string $langue): void
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        $utilisateur = UserFactory::createOne();

        $client->request('GET', "/$langue/connexion");
        $client->submitForm(['en' => 'Log in', 'es' => 'Iniciar sesión'][$langue], ['_username' => $utilisateur->getEmail(), '_password' => UserFactory::DEFAULT_PASSWORD]);
        self::assertResponseRedirects("/$langue/");

        $crawler = $client->followRedirect();
        $lien = $crawler->filter("header a[href^='/$langue/deconnexion']")->first()->attr('href');
        $client->request('GET', (string) $lien);
        self::assertResponseRedirects("/$langue/");
    }
}
