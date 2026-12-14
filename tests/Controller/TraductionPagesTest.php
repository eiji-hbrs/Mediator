<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Enum\ContactSubject;
use App\Enum\InstrumentFamily;
use App\Enum\InstrumentGroup;
use App\Enum\InstrumentType;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Service\SupportCommandeTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Pages clés en /en et /es (ADR 0005, lot 3) : textes dans la langue, `<html lang>`, messages de validation,
 * libellés d'enums, partiel légal de la langue. Les chaînes attendues viennent de `translations/*.{en,es}.yaml`.
 */
final class TraductionPagesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    private const MOT_DE_PASSE = 'un-mot-de-passe-solide';

    /**
     * Une ou deux chaînes par page et par langue.
     *
     * @var array<string, array<string, array<string, string>>>
     */
    private const ATTENDUS = [
        'en' => [
            'accueil' => ['h1' => 'a shop for plucked string instruments', 'citation' => 'The beautiful thing about learning is nobody can take it away from you.'],
            'catalogue' => ['h1' => 'All our instruments', 'filtre' => 'All families'],
            'panier' => ['vide' => 'Your cart is empty.', 'titre' => 'Your cart'],
            'connexion' => ['bouton' => 'Log in', 'oubli' => 'Forgot your password?'],
            'inscription' => ['bouton' => 'Sign up', 'erreur' => 'The two passwords do not match.'],
            'checkout' => ['h1' => 'Confirm my order', 'erreur' => "Please enter the recipient's name."],
            'paiement' => ['h1' => 'Secure payment', 'bouton' => 'Simulate success'],
            'compte' => ['info' => 'My details', 'commandes' => 'Follow the progress of your orders'],
        ],
        'es' => [
            'accueil' => ['h1' => 'tienda de instrumentos de cuerda pulsada', 'citation' => 'Lo maravilloso de aprender es que nadie te lo puede quitar.'],
            'catalogue' => ['h1' => 'Todos nuestros instrumentos', 'filtre' => 'Todas las familias'],
            'panier' => ['vide' => 'Su cesta está vacía.', 'titre' => 'Su cesta'],
            'connexion' => ['bouton' => 'Iniciar sesión', 'oubli' => '¿Ha olvidado su contraseña?'],
            'inscription' => ['bouton' => 'Registrarse', 'erreur' => 'Las dos contraseñas no coinciden.'],
            'checkout' => ['h1' => 'Confirmar mi pedido', 'erreur' => 'Introduzca el nombre del destinatario.'],
            'paiement' => ['h1' => 'Pago seguro', 'bouton' => 'Simular éxito'],
            'compte' => ['info' => 'Mis datos', 'commandes' => 'Consulte el estado de sus pedidos'],
        ],
    ];

    /** @return iterable<string, array{string}> */
    public static function langues(): iterable
    {
        yield 'en' => ['en'];
        yield 'es' => ['es'];
    }

    private function clientVierge(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        self::getContainer()->get('cache.registration_limiter')->clear();

        return $client;
    }

    #[DataProvider('langues')]
    public function testAccueilEtCatalogueDansLaLangue(string $langue): void
    {
        $client = self::createClient();
        $a = self::ATTENDUS[$langue];

        $crawler = $client->request('GET', "/$langue/");
        self::assertResponseIsSuccessful();
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));
        self::assertStringContainsString($a['accueil']['h1'], $crawler->filter('h1')->text());
        self::assertStringContainsString($a['accueil']['citation'], $crawler->filter('main')->text());

        $crawler = $client->request('GET', "/$langue/instruments");
        self::assertResponseIsSuccessful();
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));
        self::assertStringContainsString($a['catalogue']['h1'], $crawler->filter('h1')->text());
        self::assertStringContainsString($a['catalogue']['filtre'], $crawler->filter('main')->text());
    }

    #[DataProvider('langues')]
    public function testFicheProduitDansLaLangue(string $langue): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5]);

        $crawler = $client->request('GET', sprintf('/%s/produit/%s/%s', $langue, $produit->getId()->toRfc4122(), $produit->getSlug()));

        self::assertResponseIsSuccessful();
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));
        $texte = $crawler->filter('main')->text();
        self::assertStringContainsString('en' === $langue ? 'Delivery and payment' : 'Entrega y pago', $texte);
        self::assertStringContainsString('en' === $langue ? 'Soprano ukulele' : 'Ukelele soprano', $texte, 'Libellé du sous-type traduit.');
        self::assertStringNotContainsString('Livraison et paiement', $texte);
    }

    #[DataProvider('langues')]
    public function testPanierVideConnexionEtInscriptionDansLaLangue(string $langue): void
    {
        $client = $this->clientVierge();
        $a = self::ATTENDUS[$langue];

        $crawler = $client->request('GET', "/$langue/panier");
        self::assertStringContainsString($a['panier']['vide'], $crawler->filter('main')->text());
        self::assertStringContainsString($a['panier']['titre'], $crawler->filter('h1')->text());

        $crawler = $client->request('GET', "/$langue/connexion");
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));
        self::assertSelectorExists(sprintf('button:contains("%s")', $a['connexion']['bouton']));
        self::assertStringContainsString($a['connexion']['oubli'], $crawler->filter('main')->text());

        // Inscription avec une erreur de validation (mots de passe différents) : message dans la langue.
        $client->request('GET', "/$langue/inscription");
        $crawler = $client->submitForm($a['inscription']['bouton'], [
            'registration_form[firstName]' => 'Ada',
            'registration_form[lastName]' => 'Lovelace',
            'registration_form[email]' => "ada-$langue@example.test",
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration_form[plainPassword][second]' => 'autre-mot-de-passe',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));
        self::assertStringContainsString($a['inscription']['erreur'], $crawler->filter('main')->text());
    }

    #[DataProvider('langues')]
    public function testCheckoutDansLaLangueAvecErreurDeValidation(string $langue): void
    {
        $client = $this->clientVierge();
        $a = self::ATTENDUS[$langue];
        $client->loginUser(UserFactory::createOne());
        $produit = $this->produitDeTest();

        // loginUser() a créé la session : on y écrit le panier sans passer par l'interface.
        $client->request('GET', "/$langue/panier");
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($client->getCookieJar()->get('MOCKSESSID')->getValue());
        $session->start();
        $session->set('cart', [$produit->getId()->toRfc4122() => 1]);
        $session->save();

        $crawler = $client->request('GET', "/$langue/commande");
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($a['checkout']['h1'], $crawler->filter('h1')->text());

        $crawler = $client->submitForm('en' === $langue ? 'Place the order' : 'Confirmar el pedido', [
            'checkout_form[fullName]' => '',
            'checkout_form[street]' => '1 rue des Luths',
            'checkout_form[postalCode]' => '75001',
            'checkout_form[city]' => 'Paris',
            'checkout_form[countryCode]' => 'FR',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($a['checkout']['erreur'], $crawler->filter('main')->text());
    }

    #[DataProvider('langues')]
    public function testPaiementFacticeEtCompteDansLaLangue(string $langue): void
    {
        $client = self::createClient();
        $a = self::ATTENDUS[$langue];
        $order = $this->commandeEnAttente([[$this->produitDeTest(), 1]]);
        $client->loginUser($order->getCustomer());

        $crawler = $client->request('GET', sprintf('/%s/commande/%s/paiement-factice', $langue, $order->getId()->toRfc4122()));
        self::assertResponseIsSuccessful();
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));
        self::assertStringContainsString($a['paiement']['h1'], $crawler->filter('h1')->text());
        self::assertSelectorExists(sprintf('button:contains("%s")', $a['paiement']['bouton']));

        $crawler = $client->request('GET', "/$langue/compte");
        self::assertResponseIsSuccessful();
        $texte = $crawler->filter('main')->text();
        self::assertStringContainsString($a['compte']['info'], $texte);
        self::assertStringContainsString($a['compte']['commandes'], $texte);
        $crawler = $client->request('GET', "/$langue/compte/commandes");
        self::assertResponseIsSuccessful();
        $texte = $crawler->filter('main')->text();
        // Le statut de la commande est affiché avec le libellé de la langue.
        self::assertStringContainsString('en' === $langue ? 'Awaiting payment' : 'Pendiente de pago', $texte);
    }

    #[DataProvider('langues')]
    public function testLePartielLegalDeLaLangueEstUtilise(string $langue): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', "/$langue/");

        self::assertResponseIsSuccessful();
        $titres = $crawler->filter('dialog h2')->each(static fn ($n): string => trim($n->text()));
        $attendus = 'en' === $langue
            ? ['Legal notice (demo)', 'Terms of sale (demo)', 'Personal data (demo)']
            : ['Aviso legal (demo)', 'Condiciones de venta (demo)', 'Datos personales (demo)'];
        self::assertSame($attendus, $titres);
        $legal = $crawler->filter('dialog')->text();
        self::assertStringContainsString('en' === $langue ? 'educational project' : 'proyecto pedagógico', $legal);
        self::assertStringNotContainsString('projet pédagogique', $legal);
    }

    #[DataProvider('langues')]
    public function testLesLibellesDEnumsSontTraduits(string $langue): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $attendus = [
            'en' => [InstrumentType::HarpeCeltique->value => 'Celtic harp', OrderStatus::Shipped->value => 'Shipped', ContactSubject::ConseilLuth->value => 'Advice: lutes', InstrumentGroup::Guitare->value => 'Guitars', InstrumentFamily::Basse->value => 'Bass guitar'],
            'es' => [InstrumentType::HarpeCeltique->value => 'Arpa celta', OrderStatus::Shipped->value => 'Enviado', ContactSubject::ConseilLuth->value => 'Asesoramiento: laúdes', InstrumentGroup::Guitare->value => 'Guitarras', InstrumentFamily::Basse->value => 'Bajo eléctrico'],
        ][$langue];

        self::assertSame($attendus[InstrumentType::HarpeCeltique->value], InstrumentType::HarpeCeltique->trans($translator, $langue));
        self::assertSame($attendus[OrderStatus::Shipped->value], OrderStatus::Shipped->trans($translator, $langue));
        self::assertSame($attendus[ContactSubject::ConseilLuth->value], ContactSubject::ConseilLuth->trans($translator, $langue));
        self::assertSame($attendus[InstrumentGroup::Guitare->value], InstrumentGroup::Guitare->trans($translator, $langue));
        self::assertSame($attendus[InstrumentFamily::Basse->value], InstrumentFamily::Basse->trans($translator, $langue));
    }

    #[DataProvider('langues')]
    public function testLesPluriersSuiventLesReglesDeLaLangue(string $langue): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get(TranslatorInterface::class);

        $un = $translator->trans('catalog.count', ['count' => 1], 'messages', $langue);
        $deux = $translator->trans('catalog.count', ['count' => 2], 'messages', $langue);

        self::assertSame('en' === $langue ? '1 instrument' : '1 instrumento', $un);
        self::assertSame('en' === $langue ? '2 instruments' : '2 instrumentos', $deux);
    }
}
