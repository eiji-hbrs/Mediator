<?php

declare(strict_types=1);

namespace App\Tests\Payment;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\ShippingAddress;
use App\Enum\InstrumentType;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentFeedback;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentProcessor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PaymentProcessorTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /** Un paiement concurrent a déjà validé la commande (version incrémentée) : le verrou optimiste doit l'emporter. */
    public function testConflitDeVersionNeDecrementePasLeStock(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $produit = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 5]);
        $order = new Order(UserFactory::createOne(), new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        $order->addItem(OrderItem::fromProduct($order, $produit, 2));
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');
        $em->persist($order);
        $em->flush();

        // L'autre requête a payé entre-temps : statut et version modifiés en base, l'objet en mémoire est périmé.
        $em->getConnection()->executeStatement("UPDATE customer_order SET status = 'paid', version = version + 1");
        $em->getConnection()->executeStatement('UPDATE product SET stock = stock - 2');

        $gateway = self::getContainer()->get(FakePaymentGateway::class);
        $feedback = self::getContainer()->get(PaymentProcessor::class)
            ->process($order, $gateway->createResult(PaymentOutcome::Succeeded));

        self::assertSame(PaymentFeedback::AlreadyProcessed, $feedback);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(3, $em->find(Product::class, $produit->getId())->getStock(), 'Un seul décrément.');
        self::assertSame(OrderStatus::Paid, $em->find(Order::class, $order->getId())->getStatus());
    }
}
