<?php

declare(strict_types=1);

namespace App;

use App\Message\PurgeFailedMessages;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/** Planification « default » de l'application ; consommée par le worker via le transport « scheduler_default ». */
#[AsSchedule]
final class Schedule implements ScheduleProviderInterface
{
    public function __construct(
        private readonly CacheInterface $cache,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        return (new SymfonySchedule())
            ->stateful($this->cache) // l'état survit aux redémarrages du worker (arrêt horaire inclus)
            ->processOnlyLastMissedRun(true) // un worker arrêté longtemps ne rejoue qu'une seule purge

            // Quotidienne : conservation bornée des messages en échec (ADR 0005 D3).
            ->add(RecurringMessage::every('1 day', new PurgeFailedMessages()));
    }
}
