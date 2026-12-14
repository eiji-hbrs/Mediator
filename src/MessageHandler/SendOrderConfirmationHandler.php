<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\SendOrderConfirmation;
use App\Repository\OrderRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Envoie la confirmation de commande (capturée par Mailpit en dev).
 *
 * Message traité en asynchrone (transport « async ») : une erreur d'envoi remonte pour déclencher
 * les nouvelles tentatives de Messenger (puis le transport « failed »). Seule la référence de commande
 * est journalisée, jamais d'adresse, de nom ni de contenu d'email.
 */
#[AsMessageHandler]
final class SendOrderConfirmationHandler
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.mailer_from%')]
        private readonly string $from,
    ) {
    }

    public function __invoke(SendOrderConfirmation $message): void
    {
        $order = null;
        if (Uuid::isValid($message->orderId)) {
            $order = $this->orders->find(Uuid::fromString($message->orderId));
        }
        if (null === $order) {
            // Réessayer ne servirait à rien : le message part directement en échec définitif.
            throw new UnrecoverableMessageHandlingException(\sprintf('Commande introuvable pour la confirmation (id %s).', $message->orderId));
        }

        $email = (new TemplatedEmail())
            ->from(new Address($this->from, 'Mediator'))
            ->to($order->getCustomerEmail())
            // Le worker n'a pas de requête : tout est rendu dans la langue figée de la commande (ADR 0005 D11).
            ->subject($this->translator->trans('order_confirmation.subject', ['reference' => $order->getReference()], 'emails', $order->getLocale()))
            ->locale($order->getLocale())
            ->htmlTemplate('email/order_confirmation.html.twig')
            ->context(['order' => $order, 'locale' => $order->getLocale()]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Échec d\'envoi de la confirmation de commande (nouvelle tentative possible).', [
                'reference' => $order->getReference(),
                'exception' => $e,
            ]);

            throw $e; // Messenger replanifie selon la retry_strategy du transport « async ».
        }
    }
}
