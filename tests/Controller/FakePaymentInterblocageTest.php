<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\ShippingAddress;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit 10 B3, côté contrôleur : un interblocage au paiement redirige vers la page de paiement avec un message. */
final class FakePaymentInterblocageTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    public function testInterblocageAuPaiementAfficheUnFlashDErreurEtRedirigeVersLaPageDePaiement(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $order = new Order($user, new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        $order->addItem(OrderItem::fromProduct($order, $this->produitDeTest(5), 2));
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($order);
        $em->flush();

        // Interblocage réel au cœur de la transaction de paiement : levé pendant la transition « pay »
        // (le middleware doctrine_transaction annule la transaction, comme le ferait la base).
        $client->disableReboot();
        self::getContainer()->get('event_dispatcher')->addListener('workflow.order_process.transition.pay', static function (): void {
            $pilote = new class('Deadlock found when trying to get lock', null, 1213) extends \Exception implements DriverException {
                public function __construct(string $message, private readonly ?string $sqlState, int $code)
                {
                    parent::__construct($message, $code);
                }

                public function getSQLState(): ?string
                {
                    return $this->sqlState;
                }
            };

            throw new DeadlockException($pilote, null);
        });

        $url = '/commande/'.$order->getId()->toRfc4122().'/paiement-factice';
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $client->submit($client->getCrawler()->selectButton('Simuler succès')->form());

        self::assertResponseRedirects($url, null, 'Un interblocage ne doit pas provoquer de 500 : retour à la page de paiement.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'réessayez');
        self::assertSelectorTextContains('.flash-error', 'Rien n\'a été débité');

        $connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertSame(OrderStatus::PendingPayment->value, $connexion->fetchOne('SELECT status FROM customer_order'), 'La commande doit rester à payer.');
        self::assertSame(5, (int) $connexion->fetchOne('SELECT stock FROM product'), 'Le stock ne doit pas changer.');
    }

    public function testInterblocageALAbandonAfficheUnFlashDedieEtLaCommandeResteAPayer(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $order = new Order($user, new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        $order->addItem(OrderItem::fromProduct($order, $this->produitDeTest(5), 2));
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($order);
        $em->flush();

        $client->disableReboot();
        self::getContainer()->get('event_dispatcher')->addListener('workflow.order_process.transition.cancel', static function (): void {
            $pilote = new class('Deadlock found when trying to get lock', null, 1213) extends \Exception implements DriverException {
                public function __construct(string $message, private readonly ?string $sqlState, int $code)
                {
                    parent::__construct($message, $code);
                }

                public function getSQLState(): ?string
                {
                    return $this->sqlState;
                }
            };

            throw new DeadlockException($pilote, null);
        });

        $url = '/commande/'.$order->getId()->toRfc4122().'/paiement-factice';
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $client->submit($client->getCrawler()->selectButton('Simuler abandon')->form());

        self::assertResponseRedirects($url, null, 'Un interblocage à l\'abandon ne doit pas provoquer de 500 : retour à la page de paiement.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'L\'abandon n\'a pas pu être enregistré, réessayez. Rien n\'a été débité.');

        $connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertSame(OrderStatus::PendingPayment->value, $connexion->fetchOne('SELECT status FROM customer_order'), 'La commande doit rester à payer.');
    }
}
