<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\RegistrationData;
use App\Exception\EmailAlreadyUsedException;
use App\Factory\UserFactory;
use App\Service\UserRegistration;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit 7 B4 : doublon d'email (inscriptions simultanées) = erreur métier, jamais un 500 ; contrainte portée par la base. */
final class UserRegistrationDoublonTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function donnees(string $email): RegistrationData
    {
        $donnees = new RegistrationData();
        $donnees->firstName = 'Ada';
        $donnees->lastName = 'Lovelace';
        $donnees->email = $email;
        $donnees->plainPassword = 'un-mot-de-passe-solide';

        return $donnees;
    }

    private function violation(): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException(
            new class('Duplicate entry', null, 1062) extends \Exception implements \Doctrine\DBAL\Driver\Exception {
                public function __construct(string $message, private readonly ?string $sqlState, int $code)
                {
                    parent::__construct($message, $code);
                }

                public function getSQLState(): ?string
                {
                    return $this->sqlState;
                }
            },
            null,
        );
    }

    public function testUneViolationDeContrainteAuFlushDevientEmailAlreadyUsedException(): void
    {
        self::bootKernel();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist');
        $violation = $this->violation();
        $em->method('flush')->willThrowException($violation);

        $service = new UserRegistration($em, self::getContainer()->get(UserPasswordHasherInterface::class));

        try {
            $service->register($this->donnees('ada@example.test'));
            self::fail('Une EmailAlreadyUsedException était attendue.');
        } catch (EmailAlreadyUsedException $e) {
            self::assertSame('Un compte existe déjà avec cet email.', $e->getMessage());
            self::assertSame($violation, $e->getPrevious(), 'L\'exception d\'origine doit être conservée.');
        }
    }

    public function testUneAutreErreurDeBaseNEstPasMasquee(): void
    {
        self::bootKernel();
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('flush')->willThrowException(new \RuntimeException('panne'));
        $service = new UserRegistration($em, self::getContainer()->get(UserPasswordHasherInterface::class));

        $this->expectException(\RuntimeException::class);
        $service->register($this->donnees('ada@example.test'));
    }

    public function testInsertionConcurrenteReelleEnBaseLeveEmailAlreadyUsedException(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $service = self::getContainer()->get(UserRegistration::class);

        // Course simulée : le compte est inséré en SQL brut, hors de la connaissance de l'EntityManager.
        $this->insererUtilisateurBrut('course@example.test');

        try {
            $service->register($this->donnees('course@example.test'));
            self::fail('Une EmailAlreadyUsedException était attendue.');
        } catch (EmailAlreadyUsedException) {
            self::assertSame(1, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM user'), 'Un seul compte doit exister.');
        }
    }

    public function testLaBaseRefuseUnDoublonDEmailSansPasserParUniqueEntity(): void
    {
        self::bootKernel();
        $this->insererUtilisateurBrut('unique@example.test');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->insererUtilisateurBrut('unique@example.test');
    }

    public function testLaBaseRefuseUnDoublonDEmailEnCasseDifferente(): void
    {
        self::bootKernel();
        $this->insererUtilisateurBrut('casse@example.test');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->insererUtilisateurBrut('CASSE@Example.TEST');
    }

    public function testLInscriptionNormaleReussitEtNormaliseLaCasse(): void
    {
        self::bootKernel();
        UserFactory::createOne(['email' => 'autre@example.test']);

        $user = self::getContainer()->get(UserRegistration::class)->register($this->donnees('Nouveau@Example.test'));

        self::assertSame('nouveau@example.test', $user->getEmail());
    }

    private function insererUtilisateurBrut(string $email): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement(
            'INSERT INTO user (id, email, roles, password, first_name, last_name, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [Uuid::v7()->toBinary(), $email, '[]', 'x', 'Ada', 'Lovelace'],
        );
    }
}
