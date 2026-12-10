<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit du lot 8, I4 : le texte alternatif saisi est affiché ; à défaut « — vue N ». */
final class FicheProduitAltTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function url(Product $p): string
    {
        return '/produit/'.$p->getId()->toRfc4122().'/'.$p->getSlug();
    }

    public function testLAltSaisiEstAfficheSurLImagePrincipaleDeGalerieEtLesVignettes(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => true, 'imageFilename' => null, 'name' => 'Luth test']);
        $produit->addImage((new ProductImage())->setImageFilename('demo-basse-1.jpg')->setPosition(0)->setAlt('Table en épicéa'));
        $produit->addImage((new ProductImage())->setImageFilename('demo-basse-2.jpg')->setPosition(1));
        self::getContainer()->get('doctrine')->getManager()->flush();

        $crawler = $client->request('GET', $this->url($produit));

        self::assertResponseIsSuccessful();
        self::assertSame('Table en épicéa', $crawler->filter('img[data-gallery-target="main"]')->attr('alt'), 'L\'alt saisi doit être celui de l\'image affichée.');
        $vignettes = $crawler->filter('button[data-gallery-target="thumb"]');
        self::assertCount(2, $vignettes);
        self::assertSame('Table en épicéa', $vignettes->eq(0)->attr('data-gallery-alt-param'));
        self::assertSame('Luth test — vue 2', $vignettes->eq(1)->attr('data-gallery-alt-param'), 'Sans alt : « nom — vue N ».');
    }

    public function testSansAltLImagePrincipaleUtiliseLeNomDuProduit(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => true, 'imageFilename' => 'demo-basse-1.jpg', 'name' => 'Basse test']);
        $produit->addImage((new ProductImage())->setImageFilename('demo-basse-2.jpg')->setPosition(0));
        self::getContainer()->get('doctrine')->getManager()->flush();

        $crawler = $client->request('GET', $this->url($produit));

        self::assertSame('Basse test', $crawler->filter('img[data-gallery-target="main"]')->attr('alt'));
        self::assertSame('Basse test', $crawler->filter('button[data-gallery-target="thumb"]')->eq(0)->attr('data-gallery-alt-param'));
        self::assertSame('Basse test — vue 2', $crawler->filter('button[data-gallery-target="thumb"]')->eq(1)->attr('data-gallery-alt-param'));
    }
}
