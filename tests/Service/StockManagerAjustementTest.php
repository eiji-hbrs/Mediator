<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Product;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Service\StockManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Ajustement relatif du stock par le back-office (UPDATE atomique conditionnel, bornes 0 et 100 000). */
final class StockManagerAjustementTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function produit(int $stock): Product
    {
        return ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => $stock]);
    }

    private function stock(Product $produit): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne(
            'SELECT stock FROM product WHERE id = ?',
            [$produit->getId()->toBinary()],
        );
    }

    private function gestionnaire(): StockManager
    {
        return self::getContainer()->get(StockManager::class);
    }

    /** @return iterable<string, array{0: int, 1: int, 2: bool, 3: int}> stock initial, delta, accepté, stock final */
    public static function ajustements(): iterable
    {
        yield 'delta positif' => [3, 5, true, 8];
        yield 'delta négatif' => [10, -4, true, 6];
        yield 'delta nul' => [3, 0, true, 3];
        yield 'retrait exact du stock (jusqu\'à 0)' => [3, -3, true, 0];
        yield 'refus sous zéro' => [3, -4, false, 3];
        yield 'refus d\'un retrait sur stock nul' => [0, -1, false, 0];
        yield 'plafond atteint exactement' => [99_990, 10, true, 100_000];
        yield 'refus au-dessus du plafond (+1)' => [100_000, 1, false, 100_000];
        yield 'refus d\'un gros ajout' => [3, 100_000, false, 3];
        yield 'refus d\'un delta colossal' => [3, \PHP_INT_MAX, false, 3];
        yield 'refus d\'un retrait colossal' => [3, -\PHP_INT_MAX, false, 3];
    }

    #[DataProvider('ajustements')]
    public function testAjustementRespecteLesBornes(int $initial, int $delta, bool $accepte, int $final): void
    {
        self::bootKernel();
        $produit = $this->produit($initial);

        $resultat = $this->gestionnaire()->adjust($produit->getId(), $delta);

        self::assertSame($accepte, $resultat, 'Le verdict de adjust() est inattendu.');
        self::assertSame($final, $this->stock($produit), 'Stock final inattendu (inchangé si l\'ajustement est refusé).');
    }

    public function testProduitInconnuRenvoieFalse(): void
    {
        self::bootKernel();

        self::assertFalse($this->gestionnaire()->adjust(Uuid::v7(), 5));
        self::assertFalse($this->gestionnaire()->adjust(Uuid::v7(), -5));
    }

    public function testLaConstanteDePlafondVaut100000(): void
    {
        self::assertSame(100_000, StockManager::MAX_STOCK);
    }
}
