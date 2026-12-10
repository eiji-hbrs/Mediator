<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ContactData;
use App\Message\SendContactMessage;
use Symfony\Component\Messenger\MessageBusInterface;

/** Transforme les données validées du formulaire de contact en message asynchrone. */
final class ContactRequestSender
{
    public function __construct(private readonly MessageBusInterface $bus)
    {
    }

    public function send(ContactData $data): void
    {
        \assert(null !== $data->subject);

        $this->bus->dispatch(new SendContactMessage(
            $data->firstName,
            $data->lastName,
            $data->email,
            '' === trim((string) $data->phone) ? null : trim((string) $data->phone),
            $data->subject,
            $data->message,
        ));
    }
}
