<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Exception\InsufficientStockException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;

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
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @throws InsufficientStockException si un article n'est plus disponible en quantité suffisante */
    public function decrementFor(Order $order): void
    {
        $lines = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                throw new InsufficientStockException(\sprintf('« %s » n\'est plus au catalogue.', $item->getProductName()));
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
                throw new InsufficientStockException(\sprintf('« %s » n\'est plus disponible (stock insuffisant ou produit retiré de la vente).', $line['name']));
            }
        }
    }
}
