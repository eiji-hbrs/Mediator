<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\ShippingAddress;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Message\SendOrderConfirmation;
use App\MessageHandler\SendOrderConfirmationHandler;
use App\Repository\OrderRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Langue de la commande (ADR 0005 D10) et email de confirmation rendu dans cette langue par le worker (D11). */
final class LangueCommandeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    /** @return iterable<string, array{string, string}> préfixe d'URL, langue attendue */
    public static function parcours(): iterable
    {
        yield 'fr' => ['', 'fr'];
        yield 'en' => ['/en', 'en'];
        yield 'es' => ['/es', 'es'];
    }

    #[DataProvider('parcours')]
    public function testLaCommandeEstFigeeDansLaLangueDeLaRequete(string $prefixe, string $langue): void
    {
        $client = self::createClient();
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'priceInCents' => 20000, 'stock' => 5]);
        $client->loginUser(UserFactory::createOne());

        // Le panier de session est écrit sans passer par l'interface (comme CheckoutControllerTest).
        $client->request('GET', $prefixe.'/panier');
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($client->getCookieJar()->get('MOCKSESSID')->getValue());
        $session->start();
        $session->set('cart', [$produit->getId()->toRfc4122() => 1]);
        $session->save();

        $page = $client->request('GET', $prefixe.'/commande');
        $formulaire = $page->filter('form[name="checkout_form"] button[type="submit"]')->form([
            'checkout_form[fullName]' => 'Ada Lovelace',
            'checkout_form[street]' => '1 rue des Luths',
            'checkout_form[postalCode]' => '75001',
            'checkout_form[city]' => 'Paris',
            'checkout_form[countryCode]' => 'FR',
        ]);
        $client->submit($formulaire);

        $commandes = self::getContainer()->get(OrderRepository::class)->findAll();
        self::assertCount(1, $commandes);
        self::assertSame($langue, $commandes[0]->getLocale());
    }

    public function testLaLangueParDefautEstLeFrancais(): void
    {
        $order = new Order(UserFactory::createOne(), new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);

        self::assertSame('fr', $order->getLocale());
    }

    public function testUneLangueInvalideEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Order(UserFactory::createOne(), new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990, '../en');
    }

    public function testLaColonneNAPasDeDefautEnBase(): void
    {
        self::bootKernel();
        $colonne = self::getContainer()->get(Connection::class)
            ->fetchAssociative("SELECT COLUMN_DEFAULT, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_order' AND COLUMN_NAME = 'locale'");

        self::assertIsArray($colonne);
        self::assertSame('NO', $colonne['IS_NULLABLE']);
        self::assertNull($colonne['COLUMN_DEFAULT']);
    }

    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function emails(): iterable
    {
        $nbsp = "\u{00A0}";
        yield 'en' => ['en', 'Confirmation of your order', 'Thank you for your order, Ada Lovelace', '€1,234.50', 'United States'];
        yield 'es' => ['es', 'Confirmación de su pedido', 'Gracias por su pedido, Ada Lovelace', '1.234,50'.$nbsp.'€', 'Estados Unidos'];
    }

    #[DataProvider('emails')]
    public function testLEmailDeConfirmationEstRenduDansLaLangueDeLaCommande(string $langue, string $objet, string $texte, string $prix, string $pays): void
    {
        self::bootKernel();
        $produit = $this->produitDeTest(5, ['name' => 'Harpe Mélusine', 'brand' => 'Camac', 'priceInCents' => 123450]);
        $order = new Order(UserFactory::createOne(), new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'US'), 990, $langue);
        $order->addItem(\App\Entity\OrderItem::fromProduct($order, $produit, 1));
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');
        $em = self::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $em->persist($order);
        $em->flush();

        // Le processus de test est en français : seul le rendu sous la locale de la commande peut donner la bonne langue.
        self::assertSame('fr', self::getContainer()->get('translator')->getLocale());
        self::getContainer()->get(SendOrderConfirmationHandler::class)(new SendOrderConfirmation($order->getId()->toRfc4122()));

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'subject', $objet.' '.$order->getReference());
        $html = (string) $email->getHtmlBody();
        self::assertStringContainsString('<html lang="'.$langue.'">', $html);
        self::assertStringContainsString($texte, $html);
        self::assertStringContainsString($prix, $html, 'Le prix doit suivre le format de la langue.');
        self::assertStringContainsString($pays, $html);
        self::assertStringContainsString(
            'http://localhost/'.$langue.'/compte/commandes/'.$order->getId()->toRfc4122(),
            $html,
            'Le lien doit être absolu et localisé.',
        );
        self::assertStringNotContainsString('Confirmation de votre commande', $html);
        self::assertSame('fr', self::getContainer()->get('translator')->getLocale(), 'La locale du processus est restaurée.');
    }

    public function testUneCommandeEnFrancaisGardeUnEmailEnFrancais(): void
    {
        self::bootKernel();
        $order = $this->commandeEnAttente([[$this->produitDeTest(), 1]]);

        self::getContainer()->get(SendOrderConfirmationHandler::class)(new SendOrderConfirmation($order->getId()->toRfc4122()));

        $html = (string) self::getMailerMessage()->getHtmlBody();
        self::assertStringContainsString('<html lang="fr">', $html);
        self::assertStringContainsString('http://localhost/compte/commandes/'.$order->getId()->toRfc4122(), $html);
    }
}
