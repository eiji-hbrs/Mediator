<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\SendContactMessage;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Address;

/**
 * Transmet une demande de contact à la boutique.
 *
 * L'objet est construit uniquement depuis le libellé de l'enum ; l'adresse du visiteur n'est qu'en Reply-To
 * (jamais en From) et n'est jamais journalisée. Aucun accusé de réception n'est envoyé au visiteur.
 */
#[AsMessageHandler]
final class SendContactMessageHandler
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.mailer_from%')]
        private readonly string $from,
        #[Autowire('%app.contact_recipient%')]
        private readonly string $recipient,
    ) {
    }

    public function __invoke(SendContactMessage $message): void
    {
        $nom = trim((string) preg_replace('/[\p{C}"<>]+/u', ' ', $message->firstName.' '.$message->lastName));

        $email = (new TemplatedEmail())
            ->from(new Address($this->from, 'Mediator'))
            ->to($this->recipient)
            ->replyTo(new Address($message->email, $nom))
            ->subject('[Contact] '.$message->subject->label())
            ->htmlTemplate('email/contact.html.twig')
            ->textTemplate('email/contact.txt.twig')
            ->context(['message' => $message, 'nom' => $nom]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            // Ni adresse du visiteur, ni contenu : seulement la nature de l'erreur.
            $this->logger->error('Échec d\'envoi d\'un message de contact (nouvelle tentative possible).', ['exception_class' => $e::class]);

            throw $e; // Messenger replanifie selon la retry_strategy du transport « async ».
        }
    }
}
