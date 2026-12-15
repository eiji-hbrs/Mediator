<?php

declare(strict_types=1);

namespace App\Tests\Scheduler;

use App\Message\PurgeFailedMessages;
use App\MessageHandler\PurgeFailedMessagesHandler;
use App\Schedule;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\PeriodicalTrigger;

final class MainScheduleTest extends KernelTestCase
{
    public function testLaPurgeEstPlanifieeUneFoisParJour(): void
    {
        self::bootKernel();
        $taches = self::getContainer()->get(Schedule::class)->getSchedule()->getRecurringMessages();

        self::assertCount(1, $taches);
        $tache = array_values($taches)[0];
        self::assertInstanceOf(PeriodicalTrigger::class, $tache->getTrigger());
        $maintenant = new \DateTimeImmutable('2026-01-01 00:00:00');
        self::assertSame('2026-01-02 00:00:00', $tache->getTrigger()->getNextRunDate($maintenant)?->format('Y-m-d H:i:s'));
        $messages = iterator_to_array($tache->getMessages(new MessageContext('default', 'x', $tache->getTrigger(), $maintenant)), false);
        self::assertInstanceOf(PurgeFailedMessages::class, $messages[0] ?? null);
    }

    public function testLeTransportDuPlanificateurEstDeclare(): void
    {
        self::bootKernel();

        self::assertTrue(self::getContainer()->get('messenger.receiver_locator')->has('scheduler_default'));
    }

    public function testLeMessagePlanifieAUnTraitement(): void
    {
        self::bootKernel();
        $application = new \Symfony\Bundle\FrameworkBundle\Console\Application(self::$kernel);
        $testeur = new \Symfony\Component\Console\Tester\CommandTester($application->find('debug:messenger'));
        $testeur->execute([]);

        self::assertStringContainsString(PurgeFailedMessagesHandler::class, $testeur->getDisplay());
    }
}
