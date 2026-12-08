<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OrderItemRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Ligne de commande : archive immuable (snapshot) du produit au moment de l'achat.
 * L'affichage d'une commande lit toujours ce snapshot, jamais le produit.
 */
#[ORM\Entity(repositoryClass: OrderItemRepository::class, readOnly: true)]
#[ORM\Table(name: 'order_item')]
final class OrderItem
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    /** Lien de traçabilité (décrément de stock) ; nul si le produit a été supprimé. */
    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', nullable: true, onDelete: 'SET NULL')]
    private ?Product $product;

    #[ORM\Column(length: 150)]
    private string $productName;

    /** Marque copiée au moment de l'achat (ADR 0003, D4). */
    #[ORM\Column(length: 80)]
    private string $productBrand;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $productImage;

    #[ORM\Column(options: ['unsigned' => true])]
    private int $unitPriceInCents;

    #[ORM\Column(options: ['unsigned' => true])]
    private int $quantity;

    private function __construct(Order $order, Product $product, int $quantity)
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité doit être supérieure ou égale à 1.');
        }

        $this->id = Uuid::v7();
        $this->order = $order;
        $this->product = $product;
        $this->productName = $product->getName();
        $this->productBrand = $product->getBrand();
        $this->productImage = $product->getImageFilename();
        $this->unitPriceInCents = $product->getPriceInCents();
        $this->quantity = $quantity;
    }

    /** Copie le nom, la marque, l'image et le prix du produit au moment de l'achat. */
    public static function fromProduct(Order $order, Product $product, int $quantity): self
    {
        return new self($order, $product, $quantity);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getProductBrand(): string
    {
        return $this->productBrand;
    }

    public function getProductImage(): ?string
    {
        return $this->productImage;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getLineTotalInCents(): int
    {
        return $this->unitPriceInCents * $this->quantity;
    }
}
