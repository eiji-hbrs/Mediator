<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Exception\OrderTransitionException;
use App\Factory\UserFactory;
use App\Message\PayOrder;
use App\Message\RefundOrder;
use App\Message\ShipOrder;
use App\Service\OrderAdminTransitioner;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Transitions de commande du back-office : expédier, annuler, rembourser (POST + CSRF, via le workflow). */
final class OrderTransitionTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportAdminTrait;
    use SupportCommandeTrait;

    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();

        return $client;
    }

    private function urlTransition(Order $commande, string $transition): string
    {
        return self::getContainer()->get('router')->generate('admin_order_apply_transition', [
            'id' => $commande->getId()->toRfc4122(),
            'transition' => $transition,
        ]);
    }

    private function urlDetail(Order $commande): string
    {
        return $this->urlAdmin('order', 'detail', $commande->getId()->toRfc4122());
    }

    private function commandeEnAttenteSimple(): Order
    {
        return $this->commandeEnAttente([[$this->produitDeTest(), 1]]);
    }

    /** Commande payée par le vrai chemin (PayOrder) : stock décrémenté par le subscriber. */
    private function commandePayee(int $stock = 5, int $quantite = 2): Order
    {
        $commande = $this->commandeEnAttente([[$this->produitDeTest($stock), $quantite]]);
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new PayOrder($commande->getId()->toRfc4122(), 'fake', 'PAY-TEST'));
        self::getContainer()->get(EntityManagerInterface::class)->refresh($commande);

        return $commande;
    }

    private function commandeExpediee(): Order
    {
        $commande = $this->commandePayee();
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new ShipOrder($commande->getId()->toRfc4122()));
        self::getContainer()->get(EntityManagerInterface::class)->refresh($commande);

        return $commande;
    }

    private function statut(Order $commande): OrderStatus
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $commande->getId())->getStatus();
    }

    /**
     * Jeton CSRF et version lus dans le formulaire de la page détail (cas nominal d'un administrateur).
     *
     * @return array{_token: string, version: string}
     */
    private function jetonDepuisDetail(KernelBrowser $client, Order $commande, string $transition): array
    {
        $crawler = $client->request('GET', $this->urlDetail($commande));
        $champ = $crawler->filter(sprintf('form[action="%s"] input[name="_token"]', $this->urlTransition($commande, $transition)));
        self::assertCount(1, $champ, 'Le bouton de la transition doit être affiché.');

        $version = $crawler->filter(sprintf('form[action="%s"] input[name="version"]', $this->urlTransition($commande, $transition)));
        self::assertCount(1, $version, 'La version attendue doit figurer dans le formulaire.');

        return ['_token' => (string) $champ->attr('value'), 'version' => (string) $version->attr('value')];
    }

    /** @return iterable<string, array{0: string, 1: string, 2: OrderStatus}> */
    public static function transitions(): iterable
    {
        yield 'expédier' => ['ship', 'commandePayee', OrderStatus::Shipped];
        yield 'annuler' => ['cancel', 'commandeEnAttenteSimple', OrderStatus::Cancelled];
        yield 'rembourser (payée)' => ['refund', 'commandePayee', OrderStatus::Refunded];
        yield 'rembourser (expédiée)' => ['refund', 'commandeExpediee', OrderStatus::Refunded];
    }

    #[DataProvider('transitions')]
    public function testSuccesDepuisLeBonStatut(string $transition, string $fabrique, OrderStatus $attendu): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->$fabrique();
        $jeton = $this->jetonDepuisDetail($client, $commande, $transition);

        $client->request('POST', $this->urlTransition($commande, $transition), $jeton);

        self::assertResponseRedirects($this->urlDetail($commande));
        $client->followRedirect();
        self::assertSelectorTextContains('body', $commande->getReference());
        self::assertSelectorExists('.alert-success, [class*="success"]');
        self::assertSame($attendu, $this->statut($commande));
    }
    /**
     * Statut changé entre l'affichage du bouton et le clic : le jeton est valide, la transition ne l'est plus.
     *
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function statutChangeEntreTemps(): iterable
    {
        yield 'expédier une commande remboursée entre-temps' => ['ship', 'commandePayee', RefundOrder::class];
        yield 'annuler une commande payée entre-temps' => ['cancel', 'commandeEnAttenteSimple', PayOrder::class];
        yield 'rembourser une commande déjà remboursée' => ['refund', 'commandePayee', RefundOrder::class];
        yield 'expédier une commande déjà expédiée' => ['ship', 'commandePayee', ShipOrder::class];
    }

    /** @param class-string $messageConcurrent */
    #[DataProvider('statutChangeEntreTemps')]
    public function testRefusSiLeStatutAChangeEntreTemps(string $transition, string $fabrique, string $messageConcurrent): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->$fabrique();
        $jeton = $this->jetonDepuisDetail($client, $commande, $transition);

        $id = $commande->getId()->toRfc4122();
        self::getContainer()->get(MessageBusInterface::class)->dispatch(
            PayOrder::class === $messageConcurrent ? new PayOrder($id, 'fake', 'PAY-TEST') : new $messageConcurrent($id),
        );
        $apres = $this->statut($commande);

        $client->request('POST', $this->urlTransition($commande, $transition), $jeton);

        self::assertResponseRedirects($this->urlDetail($commande));
        $client->followRedirect();
        self::assertSelectorExists('.alert-danger, [class*="danger"]');
        // La page était périmée : la version (incrémentée par la transition concurrente) ne correspond plus.
        self::assertSelectorTextContains('body', 'modifiée entre-temps');
        self::assertSame($apres, $this->statut($commande));
    }

    #[DataProvider('transitions')]
    public function testCsrfInvalideRefuse(string $transition, string $fabrique, OrderStatus $attendu): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->$fabrique();
        $avant = $commande->getStatus();

        $client->request('POST', $this->urlTransition($commande, $transition), ['_token' => 'invalide']);
        self::assertResponseRedirects($this->urlDetail($commande));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Jeton de sécurité invalide');

        // Sans jeton du tout.
        $client->request('POST', $this->urlTransition($commande, $transition));
        self::assertResponseRedirects($this->urlDetail($commande));

        self::assertSame($avant, $this->statut($commande));
    }

    public function testJetonDUneAutreTransitionRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee();
        $jetonExpedier = $this->jetonDepuisDetail($client, $commande, 'ship');

        $client->request('POST', $this->urlTransition($commande, 'refund'), $jetonExpedier);

        self::assertSame(OrderStatus::Paid, $this->statut($commande));
    }

    public function testGetNeModifieRien(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee();

        foreach (['ship', 'cancel', 'refund'] as $transition) {
            $client->request('GET', $this->urlTransition($commande, $transition));
            self::assertResponseStatusCodeSame(405);
        }

        self::assertSame(OrderStatus::Paid, $this->statut($commande));
    }

    public function testRoleUserInterdit(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());
        $commande = $this->commandePayee();

        $client->request('POST', $this->urlTransition($commande, 'refund'), ['_token' => 'x']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::Paid, $this->statut($commande));
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $client = $this->creerClient();
        $commande = $this->commandePayee();

        $client->request('POST', $this->urlTransition($commande, 'refund'), ['_token' => 'x']);

        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Paid, $this->statut($commande));
    }

    public function testRemboursementNeRemetPasEnStock(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee(5, 2);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $idProduit = $commande->getItems()->first()->getProduct()->getId();
        $em->clear();
        self::assertSame(3, $em->find(Product::class, $idProduit)->getStock());
        $jeton = $this->jetonDepuisDetail($client, $commande, 'refund');

        $client->request('POST', $this->urlTransition($commande, 'refund'), $jeton);

        self::assertSame(OrderStatus::Refunded, $this->statut($commande));
        $em->clear();
        self::assertSame(3, $em->find(Product::class, $idProduit)->getStock());
    }

    /** @return iterable<string, array{0: string, 1: list<string>}> */
    public static function boutonsVisibles(): iterable
    {
        yield 'en attente' => ['commandeEnAttenteSimple', ['cancel']];
        yield 'payée' => ['commandePayee', ['ship', 'refund']];
        yield 'expédiée' => ['commandeExpediee', ['refund']];
    }

    /** @param list<string> $attendus */
    #[DataProvider('boutonsVisibles')]
    public function testBoutonsVisiblesSeulementSiTransitionPossible(string $fabrique, array $attendus): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->$fabrique();

        $crawler = $client->request('GET', $this->urlDetail($commande));

        foreach (['ship', 'cancel', 'refund'] as $transition) {
            $attendu = \in_array($transition, $attendus, true) ? 1 : 0;
            self::assertCount($attendu, $crawler->filter(sprintf('form[method="post"][action="%s"]', $this->urlTransition($commande, $transition))), $transition);
        }
    }

    public function testAucuneActionSurUneCommandeTerminee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee();
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new RefundOrder($commande->getId()->toRfc4122()));

        $crawler = $client->request('GET', $this->urlDetail($commande));

        self::assertCount(0, $crawler->filter('form[action*="/transition/"]'));
    }

    public function testConflitDeVersionDonneUneExceptionMetierSansErreur500(): void
    {
        self::bootKernel();
        $commande = $this->commandePayee();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $chargee = $em->find(Order::class, $commande->getId());
        // Modification concurrente : la version en base avance après le chargement par l'administrateur.
        $em->getConnection()->executeStatement('UPDATE customer_order SET version = version + 1 WHERE id = ?', [$commande->getId()->toBinary()]);

        $this->expectException(OrderTransitionException::class);
        $this->expectExceptionMessage('modifiée entre-temps');
        self::getContainer()->get(OrderAdminTransitioner::class)->appliquer($chargee, 'ship', $chargee->getVersion());
    }
}
