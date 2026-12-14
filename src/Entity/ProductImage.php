<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProductImageRepository;
use App\Validator\ProductImageFile;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

/** Image de galerie d'un produit (en plus de l'image principale `Product::imageFilename`). */
#[ORM\Entity(repositoryClass: ProductImageRepository::class)]
#[ORM\Table(name: 'product_image')]
#[ORM\Index(name: 'idx_product_image_position', columns: ['product_id', 'position'])]
#[Vich\Uploadable]
class ProductImage
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Product::class, inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Product $product = null;

    /** Nom de fichier seul (jamais de chemin ni de binaire en base). */
    #[ORM\Column(length: 255, nullable: false)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'product_gallery', fileNameProperty: 'imageFilename')]
    #[ProductImageFile]
    private ?File $imageFile = null;

    #[ORM\Column(length: 150, nullable: true)]
    #[Assert\Length(max: 150)]
    private ?string $alt = null;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\Range(min: 0, max: 99)]
    private int $position = 0;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(?Product $product): static
    {
        $this->product = $product;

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

    /** Doit toucher un champ mappé pour que Vich détecte le changement de fichier. */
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

    public function getAlt(): ?string
    {
        return $this->alt;
    }

    public function setAlt(?string $alt): static
    {
        $alt = null === $alt ? null : trim($alt);
        $this->alt = '' === $alt ? null : $alt;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** Une image de galerie sans fichier (ni nouveau, ni existant) est refusée. */
    #[Assert\Callback]
    public function validateHasFile(ExecutionContextInterface $context): void
    {
        if (null === $this->imageFile && (null === $this->imageFilename || '' === $this->imageFilename)) {
            $context->buildViolation('product_image.file_required')
                ->atPath('imageFile')
                ->addViolation();
        }
    }
}
