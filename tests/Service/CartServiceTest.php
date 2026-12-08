<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Product;
use App\Enum\InstrumentType;
use App\Exception\CartException;
use App\Factory\ProductFactory;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CartServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private CartService $cart;
    private Session $session;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        self::getContainer()->get(RequestStack::class)->push($request);

        $this->cart = self::getContainer()->get(CartService::class);
    }

    private function produit(int $prix = 10000, int $stock = 5, bool $actif = true): Product
    {
        return ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => $prix,
            'stock' => $stock,
            'isActive' => $actif,
        ]);
    }

    public function testAjoutEtCumulDesQuantites(): void
    {
        $produit = $this->produit();

        $this->cart->add($produit, 2);
        $change = $this->cart->add($produit);

        self::assertSame(3, $change->quantity);
        self::assertFalse($change->capped);
        self::assertSame(3, $this->cart->count());
        self::assertCount(1, $this->cart->getItems());
    }

    public function testLaSessionNeContientQueUuidEtQuantite(): void
    {
        $produit = $this->produit();
        $this->cart->add($produit, 2);

        self::assertSame([$produit->getId()->toRfc4122() => 2], $this->session->get('cart'));
    }

    public function testQuantiteZeroOuNegativeSupprimeLaLigne(): void
    {
        $produit = $this->produit();
        $this->cart->add($produit, 2);

        self::assertSame(0, $this->cart->setQuantity($produit, 0)->quantity);
        self::assertSame([], $this->cart->getItems());

        $this->cart->add($produit);
        $this->cart->setQuantity($produit, -3);
        self::assertSame(0, $this->cart->count());
    }

    public function testLaQuantiteEstPlafonneeAuStock(): void
    {
        $produit = $this->produit(stock: 3);

        $change = $this->cart->add($produit, 8);

        self::assertSame(3, $change->quantity);
        self::assertTrue($change->capped);
        self::assertSame(3, $this->cart->count());
    }

    public function testLaQuantiteEstPlafonneeParLigne(): void
    {
        $produit = $this->produit(stock: 50);

        $change = $this->cart->setQuantity($produit, 25);

        self::assertSame(CartService::MAX_QUANTITY_PER_LINE, $change->quantity);
        self::assertTrue($change->capped);
    }

    public function testUnProduitEnRuptureNEstPasAjoutable(): void
    {
        $produit = $this->produit(stock: 0);

        try {
            $this->cart->add($produit);
            self::fail('Une CartException était attendue.');
        } catch (CartException $e) {
            self::assertStringContainsString('plus disponible', $e->getMessage());
        }

        self::assertSame(0, $this->cart->count());
    }

    public function testUnProduitInactifNEstPasAjoutable(): void
    {
        $produit = $this->produit(actif: false);

        $this->expectException(CartException::class);
        $this->cart->add($produit);
    }

    public function testUnProduitSupprimeEstPurgeDuPanier(): void
    {
        $garde = $this->produit();
        $supprime = $this->produit();
        $this->cart->add($garde);
        $this->cart->add($supprime, 2);

        $uuid = $supprime->getId()->toRfc4122();
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->remove($supprime);
        $em->flush();

        $lignes = $this->cart->getItems();

        self::assertCount(1, $lignes);
        self::assertSame($garde->getId()->toRfc4122(), $lignes[0]->product->getId()->toRfc4122());
        self::assertArrayNotHasKey($uuid, $this->session->get('cart'));
    }

    public function testLeStockQuiBaisseRameneLaQuantite(): void
    {
        $produit = $this->produit(stock: 5);
        $this->cart->add($produit, 5);

        $produit->setStock(2);
        self::getContainer()->get('doctrine')->getManager()->flush();

        self::assertSame(2, $this->cart->count());
    }

    public function testSousTotalEnCentimes(): void
    {
        $a = $this->produit(prix: 1999);
        $b = $this->produit(prix: 12050);

        $this->cart->add($a, 3);
        $this->cart->add($b);

        $lignes = $this->cart->getItems();
        self::assertSame(5997, $lignes[0]->totalInCents);
        self::assertSame(5997 + 12050, $this->cart->getSubtotalInCents());
    }

    public function testRetraitEtVidage(): void
    {
        $a = $this->produit();
        $b = $this->produit();
        $this->cart->add($a);
        $this->cart->add($b);

        $this->cart->remove($a);
        self::assertSame(1, $this->cart->count());

        $this->cart->clear();
        self::assertSame([], $this->cart->getItems());
        self::assertSame(0, $this->cart->getSubtotalInCents());
    }

    public function testUneSessionAltereeEstIgnoree(): void
    {
        $this->session->set('cart', ['pas-un-uuid' => 3, 'x' => 'y', 5 => 1]);

        self::assertSame([], $this->cart->getItems());
    }
}
