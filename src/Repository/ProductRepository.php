<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\ProductPage;
use App\Entity\Product;
use App\Enum\InstrumentFamily;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /** Produits actifs, nouveautés d'abord (l'UUIDv7 départage les égalités de date). */
    public function findActivePage(?InstrumentFamily $famille, int $page, int $perPage): ProductPage
    {
        $total = (int) $this->createActiveQueryBuilder($famille)
            ->select('COUNT(p.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        /** @var list<Product> $items */
        $items = $this->createActiveQueryBuilder($famille)
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery()
            ->getResult();

        return new ProductPage($items, $page, $pages, $total);
    }

    /** Produit actif par UUID (chaîne), ou null s'il est inconnu, invalide ou inactif. */
    public function findActiveById(string $id): ?Product
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->createActiveQueryBuilder(null)
            ->andWhere('p.id = :id')
            ->setParameter('id', Uuid::fromString($id), UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Produits actifs parmi une liste d'UUID, en une seule requête.
     *
     * @param list<Uuid> $ids
     *
     * @return list<Product>
     */
    public function findActiveByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        return $this->findBy(['id' => $ids, 'isActive' => true]);
    }

    private function createActiveQueryBuilder(?InstrumentFamily $famille): QueryBuilder
    {
        $qb = $this->createQueryBuilder('p')->where('p.isActive = true');

        if (null !== $famille) {
            $qb->andWhere('p.instrumentFamily = :famille')->setParameter('famille', $famille);
        }

        return $qb;
    }
}
