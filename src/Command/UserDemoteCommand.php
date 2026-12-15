<?php

declare(strict_types=1);

namespace App\Command;

use App\Exception\LastAdminException;
use App\Repository\UserRepository;
use App\Service\AdminRoleGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Retire le rôle administrateur, sauf au dernier administrateur (garde « au moins un admin », dans la transaction). */
#[AsCommand(name: 'app:user:demote', description: 'Retire le rôle ROLE_ADMIN à un utilisateur (jamais au dernier administrateur)')]
final class UserDemoteCommand
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly AdminRoleGuard $guard,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Email du compte')] string $email): int
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (null === $user) {
            $io->error('Aucun utilisateur avec cet email.');

            return Command::FAILURE;
        }

        if (!\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $io->success('Cet utilisateur n\'est pas administrateur.');

            return Command::SUCCESS;
        }

        try {
            $this->entityManager->wrapInTransaction(function () use ($user): void {
                $this->guard->assertCanDemote($user);
                $user->setRoles(array_values(array_diff($user->getRoles(), ['ROLE_ADMIN'])));
            });
        } catch (LastAdminException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success('Rôle administrateur retiré.');

        return Command::SUCCESS;
    }
}
