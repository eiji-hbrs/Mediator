<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'inscription.
 *
 * Non « readonly » : le composant Form hydrate les propriétés après construction.
 * L'unicité de l'email est vérifiée sur l'entité User.
 */
#[UniqueEntity(fields: ['email'], entityClass: User::class, message: 'Un compte existe déjà avec cet email.')]
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Veuillez saisir votre prénom.')]
    #[Assert\Length(max: 100)]
    public string $firstName = '';

    #[Assert\NotBlank(message: 'Veuillez saisir votre nom.')]
    #[Assert\Length(max: 100)]
    public string $lastName = '';

    #[Assert\NotBlank(message: 'Veuillez saisir votre email.')]
    #[Assert\Email(message: "Cet email n'est pas valide.")]
    #[Assert\Length(max: 180)]
    public string $email = '';

    #[Assert\NotBlank(message: 'Veuillez choisir un mot de passe.')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.')]
    #[Assert\NotCompromisedPassword(message: 'Ce mot de passe a été compromis dans une fuite de données : choisissez-en un autre.', skipOnError: true)]
    public string $plainPassword = '';
}
