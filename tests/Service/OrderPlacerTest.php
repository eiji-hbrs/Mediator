<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\ShippingAddress;
use App\Entity\User;
use App\Enum\InstrumentType;
use App\Enum\OrderStatus;
use App\Exception\OrderPlacementException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use App\Service\CartService;
use App\Service\OrderPlacer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderPlacerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private CartService $cart;
    private OrderPlacer $placer;

    protected function setUp(): void
    {
        self::bootKernel();

        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get(RequestStack::class)->push($request);

        $this->cart = self::getContainer()->get(CartService::class);
        $this->placer = self::getContainer()->get(OrderPlacer::class);
    }

    private function adresse(): ShippingAddress
    {
        return new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR');
    }

    private function client(): User
    {
        return UserFactory::createOne();
    }

    public function testCommandeNominale(): void
    {
        $client = $this->client();
        $ukulele = ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'name' => 'Ukulélé test',
            'brand' => 'Kala',
            'priceInCents' => 12050,
            'stock' => 5,
        ]);
        $this->cart->add($ukulele, 2);

        $order = $this->placer->place($client, $this->adresse(), $this->cart->fingerprint());

        self::assertSame(OrderStatus::PendingPayment, $order->getStatus());
        self::assertSame(990, $order->getShippingInCents());
        self::assertSame(2 * 12050, $order->getSubtotalInCents());
        self::assertSame(2 * 12050 + 990, $order->getTotalInCents());

        $ligne = $order->getItems()->first();
        self::assertSame('Ukulélé test', $ligne->getProductName());
        self::assertSame('Kala', $ligne->getProductBrand());
        self::assertSame(12050, $ligne->getUnitPriceInCents());
        self::assertSame(2, $ligne->getQuantity());

        // Enregistrée, panier vidé, stock intact (décrément au paiement).
        self::assertCount(1, self::getContainer()->get(OrderRepository::class)->findForCustomer($client));
        self::assertSame(0, $this->cart->count());
        self::assertSame(5, $ukulele->getStock());
    }

    public function testLeSnapshotResteFigeQuandLeProduitChange(): void
    {
        $produit = ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => 10000,
            'stock' => 5,
        ]);
        $this->cart->add($produit);
        $order = $this->placer->place($this->client(), $this->adresse(), $this->cart->fingerprint());

        $produit->setPriceInCents(99999)->setName('Renommé');
        self::getContainer()->get('doctrine')->getManager()->flush();

        self::assertSame(10000, $order->getItems()->first()->getUnitPriceInCents());
        self::assertNotSame('Renommé', $order->getItems()->first()->getProductName());
    }

    public function testLaCommandeEstEnregistreeEnPendingPaymentEtLeStockNEstPasModifie(): void
    {
        $a = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5]);
        $b = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 2]);
        $this->cart->add($a, 3);
        $this->cart->add($b, 2);

        $this->placer->place($this->client(), $this->adresse(), $this->cart->fingerprint());

        $connexion = self::getContainer()->get('doctrine')->getConnection();
        self::assertSame(['pending_payment'], $connexion->fetchFirstColumn('SELECT DISTINCT status FROM customer_order'), 'Jamais de commande persistée à l\'état « cart ».');
        self::assertSame(5, (int) $connexion->fetchOne('SELECT stock FROM product WHERE id = ?', [$a->getId()->toBinary()]), 'submit ne doit pas décrémenter le stock.');
        self::assertSame(2, (int) $connexion->fetchOne('SELECT stock FROM product WHERE id = ?', [$b->getId()->toBinary()]));
    }

    public function testPanierVideRefuse(): void
    {
        $this->expectException(OrderPlacementException::class);

        $this->placer->place($this->client(), $this->adresse(), $this->cart->fingerprint());
    }

    public function testEmpreinteModifieeRefuseEtRienNEstEcrit(): void
    {
        $client = $this->client();
        $produit = ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => 10000,
            'stock' => 5,
        ]);
        $this->cart->add($produit);
        $empreinte = $this->cart->fingerprint();

        // Le prix change après l'affichage du récapitulatif.
        $produit->setPriceInCents(12000);
        self::getContainer()->get('doctrine')->getManager()->flush();

        try {
            $this->placer->place($client, $this->adresse(), $empreinte);
            self::fail('Une OrderPlacementException était attendue.');
        } catch (OrderPlacementException) {
            self::assertSame([], self::getContainer()->get(OrderRepository::class)->findForCustomer($client));
            self::assertSame(1, $this->cart->count(), 'Le panier est conservé.');
        }
    }

    public function testEmpreinteInvalideRefusee(): void
    {
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5]);
        $this->cart->add($produit);

        $this->expectException(OrderPlacementException::class);
        $this->placer->place($this->client(), $this->adresse(), 'empreinte-forgee');
    }

    public function testLeStatutNePasseQueParLeWorkflow(): void
    {
        $order = new Order($this->client(), $this->adresse(), 990);
        $workflow = self::getContainer()->get('state_machine.order_process');

        // Sans ligne, la garde de « submit » bloque la transition.
        self::assertFalse($workflow->can($order, 'submit'));
        self::assertSame(OrderStatus::Cart, $order->getStatus());
    }
}
