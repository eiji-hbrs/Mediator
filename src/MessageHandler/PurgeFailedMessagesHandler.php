<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PurgeFailedMessages;
use App\Service\FailedMessagesPurger;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class PurgeFailedMessagesHandler
{
    public function __construct(
        private readonly FailedMessagesPurger $purger,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(PurgeFailedMessages $message): void
    {
        $count = $this->purger->purge();
        $this->logger->info('Purge des messages en échec terminée.', ['supprimes' => $count]);
    }
}
