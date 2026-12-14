<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Entity\Product;
use App\Exception\InsufficientStockException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;

/**
 * Décrémente le stock d'une commande payée (ADR 0001 D5, ADR 0003 D7).
 *
 * Chaque produit est mis à jour par un UPDATE atomique conditionnel (« stock >= quantité »),
 * sans lecture préalable : deux paiements concurrents ne peuvent pas rendre le stock négatif.
 * Seul un produit actif est vendu : un produit désactivé entre la commande et le paiement refuse le décrément.
 * Les produits sont traités dans l'ordre de leur UUID pour éviter les interblocages.
 * À appeler dans la transaction du paiement : une exception annule tous les décréments déjà faits.
 */
final class StockManager
{
    /** Plafond du stock d'un produit : source unique sur l'entité Product (contrainte de validation). */
    public const MAX_STOCK = Product::MAX_STOCK;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Ajuste le stock d'un produit de +/- $delta par un UPDATE atomique conditionnel (jamais de lecture-puis-écriture :
     * une vente concurrente n'est pas écrasée). Le résultat reste dans [0, MAX_STOCK].
     * Les bornes sont écrites sans soustraction sur la colonne UNSIGNED pour éviter tout dépassement côté SQL.
     *
     * @return bool false si l'ajustement est refusé (stock négatif ou plafond dépassé, produit inconnu) : rien n'est modifié
     */
    public function adjust(Uuid $id, int $delta): bool
    {
        if (0 === $delta) {
            return true;
        }

        $amount = abs($delta);
        if ($delta < 0) {
            $dql = 'UPDATE App\Entity\Product p SET p.stock = p.stock - :amount WHERE p.id = :id AND p.stock >= :amount';
            $parameters = ['amount' => $amount];
        } else {
            $dql = 'UPDATE App\Entity\Product p SET p.stock = p.stock + :amount WHERE p.id = :id AND p.stock <= :room';
            $parameters = ['amount' => $amount, 'room' => self::MAX_STOCK - $amount];
        }

        $query = $this->entityManager->createQuery($dql)->setParameter('id', $id, UuidType::NAME);
        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value);
        }

        return 1 === $query->execute();
    }

    /** @throws InsufficientStockException si un article n'est plus disponible en quantité suffisante */
    public function decrementFor(Order $order): void
    {
        $lines = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                throw new InsufficientStockException(
                    \sprintf('« %s » n\'est plus au catalogue.', $item->getProductName()),
                    new TranslatableMessage('error.stock.not_in_catalog', ['product' => $item->getProductName()]),
                );
            }

            $key = $product->getId()->toRfc4122();
            $lines[$key] ??= ['id' => $product->getId(), 'name' => $item->getProductName(), 'quantity' => 0];
            $lines[$key]['quantity'] += $item->getQuantity();
        }
        ksort($lines);

        $query = $this->entityManager->createQuery(
            'UPDATE App\Entity\Product p SET p.stock = p.stock - :quantity WHERE p.id = :id AND p.stock >= :quantity AND p.isActive = true'
        );

        foreach ($lines as $line) {
            $affected = $query
                ->setParameter('quantity', $line['quantity'])
                ->setParameter('id', $line['id'], UuidType::NAME)
                ->execute();

            if (0 === $affected) {
                throw new InsufficientStockException(
                    \sprintf('« %s » n\'est plus disponible (stock insuffisant ou produit retiré de la vente).', $line['name']),
                    new TranslatableMessage('error.stock.insufficient', ['product' => $line['name']]),
                );
            }
        }
    }
}
