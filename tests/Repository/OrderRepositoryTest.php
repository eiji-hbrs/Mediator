<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\ShippingAddress;
use App\Entity\User;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function creerCommande(User $client): Order
    {
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine')->getManager();
        $order = new Order($client, new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5]);
        $order->addItem(OrderItem::fromProduct($order, $produit, 1));
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');
        $em->persist($order);
        $em->flush();

        return $order;
    }

    public function testUnClientNeVoitQueSesCommandes(): void
    {
        self::bootKernel();
        $a = UserFactory::createOne();
        $b = UserFactory::createOne();
        $commandeA = $this->creerCommande($a);
        $commandeB = $this->creerCommande($b);
        $depot = self::getContainer()->get(OrderRepository::class);

        $idsA = array_map(static fn (Order $o) => $o->getId()->toRfc4122(), $depot->findForCustomer($a));
        $idsB = array_map(static fn (Order $o) => $o->getId()->toRfc4122(), $depot->findForCustomer($b));

        self::assertSame([$commandeA->getId()->toRfc4122()], $idsA, 'Le client A ne doit voir que sa commande.');
        self::assertSame([$commandeB->getId()->toRfc4122()], $idsB, 'Le client B ne doit pas voir la commande de A.');
    }

    public function testLesCommandesSontTrieesDuPlusRecentAuPlusAncien(): void
    {
        self::bootKernel();
        $client = UserFactory::createOne();
        $premiere = $this->creerCommande($client);
        usleep(5000);
        $deuxieme = $this->creerCommande($client);
        usleep(5000);
        $troisieme = $this->creerCommande($client);

        $ids = array_map(
            static fn (Order $o) => $o->getId()->toRfc4122(),
            self::getContainer()->get(OrderRepository::class)->findForCustomer($client),
        );

        self::assertSame(
            [$troisieme->getId()->toRfc4122(), $deuxieme->getId()->toRfc4122(), $premiere->getId()->toRfc4122()],
            $ids,
            'Tri attendu : de la plus récente à la plus ancienne.',
        );
    }

    public function testAucuneCommandePersistanteNEstALEtatCart(): void
    {
        self::bootKernel();
        $this->creerCommande(UserFactory::createOne());
        $this->creerCommande(UserFactory::createOne());

        $statuts = self::getContainer()->get('doctrine')->getConnection()
            ->fetchFirstColumn('SELECT DISTINCT status FROM customer_order');

        self::assertSame(['pending_payment'], $statuts, 'Aucune commande ne doit être enregistrée à l\'état « cart ».');
    }
}
