<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\ShippingAddress;
use App\Entity\User;
use App\Enum\InstrumentType;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Service\SupportCommandeTrait;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Les trois scénarios de paiement factice (succès, échec, abandon) et leurs cas limites. */
final class FakePaymentControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    private function produit(int $stock = 5): Product
    {
        return ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => 20000,
            'stock' => $stock,
        ]);
    }

    /** @param list<array{0: Product, 1: int}> $lignes */
    private function commande(User $client, array $lignes): Order
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $order = new Order($client, new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        foreach ($lignes as [$produit, $quantite]) {
            $order->addItem(OrderItem::fromProduct($order, $produit, $quantite));
        }
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');
        $em->persist($order);
        $em->flush();

        return $order;
    }

    private function recharger(Order $order): Order
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $order->getId());
    }

    private function stock(Product $produit): int
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Product::class, $produit->getId())->getStock();
    }

    private function cliquer(KernelBrowser $client, Order $order, string $bouton): void
    {
        $client->request('GET', '/commande/'.$order->getId()->toRfc4122().'/paiement-factice');
        self::assertResponseIsSuccessful();
        $client->submit($client->getCrawler()->selectButton($bouton)->form());
    }

    public function testPageDePaiementAfficheLesTroisBoutons(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $order = $this->commande($user, [[$this->produit(), 1]]);

        $client->request('GET', '/commande/'.$order->getId()->toRfc4122().'/paiement-factice');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-total', '209,90');
        self::assertSelectorCount(3, 'button[name="outcome"]');
    }

    public function testSuccesPayeDecrementeLeStockEtEnvoieUnEmail(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $produit = $this->produit(5);
        $order = $this->commande($user, [[$produit, 2]]);

        $this->cliquer($client, $order, 'Simuler succès');

        self::assertResponseRedirects('/compte/commandes/'.$order->getId()->toRfc4122());
        self::assertSame(1, $this->messagesEnFile());
        self::assertEmailCount(0);
        $this->consommerFile();
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'to', $user->getEmail());
        self::assertEmailHeaderSame($email, 'subject', 'Confirmation de votre commande '.$order->getReference());
        self::assertEmailHtmlBodyContains($email, '409,90');

        $order = $this->recharger($order);
        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertNotNull($order->getPaidAt());
        self::assertSame('fake', $order->getPaymentProvider());
        self::assertStringStartsWith('FAKE-', (string) $order->getPaymentReference());
        self::assertSame(3, $this->stock($produit));

        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Paiement accepté');
    }

    public function testEchecLaisseLaCommandeEnAttenteSansToucherAuStock(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $produit = $this->produit(5);
        $order = $this->commande($user, [[$produit, 2]]);

        $this->cliquer($client, $order, 'Simuler échec / fonds insuffisants');

        self::assertResponseRedirects('/commande/'.$order->getId()->toRfc4122().'/paiement-factice');
        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::PendingPayment, $this->recharger($order)->getStatus());
        self::assertSame(5, $this->stock($produit));

        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'fonds insuffisants');
        // La commande peut être repayée.
        self::assertSelectorCount(3, 'button[name="outcome"]');
    }

    public function testAbandonAnnuleLaCommandeSansToucherAuStock(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $produit = $this->produit(5);
        $order = $this->commande($user, [[$produit, 2]]);

        $this->cliquer($client, $order, 'Simuler abandon');

        self::assertResponseRedirects('/compte/commandes/'.$order->getId()->toRfc4122());
        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::Cancelled, $this->recharger($order)->getStatus());
        self::assertSame(5, $this->stock($produit));
    }

    public function testRuptureDeStockAnnuleLaCommandeSansDecrementPartielNiEmail(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $premier = $this->produit(5);
        $second = $this->produit(5);
        $order = $this->commande($user, [[$premier, 2], [$second, 3]]);

        // Entre la commande et le paiement, un autre client a acheté des exemplaires du second produit.
        self::getContainer()->get(EntityManagerInterface::class)->createQuery('UPDATE App\Entity\Product p SET p.stock = 1 WHERE p.id = :id')
            ->setParameter('id', $second->getId(), UuidType::NAME)
            ->execute();

        $this->cliquer($client, $order, 'Simuler succès');

        self::assertResponseRedirects('/compte/commandes/'.$order->getId()->toRfc4122());
        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::Cancelled, $this->recharger($order)->getStatus());
        self::assertNull($this->recharger($order)->getPaidAt());
        self::assertSame(5, $this->stock($premier), 'Aucun décrément partiel.');
        self::assertSame(1, $this->stock($second));

        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'votre commande a été annulée, rien n\'a été débité');
    }

    public function testDoublePaiementNeDecrementeQuUneFois(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $produit = $this->produit(5);
        $order = $this->commande($user, [[$produit, 2]]);

        $this->cliquer($client, $order, 'Simuler succès');
        self::assertSame(1, $this->messagesEnFile());

        // Seconde requête (double clic, retour arrière) : la commande n'est plus payable.
        $client->request('GET', '/commande/'.$order->getId()->toRfc4122().'/paiement-factice');
        self::assertResponseRedirects('/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertSame(3, $this->stock($produit));
        self::assertSame(OrderStatus::Paid, $this->recharger($order)->getStatus());
    }

    public function testCommandeDUnAutreClientInterdite(): void
    {
        $client = self::createClient();
        $proprietaire = UserFactory::createOne();
        $order = $this->commande($proprietaire, [[$this->produit(), 1]]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/commande/'.$order->getId()->toRfc4122().'/paiement-factice');
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/commande/'.$order->getId()->toRfc4122().'/paiement-factice', ['outcome' => 'success']);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122().'/payer');
        self::assertResponseStatusCodeSame(403);

        self::assertSame(OrderStatus::PendingPayment, $this->recharger($order)->getStatus());
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $client = self::createClient();
        $order = $this->commande(UserFactory::createOne(), [[$this->produit(), 1]]);

        $client->request('GET', '/commande/'.$order->getId()->toRfc4122().'/paiement-factice');

        self::assertResponseRedirects('/connexion');
    }

    public function testCommandeDejaPayeeRedirigeVersLeDetail(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $order = $this->commande($user, [[$this->produit(), 1]]);
        self::getContainer()->get('state_machine.order_process')->apply($order, 'cancel');
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->request('GET', '/commande/'.$order->getId()->toRfc4122().'/paiement-factice');
        self::assertResponseRedirects('/compte/commandes/'.$order->getId()->toRfc4122());

        $client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122().'/payer');
        self::assertResponseRedirects('/compte/commandes/'.$order->getId()->toRfc4122());
    }

    public function testJetonCsrfAbsentOuInvalideRefuse(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $produit = $this->produit(5);
        $order = $this->commande($user, [[$produit, 1]]);
        $url = '/commande/'.$order->getId()->toRfc4122().'/paiement-factice';

        $client->request('POST', $url, ['outcome' => 'success']);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', $url, ['outcome' => 'success', '_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::PendingPayment, $this->recharger($order)->getStatus());
        self::assertSame(5, $this->stock($produit));
    }

    public function testActionInconnueRefusee(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $order = $this->commande($user, [[$this->produit(), 1]]);
        $client->request('GET', '/commande/'.$order->getId()->toRfc4122().'/paiement-factice');
        $token = $client->getCrawler()->filter('input[name="_token"]')->attr('value');

        $client->request('POST', '/commande/'.$order->getId()->toRfc4122().'/paiement-factice', ['outcome' => 'rembourser', '_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::PendingPayment, $this->recharger($order)->getStatus());
    }

    public function testBoutonPayerDuDetailMeneAPageDePaiement(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $order = $this->commande($user, [[$this->produit(), 1]]);

        $client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());
        self::assertSelectorTextContains('a.btn', 'Payer ma commande');

        $client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122().'/payer');
        self::assertResponseRedirects('/commande/'.$order->getId()->toRfc4122().'/paiement-factice');
    }
}
