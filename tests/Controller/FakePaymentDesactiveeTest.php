<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentRedirect;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit H1 : la page factice n'existe que si elle est activée et si la passerelle active est la fausse. */
final class FakePaymentDesactiveeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    private string $valeurInitiale = '1';

    protected function tearDown(): void
    {
        $_SERVER['FAKE_PAYMENT_ENABLED'] = $_ENV['FAKE_PAYMENT_ENABLED'] = $this->valeurInitiale;
        parent::tearDown();
    }

    private function verifier404(): void
    {
        $client = self::getClient();
        $order = $this->commandeEnAttente([[$this->produitDeTest(), 1]]);
        $client->loginUser($order->getCustomer());
        $url = '/commande/'.$order->getId()->toRfc4122().'/paiement-factice';

        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);

        $client->request('POST', $url, ['outcome' => 'success', '_token' => 'peu importe']);
        self::assertResponseStatusCodeSame(404);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        self::assertSame(OrderStatus::PendingPayment, $em->find(Order::class, $order->getId())->getStatus());
    }

    public function testParametreDesactiveRenvoie404(): void
    {
        $this->valeurInitiale = (string) ($_SERVER['FAKE_PAYMENT_ENABLED'] ?? '1');
        $_SERVER['FAKE_PAYMENT_ENABLED'] = $_ENV['FAKE_PAYMENT_ENABLED'] = '0';
        self::createClient();

        $this->verifier404();
    }

    public function testAutrePasserelleActiveRenvoie404(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(PaymentGatewayInterface::class, new class implements PaymentGatewayInterface {
            public function getName(): string
            {
                return 'stripe';
            }

            public function start(Order $order): PaymentRedirect
            {
                return new PaymentRedirect('https://exemple.test/paiement');
            }
        });

        $this->verifier404();
    }
}
