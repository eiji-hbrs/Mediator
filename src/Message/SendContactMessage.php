<?php

declare(strict_types=1);

namespace App\Message;

use App\Enum\ContactSubject;

/** Demande de contact à transmettre à la boutique par email (traitée en asynchrone, rien n'est stocké en base). */
final readonly class SendContactMessage
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?string $phone,
        public ContactSubject $subject,
        public string $message,
    ) {
    }
}
