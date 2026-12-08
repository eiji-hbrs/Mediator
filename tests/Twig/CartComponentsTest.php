<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Entity\Product;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartComponentsTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private function produit(int $prix = 12050, int $stock = 5): Product
    {
        return ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => $prix,
            'stock' => $stock,
        ]);
    }

    public function testLaPagePanierEstAccessibleAuxAnonymes(): void
    {
        $client = self::createClient();
        $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty', 'Votre panier est vide');
    }

    public function testLaFicheProduitAfficheLeBoutonDAjout(): void
    {
        $client = self::createClient();
        $produit = $this->produit();

        $client->request('GET', sprintf('/produit/%s/%s', $produit->getId()->toRfc4122(), $produit->getSlug()));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.add-to-cart [data-live-action-param="add"]');
        self::assertSelectorExists('.cart-count');
    }

    public function testAjoutAuPanierPuisSousTotalEnDirect(): void
    {
        $client = self::createClient();
        $produit = $this->produit(prix: 12050);
        $id = $produit->getId()->toRfc4122();

        $bouton = $this->createLiveComponent('AddToCartButton', ['productId' => $id], $client);
        $bouton->set('quantity', '2');
        $bouton->call('add');

        self::assertStringContainsString('Ajouté au panier', (string) $bouton->render());
        self::assertSame('1', $bouton->component()->quantity);

        $panier = $this->createLiveComponent('CartLive', [], $client);
        $rendu = (string) $panier->render();
        self::assertStringContainsString('241,00', $rendu);

        $panier->call('increment', ['id' => $id]);
        self::assertStringContainsString('361,50', (string) $panier->render());

        $panier->call('decrement', ['id' => $id]);
        $panier->call('decrement', ['id' => $id]);
        $panier->call('decrement', ['id' => $id]);
        self::assertStringContainsString('Votre panier est vide', (string) $panier->render());
    }

    public function testSaisieDeQuantitePlafonneeAuStock(): void
    {
        $client = self::createClient();
        $produit = $this->produit(stock: 3);
        $id = $produit->getId()->toRfc4122();

        $this->createLiveComponent('AddToCartButton', ['productId' => $id], $client)->call('add');

        $panier = $this->createLiveComponent('CartLive', [], $client);
        $panier->set('quantities', [$id => '9']);

        $rendu = (string) $panier->render();
        self::assertStringContainsString('Quantité limitée à 3', $rendu);
        self::assertSame([$id => 3], $panier->component()->quantities);
    }

    public function testRetraitEtVidage(): void
    {
        $client = self::createClient();
        $a = $this->produit();
        $b = $this->produit();

        foreach ([$a, $b] as $produit) {
            $this->createLiveComponent('AddToCartButton', ['productId' => $produit->getId()->toRfc4122()], $client)->call('add');
        }

        $panier = $this->createLiveComponent('CartLive', [], $client);
        $panier->call('remove', ['id' => $a->getId()->toRfc4122()]);
        $rendu = (string) $panier->render();
        self::assertSame(1, substr_count($rendu, 'Retirer '));

        $panier->call('clear');
        self::assertStringContainsString('Votre panier est vide', (string) $panier->render());
    }

    public function testLePanierAfficheLaLivraisonLeTotalEtLeBoutonPasserCommande(): void
    {
        $client = self::createClient();
        $produit = $this->produit(prix: 12050);
        $id = $produit->getId()->toRfc4122();
        $this->createLiveComponent('AddToCartButton', ['productId' => $id], $client)->call('add');

        $panier = $this->createLiveComponent('CartLive', [], $client);
        $rendu = (string) $panier->render();

        self::assertStringContainsString('Livraison', $rendu);
        self::assertStringContainsString('9,90', $rendu);
        // Total = sous-total (120,50) + livraison (9,90) = 130,40.
        self::assertStringContainsString('130,40', $rendu);
        self::assertStringContainsString('Passer commande', $rendu);

        $panier->call('increment', ['id' => $id]);
        // 2 x 120,50 + 9,90 = 250,90.
        self::assertStringContainsString('250,90', (string) $panier->render());
    }

    public function testLeBoutonPasserCommandeEstAbsentQuandLePanierEstVide(): void
    {
        $client = self::createClient();

        $rendu = (string) $this->createLiveComponent('CartLive', [], $client)->render();

        self::assertStringContainsString('Votre panier est vide', $rendu);
        self::assertStringNotContainsString('Passer commande', $rendu);
        self::assertStringNotContainsString('Livraison', $rendu);
    }

    public function testUnProduitEnRuptureAfficheUnMessage(): void
    {
        $client = self::createClient();
        $produit = $this->produit(stock: 0);

        $bouton = $this->createLiveComponent('AddToCartButton', ['productId' => $produit->getId()->toRfc4122()], $client);

        self::assertStringContainsString('pas disponible', (string) $bouton->render());
    }
}
