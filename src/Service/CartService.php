<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\CartChange;
use App\Dto\CartLine;
use App\Entity\Product;
use App\Exception\CartException;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;

/**
 * Panier de session. Seules les paires [UUID du produit (RFC 4122) => quantité (int)] sont stockées ;
 * noms, prix et stocks sont relus en base à chaque lecture (le panier n'est jamais un snapshot).
 */
final class CartService
{
    private const SESSION_KEY = 'cart';

    /**
     * Plafond par ligne : limite les achats aberrants ou abusifs d'un même instrument
     * (boutique de passionnés, pas de vente en gros) ; le stock réel reste la borne principale.
     */
    public const MAX_QUANTITY_PER_LINE = 10;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $products,
    ) {
    }

    /**
     * Ajoute des exemplaires à la ligne existante (cumul), dans la limite du stock et du plafond.
     *
     * @throws CartException produit indisponible ou en rupture
     */
    public function add(Product|Uuid $product, int $quantity = 1): CartChange
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à ajouter doit être supérieure ou égale à 1.');
        }

        $product = $this->resolve($product);
        $current = $this->read()[$product->getId()->toRfc4122()] ?? 0;

        return $this->apply($product, $current + $quantity);
    }

    /**
     * Fixe la quantité d'une ligne ; 0 ou moins la supprime.
     *
     * @throws CartException produit indisponible ou en rupture
     */
    public function setQuantity(Product|Uuid $product, int $quantity): CartChange
    {
        return $this->apply($this->resolve($product), $quantity);
    }

    public function remove(Product|Uuid $product): void
    {
        $id = ($product instanceof Product ? $product->getId() : $product)->toRfc4122();
        $cart = $this->read();
        unset($cart[$id]);
        $this->write($cart);
    }

    public function clear(): void
    {
        $this->write([]);
    }

    /**
     * Lignes du panier, produits chargés en une requête. Les produits supprimés ou désactivés
     * sont purgés de la session ; les quantités sont ramenées au stock courant (rupture : ligne retirée).
     *
     * @return list<CartLine>
     */
    public function getItems(): array
    {
        $cart = $this->read();
        if ([] === $cart) {
            return [];
        }

        $byId = [];
        foreach ($this->products->findActiveByIds(array_map(Uuid::fromString(...), array_keys($cart))) as $product) {
            $byId[$product->getId()->toRfc4122()] = $product;
        }

        $lines = [];
        $clean = [];
        foreach ($cart as $id => $quantity) {
            $product = $byId[$id] ?? null;
            if (null === $product) {
                continue;
            }

            $max = self::maxQuantityFor($product);
            $quantity = min($quantity, $max);
            if ($quantity < 1) {
                continue;
            }

            $clean[$id] = $quantity;
            $lines[] = new CartLine($product, $quantity, $max);
        }

        if ($clean !== $cart) {
            $this->write($clean);
        }

        return $lines;
    }

    /** Nombre d'articles (somme des quantités). */
    public function count(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->quantity, $this->getItems()));
    }

    public function getSubtotalInCents(): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->totalInCents, $this->getItems()));
    }

    /**
     * Empreinte SHA-256 du contenu du panier (liste triée « uuid:quantité:prix unitaire en centimes »).
     * Sert à vérifier que le client valide bien ce qu'il a vu au récapitulatif (ADR 0003, D3).
     */
    public function fingerprint(): string
    {
        $parts = array_map(
            static fn (CartLine $line): string => \sprintf('%s:%d:%d', $line->product->getId()->toRfc4122(), $line->quantity, $line->product->getPriceInCents()),
            $this->getItems(),
        );
        sort($parts);

        return hash('sha256', implode('|', $parts));
    }

    public static function maxQuantityFor(Product $product): int
    {
        return $product->isActive() ? min(self::MAX_QUANTITY_PER_LINE, $product->getStock()) : 0;
    }

    private function apply(Product $product, int $wanted): CartChange
    {
        $id = $product->getId()->toRfc4122();
        $cart = $this->read();

        if ($wanted < 1) {
            unset($cart[$id]);
            $this->write($cart);

            return new CartChange(0, false);
        }

        $max = self::maxQuantityFor($product);
        if ($max < 1) {
            unset($cart[$id]);
            $this->write($cart);

            throw new CartException(
                sprintf('« %s » n\'est plus disponible.', $product->getName()),
                new TranslatableMessage('error.cart.product_unavailable_named', ['product' => $product->getName()]),
            );
        }

        $quantity = min($wanted, $max);
        $cart[$id] = $quantity;
        $this->write($cart);

        return new CartChange($quantity, $quantity < $wanted);
    }

    private function resolve(Product|Uuid $product): Product
    {
        if ($product instanceof Product) {
            return $product;
        }

        return $this->products->findActiveById($product->toRfc4122())
            ?? throw new CartException('Ce produit n\'est plus disponible.', new TranslatableMessage('error.cart.product_unavailable'));
    }

    /**
     * Lecture défensive de la session (données altérées ou héritées ignorées).
     *
     * @return array<string, int>
     */
    private function read(): array
    {
        $raw = $this->requestStack->getSession()->get(self::SESSION_KEY, []);
        if (!\is_array($raw)) {
            return [];
        }

        $cart = [];
        foreach ($raw as $id => $quantity) {
            if (\is_string($id) && Uuid::isValid($id) && \is_int($quantity) && $quantity > 0) {
                $cart[$id] = $quantity;
            }
        }

        return $cart;
    }

    /** @param array<string, int> $cart */
    private function write(array $cart): void
    {
        $session = $this->requestStack->getSession();
        if ([] === $cart) {
            $session->remove(self::SESSION_KEY);

            return;
        }

        $session->set(self::SESSION_KEY, $cart);
    }
}
