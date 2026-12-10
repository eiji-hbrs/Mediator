<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\InstrumentFamily;
use App\Enum\InstrumentType;
use App\Repository\ProductRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ORM\Index(name: 'idx_product_active_family', columns: ['is_active', 'instrument_family'])]
#[ORM\Index(name: 'idx_product_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'idx_product_slug', columns: ['slug'])]
#[ORM\HasLifecycleCallbacks]
#[Vich\Uploadable]
class Product
{
    /**
     * Prix maximal d'un produit (99 990 €), en centimes. Lié à `app.order_max_total_in_cents` (config/services.yaml) :
     * un exemplaire + le forfait de livraison doit toujours tenir sous le plafond d'une commande.
     */
    public const MAX_PRICE_IN_CENTS = 9_999_000;

    /** Stock maximal d'un produit (référence unique, reprise par StockManager). */
    public const MAX_STOCK = 100_000;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 150)]
    private string $name = '';

    /** Slug décoratif : jamais utilisé pour charger le produit (recherche par UUID). */
    #[ORM\Column(length: 170)]
    private string $slug = '';

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    private string $description = '';

    #[ORM\Column(length: 30, enumType: InstrumentFamily::class)]
    #[Assert\NotNull]
    private ?InstrumentFamily $instrumentFamily = null;

    #[ORM\Column(length: 30, enumType: InstrumentType::class)]
    #[Assert\NotNull]
    private ?InstrumentType $instrumentType = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private string $brand = '';

    /** Prix TTC en centimes. */
    #[ORM\Column(options: ['unsigned' => true])]
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(value: self::MAX_PRICE_IN_CENTS, message: 'Le prix ne peut pas dépasser 99 990 €.')]
    private int $priceInCents = 0;

    /** Modifié côté vente uniquement par le gestionnaire de stock. */
    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(value: self::MAX_STOCK, message: 'Le stock ne peut pas dépasser 100 000 unités.')]
    private int $stock = 0;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(
        maxSize: '2M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        maxWidth: 4000,
        maxHeight: 4000,
        maxPixels: 16_000_000,
        detectCorrupted: true,
        maxWidthMessage: 'La largeur de l\'image est trop grande ({{ width }} px). Maximum : {{ max_width }} px.',
        maxHeightMessage: 'La hauteur de l\'image est trop grande ({{ height }} px). Maximum : {{ max_height }} px.',
        maxPixelsMessage: 'L\'image contient trop de pixels ({{ pixels }}). Maximum : {{ max_pixels }} pixels.',
        corruptedMessage: 'Le fichier image est corrompu ou illisible.',
    )]
    private ?File $imageFile = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        $this->slug = (new AsciiSlugger())->slug($name)->lower()->truncate(170)->toString();

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getInstrumentFamily(): ?InstrumentFamily
    {
        return $this->instrumentFamily;
    }

    public function getInstrumentType(): ?InstrumentType
    {
        return $this->instrumentType;
    }

    /** La famille est dérivée du type : elle ne se saisit pas séparément. */
    public function setInstrumentType(InstrumentType $instrumentType): static
    {
        $this->instrumentType = $instrumentType;
        $this->instrumentFamily = $instrumentType->family();

        return $this;
    }

    public function getBrand(): string
    {
        return $this->brand;
    }

    /** Supprime les espaces superflus ; la casse (« Music Man ») est conservée. */
    public function setBrand(string $brand): static
    {
        $this->brand = trim((string) preg_replace('/\s+/u', ' ', $brand));

        return $this;
    }

    #[Assert\Callback]
    public function validateInstrumentType(ExecutionContextInterface $context): void
    {
        if (null === $this->instrumentType || null === $this->instrumentFamily) {
            return;
        }

        if ($this->instrumentFamily !== $this->instrumentType->family()) {
            $context->buildViolation('Le type « {{ type }} » n\'appartient pas à la famille « {{ famille }} ».')
                ->setParameter('{{ type }}', $this->instrumentType->label())
                ->setParameter('{{ famille }}', $this->instrumentFamily->label())
                ->atPath('instrumentType')
                ->addViolation();
        }
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    /** Doit toucher un champ mappé pour que Vich détecte le changement d'image seule. */
    public function setImageFile(?File $imageFile): static
    {
        $this->imageFile = $imageFile;

        if (null !== $imageFile) {
            $this->updatedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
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

    /** Vérification indicative ; la garantie se fait au décrément atomique du stock. */
    public function isPurchasable(int $quantity): bool
    {
        return $this->isActive && $quantity > 0 && $this->stock >= $quantity;
    }
}
