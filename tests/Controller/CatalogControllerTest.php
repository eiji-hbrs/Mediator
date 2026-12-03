<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Product;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Story\AppStory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaListeAfficheDesProduits(): void
    {
        $client = self::createClient();
        AppStory::load();

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(12, $crawler->filter('article.card'), 'La première page doit contenir 12 produits.');
        self::assertSelectorExists('.badge-out', 'Au moins un produit est en rupture de stock.');
        self::assertSelectorExists('nav.pagination');
    }

    public function testLeFiltreParFamilleNeMontreQueCetteFamille(): void
    {
        $client = self::createClient();
        AppStory::load();

        $crawler = $client->request('GET', '/?famille=ukulele');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('article.card')->count());
        foreach ($crawler->filter('.card-family') as $noeud) {
            self::assertStringStartsWith('Ukulélé', trim($noeud->textContent), 'Seuls les sous-types de la famille Ukulélé sont attendus.');
        }
    }

    public function testUneFamilleInvalideRepond404(): void
    {
        $client = self::createClient();

        $client->request('GET', '/?famille=trompette');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLaListeMasqueLesProduitsInactifs(): void
    {
        $client = self::createClient();
        ProductFactory::createOne(['name' => 'Produit masqué', 'isActive' => false]);
        ProductFactory::createOne(['name' => 'Produit visible', 'isActive' => true]);

        $client->request('GET', '/');

        self::assertSelectorTextContains('main', 'Produit visible');
        self::assertSelectorTextNotContains('main', 'Produit masqué');
    }

    public function testLaPageDetailAfficheLePrixFormate(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne([
            'name' => 'Luth de test',
            'instrumentType' => InstrumentType::LuthRenaissance,
            'priceInCents' => 189050,
            'stock' => 3,
            'isActive' => true,
        ]);

        $client->request('GET', $this->urlCanonique($produit));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Luth de test');
        self::assertSelectorTextContains('.product-price', "1\u{202F}890,50\u{00A0}€");
        self::assertSelectorTextContains('.badge-in', '3 disponibles');
    }

    public function testLaCarteAfficheLaMarqueEtLeSousType(): void
    {
        $client = self::createClient();
        ProductFactory::createOne([
            'name' => 'Ukulélé de carte',
            'instrumentType' => InstrumentType::UkuleleTenor,
            'brand' => 'Kala',
            'isActive' => true,
        ]);

        $client->request('GET', '/');

        self::assertSelectorTextContains('article.card .card-brand', 'Kala');
        self::assertSelectorTextContains('article.card .card-family', 'Ukulélé ténor');
    }

    public function testLeFilArianeDUnUkuleleMontreLeSousType(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne([
            'name' => 'Ukulélé baryton de test',
            'instrumentType' => InstrumentType::UkuleleBaryton,
            'isActive' => true,
        ]);

        $client->request('GET', $this->urlCanonique($produit));

        self::assertSelectorTextContains('nav.breadcrumb', 'Ukulélé baryton', 'Le sous-type doit figurer dans le fil d\'Ariane.');
    }

    public function testLeFilArianeDUneGuitareNeRepetePasLeSousType(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne([
            'name' => 'Guitare de test',
            'instrumentType' => InstrumentType::GuitareElectrique,
            'isActive' => true,
        ]);

        $crawler = $client->request('GET', $this->urlCanonique($produit));

        self::assertSame(
            1,
            substr_count($crawler->filter('nav.breadcrumb')->text(), 'Guitare électrique'),
            'Le libellé de la guitare ne doit apparaître qu\'une fois dans le fil d\'Ariane.',
        );
    }

    public function testUnProduitInactifRepond404(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['name' => 'Ancien modèle', 'isActive' => false]);

        $client->request('GET', $this->urlCanonique($produit));

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnUuidInconnuRepond404(): void
    {
        $client = self::createClient();

        $client->request('GET', '/produit/0190f0c0-0000-7000-8000-000000000000/inconnu');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnMauvaisSlugRedirigeVersLUrlCanonique(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['name' => 'Harpe celtique', 'isActive' => true]);

        $client->request('GET', '/produit/'.$produit->getId()->toRfc4122().'/mauvais-slug');

        self::assertResponseStatusCodeSame(301);
        self::assertResponseRedirects($this->urlCanonique($produit), 301);
    }

    private function urlCanonique(Product $produit): string
    {
        return '/produit/'.$produit->getId()->toRfc4122().'/'.$produit->getSlug();
    }
}
