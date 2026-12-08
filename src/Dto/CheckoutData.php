<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire de validation de commande (adresse de livraison + empreinte du panier).
 *
 * Non « readonly » : le composant Form hydrate les propriétés après construction.
 */
final class CheckoutData
{
    /** Pays desservis (codes ISO 3166-1 alpha-2) : Belgique, France, Luxembourg, Pays-Bas, Espagne. */
    public const COUNTRIES = ['BE', 'FR', 'LU', 'NL', 'ES'];

    #[Assert\NotBlank(message: 'Veuillez saisir le nom du destinataire.')]
    #[Assert\Length(max: 150)]
    public ?string $fullName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir la rue et le numéro.')]
    #[Assert\Length(max: 255)]
    public ?string $street = null;

    #[Assert\Length(max: 255)]
    public ?string $streetComplement = null;

    #[Assert\NotBlank(message: 'Veuillez saisir le code postal.')]
    #[Assert\Length(max: 20)]
    public ?string $postalCode = null;

    #[Assert\NotBlank(message: 'Veuillez saisir la ville.')]
    #[Assert\Length(max: 100)]
    public ?string $city = null;

    #[Assert\Choice(choices: self::COUNTRIES, message: 'Nous ne livrons pas dans ce pays.')]
    public ?string $countryCode = 'FR';

    /** Empreinte du panier affiché au récapitulatif (voir CartService::fingerprint()). */
    #[Assert\NotBlank]
    public ?string $cartFingerprint = null;
}
