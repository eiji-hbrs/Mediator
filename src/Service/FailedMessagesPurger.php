<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Supprime les messages du transport Messenger « failed » plus anciens que la durée de conservation.
 * Une seule requête DELETE bornée à la file « failed » : les autres transports ne sont jamais touchés.
 */
final class FailedMessagesPurger
{
    private const string FAILED_QUEUE = 'failed';

    public function __construct(
        private readonly Connection $connection,
        /** Durée relative acceptée par DateTimeImmutable::modify, ex. « 7 days » (paramètre app.failed_messages_retention). */
        #[Autowire('%app.failed_messages_retention%')]
        private readonly string $retention,
    ) {
    }

    /** Date limite : les messages créés avant elle sont purgés. */
    public function threshold(?\DateTimeImmutable $now = null): \DateTimeImmutable
    {
        return ($now ?? new \DateTimeImmutable())->modify('-'.$this->retention);
    }

    /** Nombre de messages concernés, sans rien supprimer. */
    public function count(?\DateTimeImmutable $now = null): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM messenger_messages WHERE queue_name = :queue AND created_at < :limit',
            $this->parameters($now),
        );
    }

    /** @return int nombre de messages supprimés */
    public function purge(?\DateTimeImmutable $now = null): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM messenger_messages WHERE queue_name = :queue AND created_at < :limit',
            $this->parameters($now),
        );
    }

    /** @return array{queue: string, limit: string} */
    private function parameters(?\DateTimeImmutable $now): array
    {
        // Même format que le transport Doctrine de Messenger (heure locale du processus, sans fuseau).
        return ['queue' => self::FAILED_QUEUE, 'limit' => $this->threshold($now)->format('Y-m-d\TH:i:s')];
    }
}
