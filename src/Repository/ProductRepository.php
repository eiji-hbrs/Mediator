<?php

declare(strict_types=1);

namespace App\Repository;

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

    /** Garde-fou du catalogue sur une seule page (/instruments, /maisons) : au-delà, un avertissement est journalisé. */
    public const CATALOG_MAX_RESULTS = 500;

    /**
     * Produits actifs du catalogue, par type puis nouveautés d'abord (garde-fou : CATALOG_MAX_RESULTS au plus).
     *
     * @return list<Product>
     */
    public function findActiveForCatalog(): array
    {
        /** @var list<Product> $produits */
        $produits = $this->createActiveQueryBuilder(null)
            ->orderBy('p.instrumentType', 'ASC')
            ->addOrderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults(self::CATALOG_MAX_RESULTS)
            ->getQuery()
            ->getResult();

        return $produits;
    }

    /**
     * Produits actifs voisins : même famille d'abord, puis même groupe d'affichage (le produit lui-même exclu).
     *
     * @return list<Product>
     */
    public function findRelatedActive(Product $product, int $limit = 4): array
    {
        $famille = $product->getInstrumentFamily();
        if (null === $famille) {
            return [];
        }

        /** @var list<Product> $produits */
        $produits = $this->createActiveQueryBuilder(null)
            ->addSelect('CASE WHEN p.instrumentFamily = :famille THEN 0 ELSE 1 END AS HIDDEN sameFamily')
            ->andWhere('p.instrumentFamily IN (:familles)')
            ->andWhere('p.id != :id')
            ->setParameter('famille', $famille)
            ->setParameter('familles', $famille->group()->families())
            ->setParameter('id', $product->getId(), UuidType::NAME)
            ->orderBy('sameFamily', 'ASC')
            ->addOrderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getResult();

        return $produits;
    }

    /**
     * Couples (marque, famille) distincts des produits actifs, en une seule requête.
     *
     * @return list<array{brand: string, family: InstrumentFamily}>
     */
    public function findActiveBrandsByFamily(): array
    {
        /** @var list<array{brand: string, instrumentFamily: InstrumentFamily|string}> $lignes */
        $lignes = $this->createQueryBuilder('p')
            ->select('DISTINCT p.brand AS brand', 'p.instrumentFamily AS instrumentFamily')
            ->where('p.isActive = true')
            ->orderBy('p.brand', 'ASC')
            ->addOrderBy('p.instrumentFamily', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (array $ligne): array => [
                'brand' => $ligne['brand'],
                'family' => $ligne['instrumentFamily'] instanceof InstrumentFamily
                    ? $ligne['instrumentFamily']
                    : InstrumentFamily::from($ligne['instrumentFamily']),
            ],
            $lignes,
        );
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
