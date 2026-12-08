<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\ShippingAddress;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderItemTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function produit(): Product
    {
        return ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'name' => 'Ukulélé d\'origine',
            'brand' => 'Kala',
            'priceInCents' => 12050,
            'imageFilename' => 'origine.jpg',
            'stock' => 5,
        ]);
    }

    private function commande(): Order
    {
        return new Order(
            UserFactory::createOne(),
            new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'),
            990,
        );
    }

    public function testLeSnapshotCopieNomMarqueImageEtPrix(): void
    {
        self::bootKernel();
        $order = $this->commande();
        $ligne = OrderItem::fromProduct($order, $this->produit(), 2);

        self::assertSame('Ukulélé d\'origine', $ligne->getProductName());
        self::assertSame('Kala', $ligne->getProductBrand());
        self::assertSame('origine.jpg', $ligne->getProductImage());
        self::assertSame(12050, $ligne->getUnitPriceInCents());
        self::assertSame(2, $ligne->getQuantity());
        self::assertSame(24100, $ligne->getLineTotalInCents());
    }

    public function testLeSnapshotResteFigeApresModificationDuProduitEtRechargement(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine')->getManager();

        $produit = $this->produit();
        $order = $this->commande();
        $order->addItem(OrderItem::fromProduct($order, $produit, 1));
        $em->persist($order);
        $em->flush();
        $orderId = $order->getId();
        $produitId = $produit->getId();

        $produit->setName('Renommé')->setBrand('Autre')->setPriceInCents(99999)->setImageFilename('nouvelle.jpg');
        $em->flush();
        $em->clear();

        $rechargee = $em->find(Order::class, $orderId);
        $ligne = $rechargee->getItems()->first();

        self::assertSame('Ukulélé d\'origine', $ligne->getProductName(), 'Le nom doit rester celui de l\'achat.');
        self::assertSame('Kala', $ligne->getProductBrand());
        self::assertSame('origine.jpg', $ligne->getProductImage());
        self::assertSame(12050, $ligne->getUnitPriceInCents());
        self::assertSame(12050 + 990, $rechargee->getTotalInCents());
        // Le produit, lui, a bien changé.
        self::assertSame(99999, $em->find(Product::class, $produitId)->getPriceInCents());
    }

    public function testQuantiteInferieureAUnRefusee(): void
    {
        self::bootKernel();
        $order = $this->commande();
        $produit = $this->produit();

        $this->expectException(\InvalidArgumentException::class);
        OrderItem::fromProduct($order, $produit, 0);
    }
}
