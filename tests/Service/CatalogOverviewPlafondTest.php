<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CatalogOverview;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** Non-régression (code-review) : un catalogue tronqué au plafond doit être signalé dans les journaux. */
final class CatalogOverviewPlafondTest extends TestCase
{
    public function testUnAvertissementEstJournaliseQuandLePlafondEstAtteint(): void
    {
        $depot = $this->createStub(ProductRepository::class);
        $depot->method('findActiveForCatalog')->willReturn(array_fill(0, ProductRepository::CATALOG_MAX_RESULTS, $this->createStub(Product::class)));

        $journal = $this->createMock(LoggerInterface::class);
        $journal->expects(self::once())->method('warning');

        (new CatalogOverview($depot, $journal))->productsByGroup();
    }

    public function testAucunAvertissementSousLePlafond(): void
    {
        $depot = $this->createStub(ProductRepository::class);
        $depot->method('findActiveForCatalog')->willReturn([]);

        $journal = $this->createMock(LoggerInterface::class);
        $journal->expects(self::never())->method('warning');

        (new CatalogOverview($depot, $journal))->productsByGroup();
    }
}
