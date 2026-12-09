<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\ShippingAddress;
use App\Enum\InstrumentType;
use App\Exception\InsufficientStockException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\StockManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Décrément de stock à l'échelle d'une commande (intégration, base de test). */
final class StockManagerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function produit(int $stock): Product
    {
        return ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => $stock]);
    }

    /** @param list<array{0: Product, 1: int}> $lignes */
    private function commande(array $lignes): Order
    {
        $order = new Order(UserFactory::createOne(), new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        foreach ($lignes as [$produit, $quantite]) {
            $order->addItem(OrderItem::fromProduct($order, $produit, $quantite));
        }
        $this->em()->persist($order);
        $this->em()->flush();

        return $order;
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne(
            'SELECT stock FROM product WHERE id = ?',
            [$produit->getId()->toBinary()],
        );
    }

    private function gestionnaire(): StockManager
    {
        return self::getContainer()->get(StockManager::class);
    }

    public function testDecrementNominal(): void
    {
        self::bootKernel();
        $produit = $this->produit(10);
        $order = $this->commande([[$produit, 3]]);

        $this->gestionnaire()->decrementFor($order);

        self::assertSame(7, $this->stock($produit));
    }

    public function testQuantiteEgaleAuStockMetLeStockAZero(): void
    {
        self::bootKernel();
        $produit = $this->produit(4);
        $order = $this->commande([[$produit, 4]]);

        $this->gestionnaire()->decrementFor($order);

        self::assertSame(0, $this->stock($produit));
    }

    public function testStockInsuffisantLeveUneExceptionSansRendreLeStockNegatif(): void
    {
        self::bootKernel();
        $produit = $this->produit(2);
        $order = $this->commande([[$produit, 3]]);

        try {
            $this->gestionnaire()->decrementFor($order);
            self::fail('Une InsufficientStockException était attendue.');
        } catch (InsufficientStockException $e) {
            self::assertStringContainsString($produit->getName(), $e->getMessage());
        }

        self::assertSame(2, $this->stock($produit), 'Le stock ne doit être ni modifié ni négatif.');
    }

    public function testCommandeMultiLignesAnnuleeEnTransactionNeLaisseAucunDecrementPartiel(): void
    {
        self::bootKernel();
        $suffisant = $this->produit(10);
        $insuffisant = $this->produit(1); // créé après : UUID supérieur, traité en second
        $order = $this->commande([[$suffisant, 4], [$insuffisant, 2]]);

        $connexion = $this->em()->getConnection();
        $connexion->beginTransaction();
        try {
            $this->gestionnaire()->decrementFor($order);
            self::fail('Une InsufficientStockException était attendue.');
        } catch (InsufficientStockException) {
            self::assertSame(6, $this->stock($suffisant), 'Dans la transaction, la 1re ligne est déjà décrémentée.');
            $connexion->rollBack(); // comme le fait le middleware doctrine_transaction
        }

        self::assertSame(10, $this->stock($suffisant), 'Aucun décrément partiel après annulation.');
        self::assertSame(1, $this->stock($insuffisant));
    }

    public function testProduitSupprimeLeveUneException(): void
    {
        self::bootKernel();
        $produit = $this->produit(5);
        $order = $this->commande([[$produit, 1]]);
        $this->em()->getConnection()->executeStatement('DELETE FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
        $this->em()->clear();
        $order = $this->em()->find(Order::class, $order->getId());
        self::assertNull($order->getItems()->first()->getProduct(), 'Précondition : onDelete SET NULL.');

        $this->expectException(InsufficientStockException::class);
        $this->expectExceptionMessage('n\'est plus au catalogue');

        $this->gestionnaire()->decrementFor($order);
    }

    public function testMemeProduitSurDeuxLignesEstDecrementeDeLaSommeDesQuantites(): void
    {
        self::bootKernel();
        $produit = $this->produit(10);
        $order = $this->commande([[$produit, 3], [$produit, 4]]);
        self::assertCount(2, $order->getItems(), 'Précondition : le modèle accepte deux lignes pour un même produit.');

        $this->gestionnaire()->decrementFor($order);

        self::assertSame(3, $this->stock($produit));
    }

    public function testMemeProduitSurDeuxLignesDepassantLeStockEstRefuse(): void
    {
        self::bootKernel();
        $produit = $this->produit(6);
        $order = $this->commande([[$produit, 3], [$produit, 4]]);

        try {
            $this->gestionnaire()->decrementFor($order);
            self::fail('Une InsufficientStockException était attendue (3 + 4 > 6).');
        } catch (InsufficientStockException) {
            self::assertSame(6, $this->stock($produit), 'La somme des lignes dépasse le stock : aucun décrément.');
        }
    }
}
