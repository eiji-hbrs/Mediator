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

final class UserDemoteCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function executer(string $email): CommandTester
    {
        $application = new Application(self::bootKernel());
        $testeur = new CommandTester($application->find('app:user:demote'));
        $testeur->execute(['email' => $email]);

        return $testeur;
    }

    private function estAdmin(User $utilisateur): bool
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return \in_array('ROLE_ADMIN', $em->find(User::class, $utilisateur->getId())->getRoles(), true);
    }

    public function testEmailInconnuEchoue(): void
    {
        $testeur = $this->executer('inconnu@example.test');

        self::assertNotSame(0, $testeur->getStatusCode());
    }

    public function testRefuseDeRetrograderLeDernierAdministrateur(): void
    {
        $seul = UserFactory::new()->admin()->create(['email' => 'seul@example.test']);

        $testeur = $this->executer('seul@example.test');

        self::assertNotSame(0, $testeur->getStatusCode());
        self::assertStringContainsString('au moins un administrateur', $testeur->getDisplay());
        self::assertTrue($this->estAdmin($seul));
    }

    public function testRetrogradeQuandUnAutreAdministrateurExiste(): void
    {
        $a = UserFactory::new()->admin()->create(['email' => 'a@example.test']);
        $b = UserFactory::new()->admin()->create(['email' => 'b@example.test']);

        $testeur = $this->executer('a@example.test');

        self::assertSame(0, $testeur->getStatusCode());
        self::assertFalse($this->estAdmin($a));
        self::assertTrue($this->estAdmin($b));

        // Il ne reste que b : il ne peut plus être rétrogradé.
        $suite = $this->executer('b@example.test');
        self::assertNotSame(0, $suite->getStatusCode());
        self::assertTrue($this->estAdmin($b));
    }

    public function testUnNonAdministrateurNEstPasUneErreur(): void
    {
        UserFactory::new()->admin()->create(['email' => 'chef@example.test']);
        $simple = UserFactory::createOne(['email' => 'simple@example.test']);

        $testeur = $this->executer('simple@example.test');

        self::assertSame(0, $testeur->getStatusCode());
        self::assertFalse($this->estAdmin($simple));
    }
}
