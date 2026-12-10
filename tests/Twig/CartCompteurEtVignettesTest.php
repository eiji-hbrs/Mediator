<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Entity\Product;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression : compteur du panier juste sur toutes les pages après un ajout depuis une fiche,
 * rafraîchissement des composants Live du panier au retour dans l'historique (contrôleur Stimulus
 * `live-refresh`), vignettes des produits dans le panier, le récapitulatif de commande et le détail.
 *
 * Cause du bogue signalé (2026-12-10) : le serveur renvoyait le bon nombre ; le navigateur réaffichait,
 * au bouton « Précédent », la copie de la page gardée en cache (bfcache ou cache HTTP), avec l'ancien compteur.
 */
final class CartCompteurEtVignettesTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private function produit(?string $image = null): Product
    {
        return ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => 12050,
            'stock' => 5,
            'imageFilename' => $image,
        ]);
    }

    private function ajouter(KernelBrowser $client, Product $produit, string $quantite): void
    {
        $bouton = $this->createLiveComponent('AddToCartButton', ['productId' => $produit->getId()->toRfc4122()], $client);
        $bouton->set('quantity', $quantite);
        $bouton->call('add');
        self::assertStringContainsString('Ajouté au panier', (string) $bouton->render());
    }

    public function testLeCompteurEstJusteSurLesAutresPagesApresUnAjout(): void
    {
        $client = self::createClient();
        $produit = $this->produit();

        $client->request('GET', sprintf('/produit/%s/%s', $produit->getId()->toRfc4122(), $produit->getSlug()));
        self::assertSelectorTextSame('.cart-count', '0');

        $this->ajouter($client, $produit, '2');

        foreach (['/', '/instruments', '/maisons', '/panier', sprintf('/produit/%s/%s', $produit->getId()->toRfc4122(), $produit->getSlug())] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertSelectorTextSame('.cart-count', '2', $url);
        }
    }

    public function testLesComposantsDuPanierSeRafraichissentAuRetourDansLHistorique(): void
    {
        $client = self::createClient();
        $this->ajouter($client, $this->produit(), '1');

        $crawler = $client->request('GET', '/panier');

        $compteur = $crawler->filter('[data-live-name-value="CartCounter"]');
        self::assertCount(1, $compteur);
        self::assertContains('live-refresh', explode(' ', (string) $compteur->attr('data-controller')));
        self::assertContains('live', explode(' ', (string) $compteur->attr('data-controller')));

        $panier = $crawler->filter('[data-live-name-value="CartLive"]');
        self::assertCount(1, $panier);
        self::assertContains('live-refresh', explode(' ', (string) $panier->attr('data-controller')));
    }

    public function testLeControleurLiveRefreshExisteEtEcouteLaRestaurationDePage(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/controllers/live_refresh_controller.js');

        self::assertStringContainsString('pageshow', $source);
        self::assertStringContainsString('persisted', $source);
        self::assertStringContainsString('back_forward', $source);
        self::assertStringContainsString('getComponent', $source);
    }

    public function testLePanierAfficheLaVignetteOuUnRepli(): void
    {
        $client = self::createClient();
        $avecImage = $this->produit('demo-vignette.jpg');
        $sansImage = $this->produit();
        $this->ajouter($client, $avecImage, '1');
        $this->ajouter($client, $sansImage, '1');

        $crawler = $client->request('GET', '/panier');

        $image = $crawler->filter('.cart-table img.cart-thumb');
        self::assertCount(1, $image);
        self::assertSame($avecImage->getName(), $image->attr('alt'));
        self::assertStringContainsString('product_thumb', (string) $image->attr('src'));
        self::assertStringContainsString('demo-vignette.jpg', (string) $image->attr('src'));

        $repli = $crawler->filter('.cart-table .cart-thumb[role="img"]');
        self::assertCount(1, $repli);
        self::assertSame('Aucune image pour '.$sansImage->getName(), $repli->attr('aria-label'));
    }
}
