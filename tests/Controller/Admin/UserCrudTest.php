<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** CRUD Utilisateur : liste et détail, édition des seuls rôles, pas de création ni de suppression. */
final class UserCrudTest extends WebTestCase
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

    /** Jeton CSRF du formulaire d'édition EasyAdmin (champ « User[_token] »). */
    private function jetonFormulaire(KernelBrowser $client): string
    {
        return (string) $client->getCrawler()->filter('input[name="User[_token]"]')->attr('value');
    }

    private function rafraichir(User $utilisateur): User
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(User::class)->find($utilisateur->getId());
    }

    public function testIndexEtDetailAccessibles(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $lectrice = UserFactory::createOne(['email' => 'lectrice@example.test']);

        $client->request('GET', $this->urlAdmin('user', 'index'));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'lectrice@example.test');

        $client->request('GET', $this->urlAdmin('user', 'detail', $lectrice->getId()->toRfc4122()));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'lectrice@example.test');
    }

    public function testCreationEtSuppressionIndisponibles(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $utilisateur = UserFactory::createOne();
        $id = $utilisateur->getId()->toRfc4122();

        $client->request('GET', $this->urlAdmin('user', 'new'));
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', $this->urlAdmin('user', 'delete', $id));
        self::assertResponseStatusCodeSame(403);

        self::assertNotNull(self::getContainer()->get(EntityManagerInterface::class)->find(User::class, $utilisateur->getId()));
    }

    public function testFormulaireLimiteAuxRoles(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $utilisateur = UserFactory::createOne();

        $client->request('GET', $this->urlAdmin('user', 'edit', $utilisateur->getId()->toRfc4122()));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $client->getCrawler()->filter('input[name="User[password]"]'));
        self::assertCount(0, $client->getCrawler()->filter('input[name="User[email]"]'));
        self::assertGreaterThan(0, $client->getCrawler()->filter('input[name="User[roles][]"]')->count());
    }

    public function testAdminPeutAccorderLeRoleAdminAUnAutre(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $cible = UserFactory::createOne();
        $url = $this->urlAdmin('user', 'edit', $cible->getId()->toRfc4122());

        $client->request('GET', $url);
        $client->request('POST', $url, ['User' => [
            '_token' => $this->jetonFormulaire($client),
            'roles' => ['ROLE_USER', 'ROLE_ADMIN'],
        ]]);

        self::assertResponseRedirects();
        self::assertContains('ROLE_ADMIN', $this->rafraichir($cible)->getRoles());
    }

    public function testAdminNePeutPasSeRetirerLeRoleAdmin(): void
    {
        $client = $this->creerClient();
        $admin = $this->connecterAdmin($client);
        $url = $this->urlAdmin('user', 'edit', $admin->getId()->toRfc4122());

        $client->request('GET', $url);
        $client->request('POST', $url, ['User' => [
            '_token' => $this->jetonFormulaire($client),
            'roles' => ['ROLE_USER'],
        ]]);

        // Le formulaire est réaffiché avec l'erreur (422, EasyAdmin), et rien n'est enregistré.
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Vous ne pouvez pas retirer votre propre rôle administrateur.', (string) $client->getResponse()->getContent());
        self::assertContains('ROLE_ADMIN', $this->rafraichir($admin)->getRoles());
    }
}
