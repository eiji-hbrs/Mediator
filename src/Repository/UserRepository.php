<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /** Met à jour le hash du mot de passe quand l'algorithme évolue. */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Instances de "%s" attendues, "%s" reçue.', User::class, $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Identifiants (RFC 4122) des administrateurs enregistrés en base, lignes verrouillées en écriture
     * (SELECT ... FOR UPDATE ; le résultat scalaire est binaire, d'où la conversion) : à appeler dans une transaction. Lit la base, pas l'état en mémoire.
     *
     * @return list<string>
     */
    public function lockAdminIds(): array
    {
        $lignes = $this->createQueryBuilder('u')
            ->select('u.id')
            ->where('u.roles LIKE :role')
            // Type explicite : sans lui, Doctrine encoderait le motif en JSON (colonne « roles » de type json).
            ->setParameter('role', '%"ROLE_ADMIN"%', ParameterType::STRING)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getScalarResult();

        return array_values(array_map(static fn (array $ligne): string => $ligne['id'] instanceof Uuid ? $ligne['id']->toRfc4122() : Uuid::fromBinary((string) $ligne['id'])->toRfc4122(), $lignes));
    }
}
