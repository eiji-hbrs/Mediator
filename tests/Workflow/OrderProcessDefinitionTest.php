<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\ShippingAddress;
use App\Enum\InstrumentType;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderProcessDefinitionTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private WorkflowInterface $workflow;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workflow = self::getContainer()->get('state_machine.order_process');
    }

    private function commande(OrderStatus $statut = OrderStatus::Cart, bool $avecLigne = false): Order
    {
        $order = new Order(
            UserFactory::createOne(),
            new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'),
            990,
        );
        if ($avecLigne) {
            $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5]);
            $order->addItem(OrderItem::fromProduct($order, $produit, 1));
        }
        // Positionnement direct du marquage : uniquement pour préparer l'état de départ du test.
        $order->setWorkflowMarking($statut);

        return $order;
    }

    private static function valeur(mixed $place): string
    {
        return $place instanceof \BackedEnum ? (string) $place->value : (string) $place;
    }

    /** @return list<string> */
    private function transitionsActivees(Order $order): array
    {
        $noms = array_map(
            static fn ($transition) => $transition->getName(),
            $this->workflow->getEnabledTransitions($order),
        );
        sort($noms);

        return $noms;
    }

    public function testLesPlacesCorrespondentAuxCasDeLEnum(): void
    {
        $places = array_map(self::valeur(...), array_keys($this->workflow->getDefinition()->getPlaces()));
        $attendues = array_map(static fn (OrderStatus $s) => $s->value, OrderStatus::cases());
        sort($places);
        sort($attendues);

        self::assertSame($attendues, $places, 'Les places du workflow doivent être exactement les cas de OrderStatus.');
    }

    public function testLeMarquageInitialEstCart(): void
    {
        $initiales = array_map(self::valeur(...), $this->workflow->getDefinition()->getInitialPlaces());

        self::assertSame(['cart'], $initiales);
        self::assertSame(OrderStatus::Cart, (new Order(
            UserFactory::createOne(),
            new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'),
        ))->getStatus());
    }

    public function testOrigineEtDestinationDeChaqueTransition(): void
    {
        $obtenu = [];
        foreach ($this->workflow->getDefinition()->getTransitions() as $transition) {
            // La state_machine éclate « from » multiples en une transition par origine : on regroupe par nom.
            $nom = $transition->getName();
            $obtenu[$nom]['from'] = array_merge($obtenu[$nom]['from'] ?? [], array_map(self::valeur(...), $transition->getFroms()));
            $obtenu[$nom]['to'] = array_values(array_unique(array_merge($obtenu[$nom]['to'] ?? [], array_map(self::valeur(...), $transition->getTos()))));
        }
        foreach ($obtenu as &$sens) {
            sort($sens['from']);
            sort($sens['to']);
        }
        unset($sens);

        $attendu = [
            'submit' => ['from' => ['cart'], 'to' => ['pending_payment']],
            'pay' => ['from' => ['pending_payment'], 'to' => ['paid']],
            'ship' => ['from' => ['paid'], 'to' => ['shipped']],
            'cancel' => ['from' => ['pending_payment'], 'to' => ['cancelled']],
            'refund' => ['from' => ['paid', 'shipped'], 'to' => ['refunded']],
        ];
        ksort($obtenu);
        ksort($attendu);

        self::assertEquals($attendu, $obtenu, 'Les transitions du workflow ne correspondent pas à la spécification.');
    }

    /** @return iterable<string, array{OrderStatus, list<string>}> */
    public static function matriceDesTransitions(): iterable
    {
        yield 'cart' => [OrderStatus::Cart, ['submit']];
        yield 'pending_payment' => [OrderStatus::PendingPayment, ['cancel', 'pay']];
        yield 'paid' => [OrderStatus::Paid, ['refund', 'ship']];
        yield 'shipped' => [OrderStatus::Shipped, ['refund']];
        yield 'cancelled' => [OrderStatus::Cancelled, []];
        yield 'refunded' => [OrderStatus::Refunded, []];
    }

    /** @param list<string> $attendues */
    #[DataProvider('matriceDesTransitions')]
    public function testMatriceDesTransitionsAutoriseesParEtat(OrderStatus $statut, array $attendues): void
    {
        $order = $this->commande($statut, avecLigne: true);

        self::assertSame($attendues, $this->transitionsActivees($order), \sprintf('Transitions inattendues depuis « %s ».', $statut->value));
    }

    public function testTransitionsRefuseesExplicitement(): void
    {
        self::assertFalse($this->workflow->can($this->commande(OrderStatus::Paid), 'cancel'), 'Pas d\'annulation depuis paid.');
        self::assertFalse($this->workflow->can($this->commande(OrderStatus::PendingPayment), 'ship'), 'Pas d\'expédition avant paiement.');
        self::assertFalse($this->workflow->can($this->commande(OrderStatus::Cart, true), 'pay'), 'Pas de paiement depuis cart.');
        self::assertFalse($this->workflow->can($this->commande(OrderStatus::Cancelled), 'pay'));
        self::assertFalse($this->workflow->can($this->commande(OrderStatus::Refunded), 'refund'));
    }

    public function testRemboursementPossibleDepuisPayeEtExpedie(): void
    {
        foreach ([OrderStatus::Paid, OrderStatus::Shipped] as $statut) {
            $order = $this->commande($statut);
            $this->workflow->apply($order, 'refund');

            self::assertSame(OrderStatus::Refunded, $order->getStatus());
        }
    }

    public function testLaGardeDeSubmitBloqueUneCommandeSansLigne(): void
    {
        $vide = $this->commande();
        self::assertFalse($this->workflow->can($vide, 'submit'));

        $remplie = $this->commande(avecLigne: true);
        self::assertTrue($this->workflow->can($remplie, 'submit'));
    }
}
