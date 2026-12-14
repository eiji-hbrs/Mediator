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
    #[Assert\NotBlank(message: 'contact.first_name.required')]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[^\p{C}]*\z/u', message: 'contact.control_characters')]
    public string $firstName = '';

    #[Assert\NotBlank(message: 'contact.last_name.required')]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[^\p{C}]*\z/u', message: 'contact.control_characters')]
    public string $lastName = '';

    #[Assert\NotBlank(message: 'contact.email.required')]
    #[Assert\Email(message: 'contact.email.invalid', mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 180)]
    public string $email = '';

    #[Assert\Length(max: 30)]
    #[Assert\Regex(pattern: '/^[0-9 +().\-]*\z/', message: 'contact.phone.invalid')]
    public ?string $phone = null;

    #[Assert\NotNull(message: 'contact.subject.required')]
    public ?ContactSubject $subject = null;

    #[Assert\NotBlank(message: 'contact.message.required')]
    #[Assert\Length(min: 10, max: 3000, minMessage: 'contact.message.too_short', maxMessage: 'contact.message.too_long')]
    public string $message = '';

    #[Assert\IsTrue(message: 'contact.consent.required')]
    public bool $consent = false;
}
