<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Donne le rôle administrateur à un compte existant (le compte est créé par l'inscription publique, sans mot de passe en argument). */
#[AsCommand(name: 'app:user:promote', description: 'Donne le rôle ROLE_ADMIN à un utilisateur existant')]
final class UserPromoteCommand
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Email du compte')] string $email): int
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (null === $user) {
            $io->error('Aucun utilisateur avec cet email.');

            return Command::FAILURE;
        }

        if (\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $io->success('Cet utilisateur est déjà administrateur.');

            return Command::SUCCESS;
        }

        $user->setRoles([...$user->getRoles(), 'ROLE_ADMIN']);
        $this->entityManager->flush();
        $io->success('Rôle administrateur accordé.');

        return Command::SUCCESS;
    }
}
