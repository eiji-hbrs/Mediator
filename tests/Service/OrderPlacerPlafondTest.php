<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Product;
use App\Entity\ShippingAddress;
use App\Enum\InstrumentType;
use App\Enum\OrderStatus;
use App\Exception\OrderPlacementException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\CartService;
use App\Service\OrderPlacer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit B2 : plafond du total d'une commande (colonne INT UNSIGNED), en centimes exacts. */
final class OrderPlacerPlafondTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private const FRAIS = 990;

    private CartService $panier;
    private OrderPlacer $placeur;

    protected function setUp(): void
    {
        self::bootKernel();
        $requete = new Request();
        $requete->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get(RequestStack::class)->push($requete);

        $this->panier = self::getContainer()->get(CartService::class);
        $this->placeur = self::getContainer()->get(OrderPlacer::class);
    }

    private function adresse(): ShippingAddress
    {
        return new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR');
    }

    private function nombreDeCommandes(): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM customer_order');
    }

    public function testLeParametreDePlafondVaut10000000Centimes(): void
    {
        self::assertSame(10_000_000, self::getContainer()->getParameter('app.order_max_total_in_cents'));
    }

    public function testLePrixMaximalPlusLesFraisDePortTientSousLePlafondDeCommande(): void
    {
        $frais = self::getContainer()->getParameter('app.shipping_flat_fee_in_cents');
        $plafond = self::getContainer()->getParameter('app.order_max_total_in_cents');

        self::assertLessThanOrEqual($plafond, Product::MAX_PRICE_IN_CENTS + $frais, 'Le produit le plus cher doit rester commandable (1 exemplaire + port).');
    }

    public function testUnProduitAuPrixMaximalSeCommandeAvecLePort(): void
    {
        $frais = self::getContainer()->getParameter('app.shipping_flat_fee_in_cents');
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'priceInCents' => Product::MAX_PRICE_IN_CENTS, 'stock' => 1]);
        $this->panier->add($produit);

        $commande = $this->placeur->place(UserFactory::createOne(), $this->adresse(), $this->panier->fingerprint());

        self::assertSame(Product::MAX_PRICE_IN_CENTS + $frais, $commande->getTotalInCents());
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame(1, $this->nombreDeCommandes());
    }

    public function testUnTotalExactementAuPlafondEstAccepte(): void
    {
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'priceInCents' => 10_000_000 - self::FRAIS, 'stock' => 5]);
        $this->panier->add($produit);

        $commande = $this->placeur->place(UserFactory::createOne(), $this->adresse(), $this->panier->fingerprint());

        self::assertSame(10_000_000, $commande->getTotalInCents(), 'Le total doit valoir exactement le plafond.');
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame(1, $this->nombreDeCommandes());
        self::assertSame(0, $this->panier->count(), 'Le panier est vidé après une commande acceptée.');
    }

    public function testUnTotalDUnCentAuDessusDuPlafondEstRefuseSansRienEcrire(): void
    {
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'priceInCents' => 10_000_000 - self::FRAIS + 1, 'stock' => 5]);
        $this->panier->add($produit);

        try {
            $this->placeur->place(UserFactory::createOne(), $this->adresse(), $this->panier->fingerprint());
            self::fail('Une OrderPlacementException était attendue (plafond + 1 centime).');
        } catch (OrderPlacementException $e) {
            self::assertStringContainsString('ne peut pas dépasser', $e->getMessage());
            self::assertStringContainsString('100', $e->getMessage());
        }

        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune ligne customer_order ne doit être créée.');
        self::assertSame(1, $this->panier->count(), 'Le panier doit être conservé.');
    }

    public function testPlusieursLignesDepassantLePlafondSontRefusees(): void
    {
        $a = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'priceInCents' => 6_000_000, 'stock' => 5]);
        $b = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'priceInCents' => 4_000_000, 'stock' => 5]);
        $this->panier->add($a);
        $this->panier->add($b);

        $this->expectException(OrderPlacementException::class);
        try {
            $this->placeur->place(UserFactory::createOne(), $this->adresse(), $this->panier->fingerprint());
        } finally {
            self::assertSame(0, $this->nombreDeCommandes());
            self::assertSame(2, $this->panier->count());
        }
    }
}
