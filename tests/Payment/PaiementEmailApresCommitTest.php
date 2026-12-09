<?php

declare(strict_types=1);

namespace App\Tests\Payment;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentFeedback;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentProcessor;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** L'email de confirmation ne part qu'après le commit du paiement, une seule fois. */
final class PaiementEmailApresCommitTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    private function traiter(Order $order, PaymentOutcome $issue): PaymentFeedback
    {
        $passerelle = self::getContainer()->get(FakePaymentGateway::class);

        return self::getContainer()->get(PaymentProcessor::class)->process($order, $passerelle->createResult($issue));
    }

    private function stock(Product $produit): int
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Product::class, $produit->getId())->getStock();
    }

    private function statut(Order $order): OrderStatus
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $order->getId())->getStatus();
    }

    public function testPaiementReussiEnvoieExactementUnEmail(): void
    {
        self::bootKernel();
        $produit = $this->produitDeTest(5);
        $order = $this->commandeEnAttente([[$produit, 2]]);

        self::assertSame(PaymentFeedback::Paid, $this->traiter($order, PaymentOutcome::Succeeded));

        // L'email est asynchrone : en file après le commit, pas encore envoyé.
        self::assertSame(1, $this->messagesEnFile());
        self::assertEmailCount(0);
        $this->consommerFile();
        self::assertEmailCount(1);
        self::assertSame(0, $this->messagesEnFile());
        self::assertSame(OrderStatus::Paid, $this->statut($order));
        self::assertSame(3, $this->stock($produit));
    }

    public function testRuptureDeStockNEnvoieAucunEmail(): void
    {
        self::bootKernel();
        $produit = $this->produitDeTest(1);
        $order = $this->commandeEnAttente([[$produit, 2]]);

        self::assertSame(PaymentFeedback::OutOfStock, $this->traiter($order, PaymentOutcome::Succeeded));

        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::Cancelled, $this->statut($order));
        self::assertSame(1, $this->stock($produit));
    }

    public function testAbandonNEnvoieAucunEmail(): void
    {
        self::bootKernel();
        $order = $this->commandeEnAttente([[$this->produitDeTest(), 1]]);

        self::assertSame(PaymentFeedback::Abandoned, $this->traiter($order, PaymentOutcome::Abandoned));

        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::Cancelled, $this->statut($order));
    }

    public function testEchecNEnvoieAucunEmail(): void
    {
        self::bootKernel();
        $order = $this->commandeEnAttente([[$this->produitDeTest(), 1]]);

        self::assertSame(PaymentFeedback::Declined, $this->traiter($order, PaymentOutcome::Failed));

        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
        self::assertSame(OrderStatus::PendingPayment, $this->statut($order));
    }

    public function testMemeResultatTraiteDeuxFoisNeDecrementeEtNEnvoieQuUneFois(): void
    {
        self::bootKernel();
        $produit = $this->produitDeTest(5);
        $order = $this->commandeEnAttente([[$produit, 2]]);
        $resultat = self::getContainer()->get(FakePaymentGateway::class)->createResult(PaymentOutcome::Succeeded);
        $processeur = self::getContainer()->get(PaymentProcessor::class);

        self::assertSame(PaymentFeedback::Paid, $processeur->process($order, $resultat));
        self::assertSame(PaymentFeedback::AlreadyProcessed, $processeur->process($order, $resultat));

        self::assertSame(1, $this->messagesEnFile(), 'Un seul message en file.');
        $this->consommerFile();
        self::assertEmailCount(1);
        self::assertSame(3, $this->stock($produit), 'Un seul décrément.');
    }
}
