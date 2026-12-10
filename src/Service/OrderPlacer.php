<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\ShippingAddress;
use App\Entity\User;
use App\Exception\OrderPlacementException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transforme le panier de session en commande (ADR 0003, D2 et D3) : lignes figées (snapshot),
 * transition « submit » appliquée avant l'enregistrement, le tout dans une seule transaction.
 * Le stock n'est ni réservé ni décrémenté ici (décrément au paiement).
 */
final class OrderPlacer
{
    public function __construct(
        private readonly CartService $cart,
        private readonly EntityManagerInterface $entityManager,
        private readonly WorkflowInterface $orderProcessStateMachine,
        #[Autowire('%app.shipping_flat_fee_in_cents%')]
        private readonly int $shippingFlatFeeInCents,
        #[Autowire('%app.order_max_total_in_cents%')]
        private readonly int $maxTotalInCents,
    ) {
    }

    /**
     * @param string $cartFingerprint empreinte du panier affichée au client (CartService::fingerprint())
     *
     * @throws OrderPlacementException panier vide, total au-delà du plafond, panier modifié depuis le récapitulatif ou produit indisponible
     */
    public function place(User $customer, ShippingAddress $address, string $cartFingerprint): Order
    {
        $lines = $this->cart->getItems();
        if ([] === $lines) {
            throw new OrderPlacementException('Votre panier est vide.');
        }

        if (!hash_equals($this->cart->fingerprint(), $cartFingerprint)) {
            throw new OrderPlacementException('Votre panier a changé depuis l\'affichage du récapitulatif (prix, disponibilité ou quantités). Vérifiez-le avant de valider.');
        }

        $order = $this->entityManager->wrapInTransaction(function () use ($customer, $address, $lines): Order {
            $order = new Order($customer, $address, $this->shippingFlatFeeInCents);

            foreach ($lines as $line) {
                if (!$line->product->isPurchasable($line->quantity)) {
                    throw new OrderPlacementException(\sprintf('« %s » n\'est plus disponible en quantité suffisante.', $line->product->getName()));
                }
                $order->addItem(OrderItem::fromProduct($order, $line->product, $line->quantity));
            }

            if ($order->getTotalInCents() > $this->maxTotalInCents) {
                throw new OrderPlacementException(\sprintf('Le montant d\'une commande ne peut pas dépasser %s €. Réduisez les quantités ou passez plusieurs commandes.', number_format(intdiv($this->maxTotalInCents, 100), 0, ',', "\u{202F}")));
            }

            // Le statut ne change que par le workflow ; la garde exige au moins une ligne.
            $this->orderProcessStateMachine->apply($order, 'submit');
            $this->entityManager->persist($order);

            return $order;
        });

        // Après le commit seulement : en cas d'échec, le panier est conservé.
        $this->cart->clear();

        return $order;
    }
}
