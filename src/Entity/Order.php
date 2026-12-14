<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'customer_order')]
#[ORM\Index(name: 'idx_order_customer_created', columns: ['customer_id', 'created_at'])]
#[ORM\Index(name: 'idx_order_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class Order
{
    /** Alphabet base32 de Crockford (sans I, L, O, U) pour la référence lisible. */
    private const REFERENCE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /** Référence lisible « CMD-AAAAMMJJ-XXXXXX ». */
    #[ORM\Column(length: 20, unique: true)]
    private string $reference;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'orders')]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false, onDelete: 'RESTRICT')]
    private User $customer;

    /** Copie de l'email du client au moment de la commande (destinataire de la confirmation). */
    #[ORM\Column(length: 180)]
    private string $customerEmail;

    /** Écrit uniquement par le workflow « order_process » (voir setWorkflowMarking()). */
    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Cart;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(mappedBy: 'order', targetEntity: OrderItem::class, cascade: ['persist'])]
    private Collection $items;

    /** Frais de livraison forfaitaires TTC en centimes, figés à la création de la commande. */
    #[ORM\Column(options: ['unsigned' => true])]
    private int $shippingInCents;

    /** Total TTC en centimes : somme des lignes + frais de livraison. */
    #[ORM\Column(options: ['unsigned' => true])]
    private int $totalInCents = 0;

    /** Langue de la commande (ADR 0005 D10) : figée à la création, sert au rendu des emails par le worker. */
    #[ORM\Column(length: 5)]
    private string $locale;

    #[ORM\Embedded(class: ShippingAddress::class, columnPrefix: 'shipping_')]
    #[Assert\Valid]
    private ShippingAddress $shippingAddress;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $paymentProvider = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $paymentReference = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    /** Verrou optimiste (double clic « Simuler succès », transitions concurrentes). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $customer, ShippingAddress $shippingAddress, int $shippingInCents = 0, string $locale = 'fr')
    {
        if ($shippingInCents < 0) {
            throw new \InvalidArgumentException('Les frais de livraison ne peuvent pas être négatifs.');
        }
        if (1 !== preg_match('/^[a-z]{2}$/', $locale)) {
            throw new \InvalidArgumentException('La langue de la commande doit être un code de deux lettres minuscules.');
        }

        $this->locale = $locale;
        $this->shippingInCents = $shippingInCents;
        $this->totalInCents = $shippingInCents;
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->reference = self::generateReference($this->createdAt);
        $this->customer = $customer;
        $this->customerEmail = $customer->getEmail();
        $this->shippingAddress = $shippingAddress;
        $this->items = new ArrayCollection();
    }

    private static function generateReference(\DateTimeImmutable $date): string
    {
        $suffix = '';
        $max = \strlen(self::REFERENCE_ALPHABET) - 1;
        for ($i = 0; $i < 6; ++$i) {
            $suffix .= self::REFERENCE_ALPHABET[random_int(0, $max)];
        }

        return \sprintf('CMD-%s-%s', $date->format('Ymd'), $suffix);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getCustomer(): User
    {
        return $this->customer;
    }

    /** Langue de la commande (lecture seule : écrite une fois, à la création). */
    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getCustomerEmail(): string
    {
        return $this->customerEmail;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    /**
     * @internal Réservé au marking store du workflow « order_process » :
     *           ne jamais appeler directement, utiliser Workflow::apply().
     */
    public function getWorkflowMarking(): OrderStatus
    {
        return $this->status;
    }

    /**
     * @internal Réservé au marking store du workflow « order_process » :
     *           ne jamais appeler directement, utiliser Workflow::apply().
     *
     * @param array<string, mixed> $context
     */
    public function setWorkflowMarking(OrderStatus $marking, array $context = []): void
    {
        $this->status = $marking;
    }

    /** @return Collection<int, OrderItem> */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /** Ajoute une ligne et recalcule le total ; refusé hors de l'état « cart ». */
    public function addItem(OrderItem $item): static
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('Une ligne ne peut être ajoutée qu\'à une commande à l\'état « cart ».');
        }
        if ($item->getOrder() !== $this) {
            throw new \LogicException('La ligne appartient à une autre commande.');
        }

        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $this->recalculateTotal();
        }

        return $this;
    }

    private function recalculateTotal(): void
    {
        $total = $this->shippingInCents;
        foreach ($this->items as $item) {
            $total += $item->getLineTotalInCents();
        }
        $this->totalInCents = $total;
    }

    public function getShippingInCents(): int
    {
        return $this->shippingInCents;
    }

    /** Somme des lignes, hors livraison. */
    public function getSubtotalInCents(): int
    {
        return $this->totalInCents - $this->shippingInCents;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    public function getShippingAddress(): ShippingAddress
    {
        return $this->shippingAddress;
    }

    public function getPaymentProvider(): ?string
    {
        return $this->paymentProvider;
    }

    public function getPaymentReference(): ?string
    {
        return $this->paymentReference;
    }

    /** Renseigne la passerelle et la référence de transaction (via PaymentGatewayInterface). */
    public function recordPayment(string $provider, string $reference): static
    {
        $this->paymentProvider = $provider;
        $this->paymentReference = $reference;

        return $this;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    /** À appeler depuis le subscriber de « completed.pay ». */
    public function markAsPaid(\DateTimeImmutable $paidAt = new \DateTimeImmutable()): static
    {
        $this->paidAt = $paidAt;

        return $this;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
