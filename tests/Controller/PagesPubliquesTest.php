<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Story\AppStory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Accueil, maisons et blocs optionnels de la fiche produit (lot 5 du design). */
final class PagesPubliquesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLAccueilAfficheLaCitationDeBBKingSansAutreAuteur(): void
    {
        $client = self::createClient();
        AppStory::load();

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('blockquote', 'personne ne peut vous le retirer');
        self::assertSelectorTextContains('blockquote cite', 'B.B. King');
        self::assertSelectorTextNotContains('main', 'Segovia');
        self::assertCount(5, $client->getCrawler()->filter('section[aria-labelledby="titre-categories"] a[href^="/instruments#"]'), 'Un lien par groupe d\'instruments.');
    }

    public function testLesMaisonsSontDeriveesDesProduitsActifs(): void
    {
        $client = self::createClient();
        ProductFactory::createOne(['brand' => 'Maison Camac', 'instrumentType' => InstrumentType::HarpeCeltique, 'isActive' => true]);
        ProductFactory::createOne(['brand' => 'Fantôme', 'isActive' => false]);

        $client->request('GET', '/maisons');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('article#maison-camac');
        self::assertSelectorTextNotContains('main', 'Fantôme');
    }

    public function testLaFicheMasqueLesBlocsVides(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => true, 'imageFilename' => null]);

        $client->request('GET', '/produit/'.$produit->getId()->toRfc4122().'/'.$produit->getSlug());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.product-highlights');
        self::assertSelectorNotExists('.product-specifications');
        self::assertSelectorNotExists('.product-origin');
        self::assertSelectorNotExists('[data-controller="gallery"] [data-gallery-target="thumb"]');
        self::assertSelectorExists('.product-delivery');
        self::assertSelectorExists('.add-to-cart');
        self::assertSelectorExists('[role="img"][aria-label="Aucune image pour '.$produit->getName().'"]', 'Le repli « aucune image » doit s\'afficher sur la fiche.');
    }

    public function testLeCatalogueAfficheLeRepliPourUnProduitSansImage(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => true, 'imageFilename' => null]);

        $client->request('GET', '/instruments');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[role="img"][aria-label="Aucune image pour '.$produit->getName().'"]', 'Le repli « aucune image » doit s\'afficher dans le catalogue.');
    }

    public function testLaFicheAfficheLesBlocsRenseignes(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne([
            'isActive' => true,
            'origin' => 'Allemagne',
            'highlights' => [['label' => 'Cordes', 'value' => '7']],
            'specifications' => [['label' => 'Bois', 'value' => 'Érable']],
        ]);

        $client->request('GET', '/produit/'.$produit->getId()->toRfc4122().'/'.$produit->getSlug());

        self::assertSelectorTextContains('.product-origin', 'Allemagne');
        self::assertSelectorTextContains('.product-highlights', 'Cordes');
        self::assertSelectorTextContains('.product-specifications', 'Érable');
    }
}
