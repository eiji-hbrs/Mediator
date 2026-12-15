<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Story\AppStory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class SecurityTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'un-mot-de-passe-solide';

    /**
     * Crée le client et vide l'état du limiteur de connexion (login_throttling),
     * qui persiste dans le cache entre les tests et entre les exécutions.
     */
    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        self::getContainer()->get('cache.registration_limiter')->clear();

        return $client;
    }

    private function inscrire(KernelBrowser $client, string $email, string $mdp = self::MOT_DE_PASSE, string $confirmation = self::MOT_DE_PASSE): void
    {
        $client->request('GET', '/inscription');
        $client->submitForm("S'inscrire", [
            'registration_form[firstName]' => 'Ada',
            'registration_form[lastName]' => 'Lovelace',
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => $mdp,
            'registration_form[plainPassword][second]' => $confirmation,
        ]);
    }

    private function seConnecter(KernelBrowser $client, string $email, string $mdp): void
    {
        $client->request('GET', '/connexion');
        $client->submitForm('Se connecter', ['_username' => $email, '_password' => $mdp]);
    }

    public function testInscriptionReussie(): void
    {
        $client = $this->creerClient();
        $this->inscrire($client, 'Ada@Example.test');

        self::assertResponseRedirects('/');
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'ada@example.test']);
        self::assertInstanceOf(User::class, $user);
        self::assertNotSame(self::MOT_DE_PASSE, $user->getPassword());
        self::assertTrue(self::getContainer()->get('security.user_password_hasher')->isPasswordValid($user, self::MOT_DE_PASSE));
        self::assertContains('ROLE_USER', $user->getRoles());
        self::assertNotContains('ROLE_ADMIN', $user->getRoles());

        // Connexion automatique : /compte est accessible.
        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dd', 'Ada Lovelace');
    }

    public function testInscriptionRefuseEmailDejaUtilise(): void
    {
        $client = $this->creerClient();
        UserFactory::createOne(['email' => 'deja@example.test']);

        $this->inscrire($client, 'deja@example.test');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà');
        self::assertSame(1, self::getContainer()->get(UserRepository::class)->count(['email' => 'deja@example.test']));
    }

    public function testInscriptionRefuseMotDePasseCourtOuDifferent(): void
    {
        $client = $this->creerClient();

        $this->inscrire($client, 'court@example.test', 'court', 'court');
        self::assertResponseStatusCodeSame(422);

        $this->inscrire($client, 'diff@example.test', self::MOT_DE_PASSE, 'autre-mot-de-passe-1');
        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'diff@example.test']));
    }

    /** Non-régression : des champs vides donnaient une erreur 500 (null affecté à une propriété string). */
    public function testInscriptionAvecChampsVidesRenvoie422SansErreur500(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/inscription');
        $client->submitForm("S'inscrire", [
            'registration_form[firstName]' => '',
            'registration_form[lastName]' => '',
            'registration_form[email]' => '',
            'registration_form[plainPassword][first]' => '',
            'registration_form[plainPassword][second]' => '',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Veuillez saisir votre prénom.');
        self::assertSelectorTextContains('body', 'Veuillez saisir votre nom.');
        self::assertSelectorTextContains('body', 'Veuillez saisir votre email.');
    }

    public function testConnexionReussie(): void
    {
        $client = $this->creerClient();
        AppStory::load();

        $this->seConnecter($client, AppStory::CLIENT_EMAIL, 'password');

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertSelectorTextContains('.account-nav', 'Bonjour Clément');
    }

    public function testConnexionEchouee(): void
    {
        $client = $this->creerClient();
        AppStory::load();

        $this->seConnecter($client, AppStory::CLIENT_EMAIL, 'mauvais');

        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Identifiants invalides');
    }

    public function testCompteRedirigeUnAnonymeVersLaConnexion(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/compte');

        self::assertResponseRedirects('/connexion');
    }

    public function testUtilisateurConnecteRedirigeDepuisConnexion(): void
    {
        $client = $this->creerClient();
        AppStory::load();
        $this->seConnecter($client, AppStory::CLIENT_EMAIL, 'password');

        $client->request('GET', '/connexion');
        self::assertResponseRedirects('/');
    }

    public function testDeconnexion(): void
    {
        $client = $this->creerClient();
        AppStory::load();
        $this->seConnecter($client, AppStory::CLIENT_EMAIL, 'password');
        $client->request('GET', '/compte');

        // Le bouton de l'en-tête est un formulaire POST (jeton CSRF « logout »).
        $client->submitForm('Déconnexion');
        self::assertResponseRedirects('/');

        $client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testConnexionBloqueeApresCinqEchecs(): void
    {
        $client = $this->creerClient();
        AppStory::load();

        for ($i = 0; $i < 5; ++$i) {
            $this->seConnecter($client, AppStory::CLIENT_EMAIL, 'mauvais');
        }

        // Sixième tentative, avec le bon mot de passe : refusée.
        $this->seConnecter($client, AppStory::CLIENT_EMAIL, UserFactory::DEFAULT_PASSWORD);
        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'tentatives de connexion');

        $client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testConnexionDepuisUnAutreSiteRefusee(): void
    {
        $client = $this->creerClient();
        AppStory::load();

        $client->request('POST', '/connexion', [
            '_username' => AppStory::CLIENT_EMAIL,
            '_password' => UserFactory::DEFAULT_PASSWORD,
            '_csrf_token' => 'csrf-token',
        ], [], ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'https://evil.test']);

        self::assertResponseRedirects('/connexion');
        $client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testInscriptionDepuisUnAutreSiteRefusee(): void
    {
        $client = $this->creerClient();
        $crawler = $client->request('GET', '/inscription');
        $form = $crawler->selectButton("S'inscrire")->form([
            'registration_form[firstName]' => 'Eve',
            'registration_form[lastName]' => 'Attaquante',
            'registration_form[email]' => 'eve@example.test',
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration_form[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);

        $client->request('POST', '/inscription', $form->getPhpValues(), [], ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'https://evil.test']);

        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'eve@example.test']));
    }

    public function testConnexionIgnoreUneCibleExterne(): void
    {
        $client = $this->creerClient();
        AppStory::load();

        // Champ _target_path ajouté au formulaire, pointant vers un autre domaine :
        // le pare-feu doit le remplacer par la page d'accueil.
        $crawler = $client->request('GET', '/connexion');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => AppStory::CLIENT_EMAIL,
            '_password' => UserFactory::DEFAULT_PASSWORD,
        ]);
        $client->request('POST', '/connexion', $form->getPhpValues() + ['_target_path' => 'https://evil.test/vol']);

        self::assertResponseRedirects('/');
    }

    public function testSessionRegenereeALaConnexion(): void
    {
        $client = $this->creerClient();
        AppStory::load();

        // Une visite anonyme de /compte ouvre la session (mémorisation de la page cible).
        $client->request('GET', '/compte');
        $avant = $client->getCookieJar()->get('MOCKSESSID')?->getValue();
        self::assertNotNull($avant);

        $client->request('GET', '/connexion');
        $client->submitForm('Se connecter', [
            '_username' => AppStory::CLIENT_EMAIL,
            '_password' => UserFactory::DEFAULT_PASSWORD,
        ]);

        self::assertNotSame($avant, $client->getCookieJar()->get('MOCKSESSID')?->getValue());
    }

    public function testDeconnexionSansJetonCsrfRefusee(): void
    {
        $client = $this->creerClient();
        AppStory::load();
        $this->seConnecter($client, AppStory::CLIENT_EMAIL, 'password');

        $client->request('POST', '/deconnexion');
        self::assertResponseStatusCodeSame(403);

        // Toujours connecté.
        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful();
    }

    public function testDeconnexionEnGetRefusee(): void
    {
        $client = $this->creerClient();
        AppStory::load();
        $this->seConnecter($client, AppStory::CLIENT_EMAIL, 'password');

        $client->request('GET', '/deconnexion');
        self::assertResponseStatusCodeSame(405);

        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful();
    }

    public function testLEnTeteNOffreAucunLienDeDeconnexionEnGet(): void
    {
        $client = $this->creerClient();
        AppStory::load();
        $this->seConnecter($client, AppStory::CLIENT_EMAIL, 'password');

        $crawler = $client->request('GET', '/compte');

        self::assertCount(0, $crawler->filter('a[href*="/deconnexion"]'));
        // Bureau et mobile : deux formulaires POST avec jeton.
        self::assertCount(2, $crawler->filter('form[method="post"][action="/deconnexion"] input[name="_csrf_token"]'));
    }
}
