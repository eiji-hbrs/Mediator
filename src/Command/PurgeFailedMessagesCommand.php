<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\FailedMessagesPurger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Purge les messages en échec définitif trop anciens (ils peuvent contenir des données personnelles). */
#[AsCommand(name: 'app:messenger:purge-failed', description: 'Supprime les messages du transport « failed » plus anciens que la durée de conservation')]
final class PurgeFailedMessagesCommand
{
    public function __construct(private readonly FailedMessagesPurger $purger)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Compte les messages concernés sans les supprimer')] bool $dryRun = false): int
    {
        $limit = $this->purger->threshold()->format('d/m/Y H:i');

        if ($dryRun) {
            $io->success(\sprintf('%d message(s) en échec antérieur(s) au %s seraient supprimés.', $this->purger->count(), $limit));

            return Command::SUCCESS;
        }

        $io->success(\sprintf('%d message(s) en échec antérieur(s) au %s supprimé(s).', $this->purger->purge(), $limit));

        return Command::SUCCESS;
    }
}
