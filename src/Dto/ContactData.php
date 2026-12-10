<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ContactSubject;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire de contact.
 *
 * Non « readonly » : le composant Form hydrate les propriétés après construction. Exception assumée à la règle
 * « DTO en readonly class » de CLAUDE.md §5 (ADR 0004 D10, comme RegistrationData) ; le message transmis au
 * bus (SendContactMessage) est, lui, une classe readonly.
 * Les caractères de contrôle (retours à la ligne) sont refusés dans les champs d'une seule ligne.
 */
final class ContactData
{
    #[Assert\NotBlank(message: 'Veuillez saisir votre prénom.')]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[^\p{C}]*\z/u', message: 'Ce champ contient des caractères non autorisés.')]
    public string $firstName = '';

    #[Assert\NotBlank(message: 'Veuillez saisir votre nom.')]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[^\p{C}]*\z/u', message: 'Ce champ contient des caractères non autorisés.')]
    public string $lastName = '';

    #[Assert\NotBlank(message: 'Veuillez saisir votre email.')]
    #[Assert\Email(message: "Cet email n'est pas valide.", mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 180)]
    public string $email = '';

    #[Assert\Length(max: 30)]
    #[Assert\Regex(pattern: '/^[0-9 +().\-]*\z/', message: 'Le téléphone ne doit contenir que des chiffres, des espaces et + ( ) . -')]
    public ?string $phone = null;

    #[Assert\NotNull(message: 'Veuillez choisir un objet.')]
    public ?ContactSubject $subject = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre message.')]
    #[Assert\Length(min: 10, max: 3000, minMessage: 'Votre message doit contenir au moins {{ limit }} caractères.', maxMessage: 'Votre message ne peut pas dépasser {{ limit }} caractères.')]
    public string $message = '';

    #[Assert\IsTrue(message: 'Vous devez accepter le traitement de vos données pour envoyer ce message.')]
    public bool $consent = false;
}
