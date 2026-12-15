<?php

declare(strict_types=1);

namespace App\Message;

/** Tâche planifiée : purge quotidienne du transport « failed » (déclenchée par App\Scheduler\MainSchedule). */
final readonly class PurgeFailedMessages
{
}
