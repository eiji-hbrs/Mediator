<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\InstrumentFamily;
use App\Enum\InstrumentType;
use App\Repository\ProductRepository;
use App\Validator\ProductImageFile;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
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
#[ORM\UniqueConstraint(name: 'uniq_product_reference', columns: ['reference'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['reference'], message: 'Cette référence est déjà utilisée par un autre produit.')]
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

    /** Nombre maximal d'images de galerie (hors image principale). */
    public const MAX_GALLERY_IMAGES = 5;

    public const MAX_HIGHLIGHTS = 6;

    public const MAX_SPECIFICATIONS = 20;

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
    #[ProductImageFile]
    private ?File $imageFile = null;

    /** Images de galerie, affichées après l'image principale. */
    #[ORM\OneToMany(targetEntity: ProductImage::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Assert\Count(max: self::MAX_GALLERY_IMAGES, maxMessage: 'Une fiche accepte au plus {{ limit }} images de galerie.')]
    #[Assert\Valid]
    private Collection $images;

    /** Référence interne, en majuscules (ex. MED-LYR-007) ; saisie par l'administrateur. */
    #[ORM\Column(length: 32)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 32)]
    #[Assert\Regex(pattern: '/^[A-Z0-9]+(?:-[A-Z0-9]+)*\z/', message: 'La référence ne peut contenir que des lettres, des chiffres et des tirets (ex. MED-LYR-007).')]
    private string $reference = '';

    /** Accroche de la carte catalogue. */
    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $summary = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $origin = null;

    /**
     * Points forts : liste ordonnée de paires libellé / valeur.
     *
     * @var list<array{label: string, value: string}>
     */
    #[ORM\Column(type: 'json')]
    #[Assert\Count(max: self::MAX_HIGHLIGHTS, maxMessage: 'Au plus {{ limit }} points forts.')]
    #[Assert\All([
        new Assert\Sequentially([
            new Assert\NotNull(),
            new Assert\Type('array'),
            new Assert\Collection(
                fields: [
                    'label' => [new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(max: 40)],
                    'value' => [new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(max: 120)],
                ],
                allowExtraFields: false,
                allowMissingFields: false,
            ),
        ]),
    ])]
    private array $highlights = [];

    /**
     * Caractéristiques techniques : liste ordonnée de paires libellé / valeur.
     *
     * @var list<array{label: string, value: string}>
     */
    #[ORM\Column(type: 'json')]
    #[Assert\Count(max: self::MAX_SPECIFICATIONS, maxMessage: 'Au plus {{ limit }} caractéristiques.')]
    #[Assert\All([
        new Assert\Sequentially([
            new Assert\NotNull(),
            new Assert\Type('array'),
            new Assert\Collection(
                fields: [
                    'label' => [new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(max: 60)],
                    'value' => [new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(max: 255)],
                ],
                allowExtraFields: false,
                allowMissingFields: false,
            ),
        ]),
    ])]
    private array $specifications = [];

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->images = new ArrayCollection();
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
            // `updated_at` est stocké à la seconde : une valeur de la même seconde que celle en base ne serait
            // pas vue comme un changement, et Vich n'écrirait pas le fichier. On avance donc d'au moins 1 s.
            $maintenant = new \DateTimeImmutable();
            if ($maintenant->getTimestamp() <= $this->updatedAt->getTimestamp()) {
                $maintenant = $this->updatedAt->modify('+1 second');
            }
            $this->updatedAt = $maintenant;
        }

        return $this;
    }

    /** @return Collection<int, ProductImage> */
    public function getImages(): Collection
    {
        return $this->images;
    }

    public function addImage(ProductImage $image): static
    {
        if (!$this->images->contains($image)) {
            $this->images->add($image);
            $image->setProduct($this);
        }

        return $this;
    }

    public function removeImage(ProductImage $image): static
    {
        // orphanRemoval supprime la ligne ; Vich (mapping product_gallery, delete_on_remove) supprime aussi le fichier,
        // sauf les fichiers de démo `demo-*` partagés, protégés par App\EventListener\ProtegerFichiersDemoListener.
        $this->images->removeElement($image);

        return $this;
    }

    /**
     * Textes alternatifs saisis en administration, indexés par nom de fichier (images de galerie ayant un `alt`).
     *
     * @return array<string, string>
     */
    public function getGalleryAlts(): array
    {
        $alts = [];
        foreach ($this->images as $image) {
            $nom = $image->getImageFilename();
            $alt = $image->getAlt();
            if (null !== $nom && null !== $alt && '' !== $alt && !isset($alts[$nom])) {
                $alts[$nom] = $alt;
            }
        }

        return $alts;
    }

    /**
     * Noms de fichiers de la galerie : image principale d'abord, puis les images de galerie dans l'ordre, sans doublon.
     *
     * @return list<string>
     */
    public function getGalleryFilenames(): array
    {
        $noms = [];

        if (null !== $this->imageFilename && '' !== $this->imageFilename) {
            $noms[] = $this->imageFilename;
        }

        foreach ($this->images as $image) {
            $nom = $image->getImageFilename();
            if (null !== $nom && '' !== $nom) {
                $noms[] = $nom;
            }
        }

        return array_values(array_unique($noms));
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    /** Retire tous les espaces et met en majuscules. */
    public function setReference(string $reference): static
    {
        $this->reference = mb_strtoupper((string) preg_replace('/\s+/u', '', $reference));

        return $this;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(?string $summary): static
    {
        $this->summary = self::nullIfBlank($summary);

        return $this;
    }

    public function getOrigin(): ?string
    {
        return $this->origin;
    }

    public function setOrigin(?string $origin): static
    {
        $this->origin = self::nullIfBlank($origin);

        return $this;
    }

    /** @return list<array{label: string, value: string}> */
    public function getHighlights(): array
    {
        return $this->highlights;
    }

    /** @param array<mixed> $highlights */
    public function setHighlights(array $highlights): static
    {
        // Les éléments mal formés sont conservés tels quels pour que la validation les signale.
        /** @var list<array{label: string, value: string}> $normalise */
        $normalise = self::normalizePairs($highlights);
        $this->highlights = $normalise;

        return $this;
    }

    /** @return list<array{label: string, value: string}> */
    public function getSpecifications(): array
    {
        return $this->specifications;
    }

    /** @param array<mixed> $specifications */
    public function setSpecifications(array $specifications): static
    {
        /** @var list<array{label: string, value: string}> $normalise */
        $normalise = self::normalizePairs($specifications);
        $this->specifications = $normalise;

        return $this;
    }

    private static function nullIfBlank(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }

    /**
     * Retire les espaces superflus, supprime les paires entièrement vides et réindexe.
     * Les éléments qui ne sont pas des paires de chaînes sont laissés intacts (rejetés par la validation).
     *
     * @param array<mixed> $pairs
     *
     * @return list<mixed>
     */
    private static function normalizePairs(array $pairs): array
    {
        $resultat = [];

        foreach ($pairs as $pair) {
            if (\is_array($pair)) {
                foreach (['label', 'value'] as $cle) {
                    if (\array_key_exists($cle, $pair) && \is_string($pair[$cle])) {
                        $pair[$cle] = trim($pair[$cle]);
                    }
                }

                $label = $pair['label'] ?? null;
                $value = $pair['value'] ?? null;
                if (2 === \count($pair) && ('' === $label || null === $label) && ('' === $value || null === $value)) {
                    continue;
                }
            }

            $resultat[] = $pair;
        }

        return $resultat;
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
