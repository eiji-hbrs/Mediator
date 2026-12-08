<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Cohérence des montants (entiers en centimes) et du contenu de session du panier. */
final class CartTotalsTest extends KernelTestCase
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

    public function testLeSousTotalEstUnEntierEgalALaSommeDesLignes(): void
    {
        $a = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'priceInCents' => 1999, 'stock' => 5]);
        $b = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'priceInCents' => 33333, 'stock' => 5]);

        $this->cart->add($a);
        $this->cart->add($b, 3);

        $sousTotal = $this->cart->getSubtotalInCents();
        self::assertIsInt($sousTotal);
        self::assertSame(1999 + 3 * 33333, $sousTotal, 'Sous-total attendu : 101998 centimes.');

        $somme = 0;
        foreach ($this->cart->getItems() as $ligne) {
            self::assertIsInt($ligne->totalInCents);
            self::assertSame($ligne->quantity * $ligne->product->getPriceInCents(), $ligne->totalInCents);
            $somme += $ligne->totalInCents;
        }
        self::assertSame($somme, $sousTotal, 'Le sous-total doit égaler la somme des lignes.');
    }

    public function testUnPanierVideADesTotauxEntiersNuls(): void
    {
        self::assertSame(0, $this->cart->getSubtotalInCents());
        self::assertSame(0, $this->cart->count());
    }

    public function testLaSessionNeContientJamaisDObjetProduit(): void
    {
        $a = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5]);
        $b = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5]);

        $this->cart->add($a, 2);
        $this->cart->add($b);
        $this->cart->setQuantity($a, 4);
        $this->cart->getItems();

        $contenu = $this->session->get('cart');
        self::assertIsArray($contenu);
        self::assertCount(2, $contenu);
        foreach ($contenu as $id => $quantite) {
            self::assertIsString($id);
            self::assertTrue(\Symfony\Component\Uid\Uuid::isValid($id), 'Clé de session : UUID attendu.');
            self::assertIsInt($quantite);
        }
        self::assertStringNotContainsString('App\\Entity', serialize($this->session->all()));
    }
}
