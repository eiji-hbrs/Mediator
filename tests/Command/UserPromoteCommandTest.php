<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class UserPromoteCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function executer(string $email): CommandTester
    {
        $application = new Application(self::bootKernel());
        $testeur = new CommandTester($application->find('app:user:promote'));
        $testeur->execute(['email' => $email]);

        return $testeur;
    }

    private function roles(User $utilisateur): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(User::class, $utilisateur->getId())->getRoles();
    }

    public function testEmailInconnuEchoue(): void
    {
        $testeur = $this->executer('inconnu@example.test');

        self::assertNotSame(0, $testeur->getStatusCode());
        self::assertStringContainsString('Aucun utilisateur', $testeur->getDisplay());
    }

    public function testPromeutUnUtilisateurEtIgnoreLaCasse(): void
    {
        $utilisateur = UserFactory::createOne(['email' => 'lea@example.test']);

        $testeur = $this->executer('  Lea@Example.test ');

        self::assertSame(0, $testeur->getStatusCode());
        self::assertContains('ROLE_ADMIN', $this->roles($utilisateur));
        self::assertContains('ROLE_USER', $this->roles($utilisateur));
    }

    public function testLaPromotionEstIdempotente(): void
    {
        $utilisateur = UserFactory::createOne(['email' => 'lea@example.test']);
        $this->executer('lea@example.test');

        $testeur = $this->executer('lea@example.test');

        self::assertSame(0, $testeur->getStatusCode());
        self::assertStringContainsString('déjà administrateur', $testeur->getDisplay());
        self::assertSame(1, \count(array_keys($this->roles($utilisateur), 'ROLE_ADMIN', true)));
    }
}
