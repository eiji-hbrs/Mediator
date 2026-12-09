<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Contrôle d'accès au back-office : réservé à ROLE_ADMIN. */
final class AccesAdminTest extends WebTestCase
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

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/admin');

        self::assertResponseRedirects('/connexion');
    }

    public function testAnonymeNeVoitAucunCrud(): void
    {
        $client = $this->creerClient();
        $client->request('GET', $this->urlAdmin('product', 'index'));

        self::assertResponseRedirects('/connexion');
    }

    public function testRoleUserRefuseLeBackOffice(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', $this->urlAdmin('order', 'index'));
        self::assertResponseStatusCodeSame(403);
    }

    public function testRoleAdminAccedeAuTableauDeBord(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', 'Mediator — Administration');
    }

    public function testRoleAdminAccedeAuxIndexDesTroisCrud(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        foreach (['product', 'user', 'order'] as $crud) {
            $client->request('GET', $this->urlAdmin($crud, 'index'));
            self::assertResponseIsSuccessful(sprintf('Index de %s inaccessible.', $crud));
        }
    }

    public function testRegleAccesEtHierarchieDesRoles(): void
    {
        // Double vérification : la règle access_control couvre /admin, et ROLE_ADMIN inclut ROLE_USER.
        self::bootKernel();
        $patterns = self::getContainer()->get('security.access_map')->getPatterns(Request::create('/admin'));
        self::assertSame(['ROLE_ADMIN'], $patterns[0]);

        $hierarchie = self::getContainer()->get('security.role_hierarchy');
        self::assertNotContains('ROLE_ADMIN', $hierarchie->getReachableRoleNames(['ROLE_USER']));
        self::assertContains('ROLE_USER', $hierarchie->getReachableRoleNames(['ROLE_ADMIN']));
    }
}
