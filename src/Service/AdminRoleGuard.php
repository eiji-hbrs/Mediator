<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Exception\LastAdminException;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Règle « garder au moins un administrateur », commune à la commande app:user:demote et au back-office.
 *
 * Les lignes des administrateurs sont verrouillées (SELECT ... FOR UPDATE) : appelée dans la transaction
 * qui écrit le changement de rôle, elle empêche deux rétrogradations croisées de laisser zéro administrateur.
 * Appelée hors transaction, elle ouvre une transaction courte (simple vérification, sans effet durable). L'exception
 * est levée après la sortie de la transaction de la garde, sans fermer l'EntityManager.
 */
final class AdminRoleGuard
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws LastAdminException l'utilisateur est le dernier administrateur enregistré en base
     */
    public function assertCanDemote(User $user): void
    {
        // Transaction gérée à la main : wrapInTransaction() fermerait l'EntityManager si l'exception passait au travers.
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $admins = $this->users->lockAdminIds();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
        $connection->commit();

        if (\count($admins) <= 1 && \in_array($user->getId()->toRfc4122(), $admins, true)) {
            throw new LastAdminException('Impossible : il doit rester au moins un administrateur.');
        }
    }
}
