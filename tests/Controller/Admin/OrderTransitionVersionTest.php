<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Message\PayOrder;
use App\Message\ShipOrder;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit 11 I1 : le formulaire de transition transporte la version de la commande vue par l'administrateur. */
final class OrderTransitionVersionTest extends WebTestCase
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

    private function commandePayee(): Order
    {
        $commande = $this->commandeEnAttente([[$this->produitDeTest(5), 1]]);
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new PayOrder($commande->getId()->toRfc4122(), 'fake', 'PAY-TEST'));
        self::getContainer()->get(EntityManagerInterface::class)->refresh($commande);

        return $commande;
    }

    private function statut(Order $commande): OrderStatus
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $commande->getId())->getStatus();
    }

    /** @return array{_token: string, version: string} */
    private function formulaire(KernelBrowser $client, Order $commande, string $transition): array
    {
        $crawler = $client->request('GET', $this->urlAdmin('order', 'detail', $commande->getId()->toRfc4122()));
        $form = sprintf('form[action="%s"]', $this->urlTransition($commande, $transition));

        return [
            '_token' => (string) $crawler->filter($form.' input[name="_token"]')->attr('value'),
            'version' => (string) $crawler->filter($form.' input[name="version"]')->attr('value'),
        ];
    }

    public function testLeFormulaireContientLaVersionCourante(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee();

        $corps = $this->formulaire($client, $commande, 'ship');

        self::assertSame((string) $commande->getVersion(), $corps['version']);
    }

    public function testVersionPerimeeRefuseeAvecUnMessageClairEtSansTransition(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee();
        $corps = $this->formulaire($client, $commande, 'refund');

        // Un autre administrateur expédie la commande entre-temps : la version avance, le statut aussi.
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new ShipOrder($commande->getId()->toRfc4122()));

        $client->request('POST', $this->urlTransition($commande, 'refund'), $corps);

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'modifiée entre-temps');
        self::assertSame(OrderStatus::Shipped, $this->statut($commande));
    }

    public function testVersionJusteAppliqueLaTransition(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee();
        $corps = $this->formulaire($client, $commande, 'ship');

        $client->request('POST', $this->urlTransition($commande, 'ship'), $corps);

        self::assertResponseRedirects();
        self::assertSame(OrderStatus::Shipped, $this->statut($commande));
    }

    /** @return iterable<string, array{0: array<string, string>}> */
    public static function versionsInvalides(): iterable
    {
        yield 'absente' => [[]];
        yield 'non numérique' => [['version' => 'abc']];
        yield 'vide' => [['version' => '']];
        yield 'zéro' => [['version' => '0']];
        yield 'négative' => [['version' => '-3']];
        yield 'décimale' => [['version' => '1.5']];
    }

    /** @param array<string, string> $surcharge */
    #[DataProvider('versionsInvalides')]
    public function testVersionAbsenteOuInvalideRefuseeSansTransition(array $surcharge): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee();
        $corps = $this->formulaire($client, $commande, 'ship');
        unset($corps['version']);

        $client->request('POST', $this->urlTransition($commande, 'ship'), $corps + $surcharge);

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Version de la commande manquante ou invalide');
        self::assertSame(OrderStatus::Paid, $this->statut($commande));
    }

    public function testVersionJusteMaisStatutIncompatibleDonneLeMessageDeStatut(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee();
        $corps = $this->formulaire($client, $commande, 'ship');
        $client->request('POST', $this->urlTransition($commande, 'ship'), $corps);

        // Seconde soumission avec la version désormais à jour : la transition n'est plus possible.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $versionCourante = $em->find(Order::class, $commande->getId())->getVersion();
        $client->request('POST', $this->urlTransition($commande, 'ship'), ['_token' => $corps['_token'], 'version' => (string) $versionCourante]);

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'ne peut pas subir cette action');
        self::assertSame(OrderStatus::Shipped, $this->statut($commande));
    }

    public function testRembourserAvecUneVersionPerimeeNeRembourseJamaisUneCommandeExpediee(): void
    {
        // Scénario de l'audit : page « payée » ouverte, commande expédiée entre-temps, clic sur « rembourser ».
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandePayee();
        $corps = $this->formulaire($client, $commande, 'refund');
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new ShipOrder($commande->getId()->toRfc4122()));

        $client->request('POST', $this->urlTransition($commande, 'refund'), $corps);

        self::assertNotSame(OrderStatus::Refunded, $this->statut($commande));
    }
}
