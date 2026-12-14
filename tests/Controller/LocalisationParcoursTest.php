<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\InstrumentType;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Parcours complets en /en et /es (ADR 0005, lot 1) : inscription, connexion, panier, paiement factice, commandes. */
final class LocalisationParcoursTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    private const MOT_DE_PASSE = 'un-mot-de-passe-solide';

    /** @return iterable<string, array{string}> */
    public static function langues(): iterable
    {
        yield 'en' => ['en'];
        yield 'es' => ['es'];
    }

    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        self::getContainer()->get('cache.registration_limiter')->clear();

        return $client;
    }

    /** Envoie une action d'un composant Live comme le fait le JavaScript (URL et propriétés lues dans la page). */
    private function actionLive(KernelBrowser $client, Crawler $page, string $composant, string $action, array $args = []): void
    {
        $noeud = $page->filter(sprintf('[data-live-name-value="%s"]', $composant))->first();
        $props = json_decode((string) $noeud->attr('data-live-props-value'), true, flags: \JSON_THROW_ON_ERROR);
        $client->request(
            'POST',
            $noeud->attr('data-live-url-value').'/'.$action,
            ['data' => json_encode(['props' => $props, 'args' => $args], \JSON_THROW_ON_ERROR)],
            [],
            ['HTTP_ACCEPT' => 'application/vnd.live-component+html', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
        );
    }

    private function urlFiche(\App\Entity\Product $produit, string $prefixe = ''): string
    {
        return sprintf('%s/produit/%s/%s', $prefixe, $produit->getId()->toRfc4122(), $produit->getSlug());
    }

    private function commandeDe(User $client, int $stock = 5): Order
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $produit = $this->produitDeTest($stock);
        $order = new \App\Entity\Order($client, new \App\Entity\ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        $order->addItem(\App\Entity\OrderItem::fromProduct($order, $produit, 1));
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');
        $em->persist($order);
        $em->flush();

        return $order;
    }

    // 1. Admin non localisé

    public function testAucuneRouteDAdminNEstLocalisee(): void
    {
        $routes = self::getContainer()->get('router')->getRouteCollection();
        $chemins = [];
        foreach ($routes as $nom => $route) {
            if (str_contains($route->getPath(), '/admin')) {
                $chemins[$nom] = $route->getPath();
            }
        }

        self::assertNotEmpty($chemins, 'Le back-office doit avoir des routes.');
        foreach ($chemins as $nom => $chemin) {
            self::assertStringStartsWith('/admin', $chemin, "La route $nom ne doit pas être préfixée par une langue.");
        }
        self::assertSame('/admin/commande/{id}/transition/{transition}', $this->cheminDeLaTransitionAdmin($routes));
        self::assertNull($routes->get('admin_order_apply_transition.en'));
        self::assertNull($routes->get('admin_order_apply_transition.es'));
    }

    private function cheminDeLaTransitionAdmin(\Symfony\Component\Routing\RouteCollection $routes): string
    {
        $route = $routes->get('admin_order_apply_transition');
        self::assertNotNull($route, 'La route admin_order_apply_transition doit exister sans suffixe de langue.');

        return $route->getPath();
    }

    // 2. Inscription et déjà connecté

    #[DataProvider('langues')]
    public function testInscriptionReussieRedirigeDansLaLangue(string $langue): void
    {
        $client = $this->creerClient();
        $client->request('GET', "/$langue/inscription");
        self::assertResponseIsSuccessful();
        $client->submitForm(['en' => 'Sign up', 'es' => 'Registrarse'][$langue], [
            'registration_form[firstName]' => 'Ada',
            'registration_form[lastName]' => 'Lovelace',
            'registration_form[email]' => "ada-$langue@example.test",
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration_form[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);

        self::assertResponseRedirects("/$langue/");
    }

    #[DataProvider('langues')]
    public function testInscriptionEtConnexionDejaConnecteRedirigentDansLaLangue(string $langue): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', "/$langue/connexion");
        self::assertResponseRedirects("/$langue/");

        $client->request('GET', "/$langue/inscription");
        self::assertResponseRedirects("/$langue/");
    }

    // 9. Erreur de connexion

    #[DataProvider('langues')]
    public function testMauvaisMotDePasseRedirigeVersLaConnexionDeLaMemeLangue(string $langue): void
    {
        $client = $this->creerClient();
        $utilisateur = UserFactory::createOne();

        $client->request('GET', "/$langue/connexion");
        $client->submitForm(['en' => 'Log in', 'es' => 'Iniciar sesión'][$langue], ['_username' => $utilisateur->getEmail(), '_password' => 'mauvais-mot-de-passe']);
        self::assertResponseRedirects("/$langue/connexion");

        $crawler = $client->followRedirect();
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));
        self::assertSelectorExists('#erreur-connexion', 'Le message d\'erreur doit être affiché.');
        self::assertSame($langue, $client->getRequest()->getLocale());
    }

    // 3. Composants Live

    #[DataProvider('langues')]
    public function testLesComposantsLiveSontRendusAvecLaLocaleDeLaPage(string $langue): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano]);

        $crawler = $client->request('GET', $this->urlFiche($produit, "/$langue"));

        self::assertResponseIsSuccessful();
        foreach (['CartCounter', 'AddToCartButton'] as $composant) {
            self::assertSame(
                "/$langue/_components/$composant",
                $crawler->filter(sprintf('[data-live-name-value="%s"]', $composant))->first()->attr('data-live-url-value'),
            );
        }
        self::assertSame("/$langue/panier", $crawler->filter('.cart-link')->first()->attr('href'));

        $crawler = $client->request('GET', "/$langue/panier");
        self::assertSame("/$langue/instruments", $crawler->filter('.empty a')->attr('href'));
    }

    #[DataProvider('langues')]
    public function testUneActionLiveConserveLaLocale(string $langue): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5]);

        $page = $client->request('GET', $this->urlFiche($produit, "/$langue"));
        $this->actionLive($client, $page, 'AddToCartButton', 'add');
        self::assertResponseIsSuccessful();
        self::assertSame($langue, $client->getRequest()->getLocale());

        $panier = $client->request('GET', "/$langue/panier");
        $this->actionLive($client, $panier, 'CartLive', 'clear');
        self::assertResponseIsSuccessful();
        self::assertSame($langue, $client->getRequest()->getLocale());
        self::assertStringContainsString("href=\"/$langue/instruments\"", (string) $client->getResponse()->getContent(), 'Le re-rendu garde les liens de la langue.');
    }

    // 4. Panier conservé au changement de langue

    #[DataProvider('langues')]
    public function testLePanierEstConserveAuChangementDeLangue(string $langue): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5, 'priceInCents' => 12050]);

        $page = $client->request('GET', $this->urlFiche($produit));
        $this->actionLive($client, $page, 'AddToCartButton', 'add');
        self::assertResponseIsSuccessful();

        $crawler = $client->request('GET', "/$langue/panier");

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.empty');
        self::assertStringContainsString($produit->getName(), $crawler->filter('main')->text());
        self::assertSame('1', trim($crawler->filter('.cart-count')->first()->text()));
    }

    // 5 et 6. Sélecteur

    public function testLeSelecteurDeLaFicheProduitConserveIdentifiantSlugEtRequete(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano]);
        $chemin = sprintf('/produit/%s/%s', $produit->getId()->toRfc4122(), $produit->getSlug());

        $crawler = $client->request('GET', '/en'.$chemin);
        $liens = $crawler->filter('nav.language-switcher')->first()->filter('a');
        self::assertSame($chemin, $liens->eq(0)->attr('href'));
        self::assertSame('/en'.$chemin, $liens->eq(1)->attr('href'));
        self::assertSame('/es'.$chemin, $liens->eq(2)->attr('href'));

        $crawler = $client->request('GET', '/es'.$chemin.'?ref=newsletter&page=2');
        $liens = $crawler->filter('nav.language-switcher')->first()->filter('a');
        self::assertSame($chemin.'?ref=newsletter&page=2', $liens->eq(0)->attr('href'));
        self::assertSame('/en'.$chemin.'?ref=newsletter&page=2', $liens->eq(1)->attr('href'));
        self::assertSame('http://localhost/en'.$chemin.'?ref=newsletter&page=2', $crawler->filter('link[hreflang=en]')->attr('href'));
    }

    public function testUnSlugErroneRedirigeDansLaMemeLangue(): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano]);

        $client->request('GET', sprintf('/en/produit/%s/mauvais-slug', $produit->getId()->toRfc4122()));

        self::assertResponseStatusCodeSame(301);
        self::assertResponseRedirects($this->urlFiche($produit, '/en'), 301);
    }

    public function testLeSelecteurRepliVersLAccueilSurUneReponse422SansCanonicalNiHreflang(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/en/inscription');
        $crawler = $client->submitForm('Sign up', [
            'registration_form[firstName]' => 'Ada',
            'registration_form[lastName]' => 'Lovelace',
            'registration_form[email]' => 'ada@example.test',
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration_form[plainPassword][second]' => 'autre-mot-de-passe',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('en', $crawler->filter('html')->attr('lang'));
        $liens = $crawler->filter('nav.language-switcher')->first()->filter('a');
        self::assertSame('/', $liens->eq(0)->attr('href'));
        self::assertSame('/en/', $liens->eq(1)->attr('href'));
        self::assertSame('/es/', $liens->eq(2)->attr('href'));
        self::assertCount(0, $crawler->filter('link[rel=canonical]'), 'Pas de canonical sur la réponse d\'un POST.');
        self::assertCount(0, $crawler->filter('link[rel=alternate]'), 'Pas d\'hreflang sur la réponse d\'un POST.');
    }

    // 7. Paiement factice en /en

    private function cliquerEn(KernelBrowser $client, Order $order, string $bouton): void
    {
        $client->request('GET', '/en/commande/'.$order->getId()->toRfc4122().'/paiement-factice');
        self::assertResponseIsSuccessful();
        $client->submit($client->getCrawler()->selectButton($bouton)->form());
    }

    public function testPaiementFacticeSuccesEnAnglais(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $order = $this->commandeDe($user);

        $this->cliquerEn($client, $order, 'Simulate success');

        self::assertResponseRedirects('/en/compte/commandes/'.$order->getId()->toRfc4122());
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame(OrderStatus::Paid, $this->recharger($order)->getStatus());
    }

    public function testPaiementFacticeEchecEnAnglais(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $order = $this->commandeDe($user);

        $this->cliquerEn($client, $order, 'Simulate failure / insufficient funds');

        self::assertResponseRedirects('/en/commande/'.$order->getId()->toRfc4122().'/paiement-factice');
        $client->followRedirect();
        self::assertSelectorExists('.flash-error');
        self::assertSame(OrderStatus::PendingPayment, $this->recharger($order)->getStatus());
    }

    public function testPaiementFacticeAbandonEnAnglais(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $order = $this->commandeDe($user);

        $this->cliquerEn($client, $order, 'Simulate abandonment');

        self::assertResponseRedirects('/en/compte/commandes/'.$order->getId()->toRfc4122());
        self::assertSame(OrderStatus::Cancelled, $this->recharger($order)->getStatus());
    }

    private function recharger(Order $order): Order
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $order->getId());
    }

    // 8. Commande : propriétaire seul

    #[DataProvider('langues')]
    public function testLaCommandeNEstVisibleQuePourSonProprietaire(string $langue): void
    {
        $client = self::createClient();
        $proprietaire = UserFactory::createOne();
        $order = $this->commandeDe($proprietaire);
        $url = "/$langue/compte/commandes/".$order->getId()->toRfc4122();

        $client->loginUser($proprietaire);
        $crawler = $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
    }

    public function testListeDesCommandesEnEspagnolAfficheLaCommandeDuClient(): void
    {
        $client = self::createClient();
        $proprietaire = UserFactory::createOne();
        $order = $this->commandeDe($proprietaire);
        $client->loginUser($proprietaire);

        $client->request('GET', '/es/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(sprintf('a[href="/es/compte/commandes/%s"]', $order->getId()->toRfc4122()));
    }
}
