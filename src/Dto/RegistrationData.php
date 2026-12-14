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
#[UniqueEntity(fields: ['email'], entityClass: User::class, message: 'registration.email.already_used')]
final class RegistrationData
{
    #[Assert\NotBlank(message: 'registration.first_name.required')]
    #[Assert\Length(max: 100)]
    public string $firstName = '';

    #[Assert\NotBlank(message: 'registration.last_name.required')]
    #[Assert\Length(max: 100)]
    public string $lastName = '';

    #[Assert\NotBlank(message: 'registration.email.required')]
    #[Assert\Email(message: 'registration.email.invalid')]
    #[Assert\Length(max: 180)]
    public string $email = '';

    #[Assert\NotBlank(message: 'registration.password.required')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'registration.password.too_short')]
    #[Assert\NotCompromisedPassword(message: 'registration.password.compromised', skipOnError: true)]
    public string $plainPassword = '';
}
