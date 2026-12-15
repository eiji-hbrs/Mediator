<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Service\AdminRoleGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit 11 I4 : garder au moins un administrateur, y compris dans le back-office. */
final class UserCrudDernierAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportAdminTrait;

    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();

        return $client;
    }

    private function modifierRoles(KernelBrowser $client, User $cible, array $roles): void
    {
        $url = $this->urlAdmin('user', 'edit', $cible->getId()->toRfc4122());
        $client->request('GET', $url);
        $client->request('POST', $url, ['User' => [
            '_token' => (string) $client->getCrawler()->filter('input[name="User[_token]"]')->attr('value'),
            'roles' => $roles,
        ]]);
    }

    private function estAdmin(User $utilisateur): bool
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return \in_array('ROLE_ADMIN', $em->find(User::class, $utilisateur->getId())->getRoles(), true);
    }

    public function testUnAdministrateurPeutRetrograderUnAutreAdministrateur(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $autre = UserFactory::new()->admin()->create();

        $this->modifierRoles($client, $autre, ['ROLE_USER']);

        self::assertResponseRedirects();
        self::assertFalse($this->estAdmin($autre));
    }

    public function testLeDernierAdministrateurNePeutPasSeRetrograder(): void
    {
        $client = $this->creerClient();
        $admin = $this->connecterAdmin($client);

        $this->modifierRoles($client, $admin, ['ROLE_USER']);

        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->estAdmin($admin));
    }

    public function testLaGardeRefuseLeDernierAdministrateurEtAccepteLesAutres(): void
    {
        self::bootKernel();
        $garde = self::getContainer()->get(AdminRoleGuard::class);
        $seul = UserFactory::new()->admin()->create();
        $simple = UserFactory::createOne();

        // Un non-administrateur n'est jamais concerné.
        $garde->assertCanDemote($simple);

        try {
            $garde->assertCanDemote($seul);
            self::fail('Le dernier administrateur ne peut pas être rétrogradé.');
        } catch (\App\Exception\LastAdminException $e) {
            self::assertStringContainsString('au moins un administrateur', $e->getMessage());
        }

        UserFactory::new()->admin()->create();
        $garde->assertCanDemote($seul);
        $this->addToAssertionCount(1);
    }

    /** Course : l'état lu au moment du formulaire a changé avant l'enregistrement (autre administrateur déjà rétrogradé). */
    public function testUneRetrogradationCroiseeNeLaissePasZeroAdministrateur(): void
    {
        $client = $this->creerClient();
        $a = $this->connecterAdmin($client);
        $b = UserFactory::new()->admin()->create();

        // Le formulaire de « b » est ouvert par « a » alors que deux administrateurs existent.
        $url = $this->urlAdmin('user', 'edit', $b->getId()->toRfc4122());
        $client->request('GET', $url);
        $jeton = (string) $client->getCrawler()->filter('input[name="User[_token]"]')->attr('value');

        // Entre-temps, « a » (l'administrateur connecté) est rétrogradé en base par une autre voie : b est le dernier.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('UPDATE user SET roles = ? WHERE id = ?', ['[]', $a->getId()->toBinary()]);

        $client->request('POST', $url, ['User' => ['_token' => $jeton, 'roles' => ['ROLE_USER']]]);

        self::assertTrue($this->estAdmin($b), 'Le dernier administrateur est conservé.');
    }
}
