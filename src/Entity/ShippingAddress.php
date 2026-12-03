<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Adresse de livraison copiée dans la commande (valeur immuable). */
#[ORM\Embeddable]
final class ShippingAddress
{
    public function __construct(
        #[ORM\Column(length: 150)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 150)]
        private string $fullName,

        #[ORM\Column(length: 255)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        private string $street,

        #[ORM\Column(length: 20)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 20)]
        private string $postalCode,

        #[ORM\Column(length: 100)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        private string $city,

        #[ORM\Column(length: 2, options: ['fixed' => true])]
        #[Assert\Country]
        private string $countryCode,

        #[ORM\Column(length: 255, nullable: true)]
        #[Assert\Length(max: 255)]
        private ?string $streetComplement = null,
    ) {
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function getStreet(): string
    {
        return $this->street;
    }

    public function getStreetComplement(): ?string
    {
        return $this->streetComplement;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function getCountryCode(): string
    {
        return $this->countryCode;
    }
}
