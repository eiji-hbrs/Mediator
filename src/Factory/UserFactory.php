<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    /** Mot de passe en clair des comptes de démo (dev et tests uniquement). */
    public const DEFAULT_PASSWORD = 'password';

    private const PRENOMS = ['Camille', 'Julien', 'Léa', 'Thomas', 'Inès', 'Hugo', 'Manon', 'Lucas', 'Chloé', 'Nathan', 'Sarah', 'Maxime'];
    private const NOMS = ['Martin', 'Bernard', 'Dubois', 'Moreau', 'Laurent', 'Simon', 'Michel', 'Lefebvre', 'Garnier', 'Rousseau', 'Fournier', 'Girard'];

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /**
     * L'attribut « password » reçoit le mot de passe EN CLAIR ; il est haché
     * après instanciation (voir initialize()) : seul le hash atteint la base.
     *
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'email' => self::faker()->unique()->numerify('client-####').'@example.test',
            'firstName' => self::faker()->randomElement(self::PRENOMS),
            'lastName' => self::faker()->randomElement(self::NOMS),
            'password' => self::DEFAULT_PASSWORD,
            'roles' => [],
        ];
    }

    /** Compte administrateur (ROLE_ADMIN). */
    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    protected function initialize(): static
    {
        return $this->afterInstantiate(function (User $user): void {
            $user->setPassword($this->passwordHasher->hashPassword($user, $user->getPassword()));
        });
    }
}
