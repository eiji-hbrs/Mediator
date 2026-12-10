<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PageSansHoteTiersTest extends WebTestCase
{
    public function testLaPageDeConnexionNeReferenceAucunHoteTiersEtLieLaFeuilleDeStyle(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/connexion');
        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        preg_match_all('#https?://([^/"\'\s<>?:]+)#i', $html, $m);
        $tiers = array_values(array_unique(array_filter(
            $m[1],
            static fn (string $h): bool => !\in_array(strtolower($h), ['localhost', 'www.w3.org'], true),
        )));
        self::assertSame([], $tiers, 'Hôtes tiers référencés dans le HTML : '.implode(', ', $tiers));

        self::assertGreaterThan(
            0,
            $crawler->filter('link[rel="stylesheet"]')->count() + preg_match_all('#"[^"]*app[^"]*\.css"#', $html),
            'La feuille de style compilée doit être liée.',
        );
        self::assertMatchesRegularExpression('#/assets/styles/app-[^"\']+\.css#', $html, 'La feuille app.css (Tailwind compilé) doit être référencée.');
    }
}
