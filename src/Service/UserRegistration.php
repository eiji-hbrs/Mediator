<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Crée un compte client (ROLE_USER) avec un mot de passe haché. */
final class UserRegistration
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function register(RegistrationData $data): User
    {
        $user = new User($data->email, $data->firstName, $data->lastName);
        $user->setRoles(['ROLE_USER']);
        $user->setPassword($this->passwordHasher->hashPassword($user, $data->plainPassword));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
