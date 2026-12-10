<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Fiche produit du design : galerie, produits similaires, fil d'Ariane et blocs optionnels. */
final class FicheProduitGalerieTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function url(Product $produit): string
    {
        return '/produit/'.$produit->getId()->toRfc4122().'/'.$produit->getSlug();
    }

    /** @param list<string> $supplementaires */
    private function avecGalerie(array $supplementaires, ?string $principale = 'demo-basse-1.jpg'): Product
    {
        $produit = ProductFactory::createOne(['isActive' => true, 'imageFilename' => $principale]);
        foreach ($supplementaires as $rang => $nom) {
            $produit->addImage((new ProductImage())->setImageFilename($nom)->setPosition($rang));
        }
        self::getContainer()->get('doctrine')->getManager()->flush();

        return $produit;
    }

    public function testLaGalerieAfficheUneVignettePourChaqueImage(): void
    {
        $client = self::createClient();
        $produit = $this->avecGalerie(['demo-basse-2.jpg', 'demo-guitare_classique-1.jpg']);

        $crawler = $client->request('GET', $this->url($produit));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller="gallery"] img[data-gallery-target="main"]');
        $vignettes = $crawler->filter('[data-controller="gallery"] button[data-gallery-target="thumb"]');
        self::assertCount(3, $vignettes, 'Image principale + 2 images de galerie.');

        foreach ($vignettes as $rang => $noeud) {
            self::assertSame('gallery#show', $noeud->getAttribute('data-action'));
            self::assertNotSame('', $noeud->getAttribute('data-gallery-src-param'), 'URL de l\'image agrandie.');
            self::assertNotSame('', $noeud->getAttribute('data-gallery-alt-param'));
            self::assertSame(0 === $rang ? 'true' : 'false', $noeud->getAttribute('aria-pressed'), 'Seule la première vignette est active au départ.');
        }
        self::assertSame($produit->getName(), $vignettes->eq(0)->attr('data-gallery-alt-param'));
        self::assertStringContainsString('vue 2', (string) $vignettes->eq(1)->attr('data-gallery-alt-param'));
    }

    public function testLImagePrincipaleAfficheeEstLaPremiere(): void
    {
        $client = self::createClient();
        $produit = $this->avecGalerie(['demo-basse-2.jpg']);

        $crawler = $client->request('GET', $this->url($produit));

        $principale = (string) $crawler->filter('img[data-gallery-target="main"]')->attr('src');
        $premiere = (string) $crawler->filter('button[data-gallery-target="thumb"]')->first()->attr('data-gallery-src-param');
        self::assertSame($premiere, $principale);
        self::assertStringContainsString('demo-basse-1.jpg', $principale);
    }

    public function testUneSeuleImageNAffichePasDeVignettes(): void
    {
        $client = self::createClient();
        $produit = $this->avecGalerie([]);

        $client->request('GET', $this->url($produit));

        self::assertSelectorExists('img[data-gallery-target="main"]');
        self::assertSelectorNotExists('button[data-gallery-target="thumb"]');
    }

    public function testSansImageLaFicheAfficheUnVisuelDeSubstitution(): void
    {
        $client = self::createClient();
        $produit = $this->avecGalerie([], null);

        $client->request('GET', $this->url($produit));

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('img[data-gallery-target="main"]');
        self::assertSelectorExists('[data-controller="gallery"] [role="img"][aria-label^="Aucune image"]');
    }

    public function testLesImagesDeGalerieSeulesSuffisentSansImagePrincipale(): void
    {
        $client = self::createClient();
        $produit = $this->avecGalerie(['demo-basse-2.jpg', 'demo-basse-1.jpg'], null);

        $crawler = $client->request('GET', $this->url($produit));

        self::assertCount(2, $crawler->filter('button[data-gallery-target="thumb"]'));
        self::assertSelectorExists('img[data-gallery-target="main"]');
    }

    public function testLesProduitsSimilairesSontAffichesQuandIlsExistent(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => true, 'instrumentType' => InstrumentType::UkuleleTenor, 'name' => 'Ukulélé principal']);
        ProductFactory::createOne(['isActive' => true, 'instrumentType' => InstrumentType::UkuleleSoprano, 'name' => 'Ukulélé voisin']);
        ProductFactory::createOne(['isActive' => false, 'instrumentType' => InstrumentType::UkuleleSoprano, 'name' => 'Ukulélé masqué']);

        $client->request('GET', $this->url($produit));

        self::assertSelectorExists('section[aria-labelledby="titre-similaires"]');
        self::assertSelectorTextContains('section[aria-labelledby="titre-similaires"]', 'Ukulélé voisin');
        self::assertSelectorTextNotContains('section[aria-labelledby="titre-similaires"]', 'Ukulélé masqué');
        self::assertSelectorTextNotContains('section[aria-labelledby="titre-similaires"]', 'Ukulélé principal');
        self::assertSelectorExists('section[aria-labelledby="titre-similaires"] a[href="/instruments#ukulele"]');
    }

    public function testSansProduitSimilaireLaSectionEstAbsente(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => true, 'instrumentType' => InstrumentType::HarpeChromatique]);

        $client->request('GET', $this->url($produit));

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('section[aria-labelledby="titre-similaires"]');
    }

    public function testLeFilArianeMeneVersLeCatalogueEtLaSectionDuGroupe(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => true, 'instrumentType' => InstrumentType::HarpeCeltique, 'name' => 'Harpe d\'Ariane']);

        $crawler = $client->request('GET', $this->url($produit));

        $fil = $crawler->filter('nav.breadcrumb');
        self::assertCount(1, $fil->filter('a[href="/"]'));
        self::assertCount(1, $fil->filter('a[href="/instruments"]'));
        self::assertCount(1, $fil->filter('a[href="/instruments#harpe"]'));
        self::assertStringContainsString('Harpes', $fil->filter('a[href="/instruments#harpe"]')->text());
        self::assertSame('Harpe d\'Ariane', trim($fil->filter('[aria-current="page"]')->text()));
        self::assertStringNotContainsString('?famille', $fil->html());
    }

    public function testLesBlocsRenseignesSontAffichesAvecLeurContenu(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne([
            'isActive' => true,
            'reference' => 'MED-HAR-001',
            'origin' => 'France',
            'summary' => 'Une harpe de concert.',
            'highlights' => [['label' => 'Cordes', 'value' => '36'], ['label' => 'Pédales', 'value' => '7']],
            'specifications' => [['label' => 'Bois', 'value' => 'Érable'], ['label' => 'Hauteur', 'value' => '170 cm']],
        ]);

        $crawler = $client->request('GET', $this->url($produit));

        self::assertSelectorTextContains('.product-reference', 'MED-HAR-001');
        self::assertSelectorTextContains('.product-origin', 'France');
        self::assertSelectorTextContains('.product-summary', 'Une harpe de concert.');
        self::assertCount(2, $crawler->filter('.product-highlights dt'));
        self::assertCount(2, $crawler->filter('.product-specifications dt'));
        self::assertSelectorTextContains('.product-highlights', '36');
        self::assertSelectorTextContains('.product-specifications', '170 cm');
        self::assertSelectorTextContains('.product-delivery', "9,90\u{00A0}€");
    }

    public function testLesBlocsNonRenseignesSontMasques(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => true, 'reference' => '', 'summary' => null, 'origin' => null]);

        $client->request('GET', $this->url($produit));

        self::assertResponseIsSuccessful();
        foreach (['.product-reference', '.product-summary', '.product-origin', '.product-highlights', '.product-specifications'] as $bloc) {
            self::assertSelectorNotExists($bloc, 'Le bloc '.$bloc.' doit être masqué quand il est vide.');
        }
        self::assertSelectorExists('.product-description');
    }

    public function testLEncartDeLivraisonPrendToutLaLargeurSansCaracteristiques(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => true]);

        $client->request('GET', $this->url($produit));

        self::assertSelectorExists('aside.product-delivery.lg\:col-span-12');
    }

    public function testUnProduitInactifRepond404MemeAvecGalerie(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['isActive' => false, 'imageFilename' => 'demo-basse-1.jpg']);

        $client->request('GET', $this->url($produit));

        self::assertResponseStatusCodeSame(404);
    }
}
