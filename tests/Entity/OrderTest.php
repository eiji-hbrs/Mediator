<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\ShippingAddress;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function commande(int $livraison = 990): Order
    {
        return new Order(
            UserFactory::createOne(),
            new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'),
            $livraison,
        );
    }

    private function produit(int $prix): \App\Entity\Product
    {
        return ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => $prix,
            'stock' => 10,
        ]);
    }

    public function testLeTotalEstLaSommeDesLignesPlusLaLivraison(): void
    {
        self::bootKernel();
        $order = $this->commande(990);
        $order->addItem(OrderItem::fromProduct($order, $this->produit(12050), 2));
        $order->addItem(OrderItem::fromProduct($order, $this->produit(1999), 3));

        self::assertSame(2 * 12050 + 3 * 1999, $order->getSubtotalInCents());
        self::assertSame(2 * 12050 + 3 * 1999 + 990, $order->getTotalInCents());
        self::assertIsInt($order->getTotalInCents());
    }

    public function testCommandeSansLigneAUnTotalEgalALaLivraison(): void
    {
        self::bootKernel();
        $order = $this->commande(990);

        self::assertSame(990, $order->getTotalInCents());
        self::assertSame(0, $order->getSubtotalInCents());
    }

    public function testLesFraisDeLivraisonNegatifsSontRefuses(): void
    {
        self::bootKernel();

        $this->expectException(\InvalidArgumentException::class);
        $this->commande(-1);
    }

    public function testAddItemRefuseApresSubmit(): void
    {
        self::bootKernel();
        $order = $this->commande();
        $order->addItem(OrderItem::fromProduct($order, $this->produit(10000), 1));
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');

        $this->expectException(\LogicException::class);
        $order->addItem(OrderItem::fromProduct($order, $this->produit(5000), 1));
    }

    public function testAddItemRefuseUneLigneDUneAutreCommande(): void
    {
        self::bootKernel();
        $a = $this->commande();
        $b = $this->commande();

        $this->expectException(\LogicException::class);
        $a->addItem(OrderItem::fromProduct($b, $this->produit(10000), 1));
    }

    public function testFormatDeLaReference(): void
    {
        self::bootKernel();
        $order = $this->commande();

        self::assertMatchesRegularExpression('/^CMD-\d{8}-[0-9A-HJKMNP-TV-Z]{6}$/', $order->getReference());
        self::assertStringContainsString(date('Ymd'), $order->getReference());
    }
}
