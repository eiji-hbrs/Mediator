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
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Mailer\Envelope;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Corrections de l'audit de sécurité de l'étape 10 : M1, M2, B1, B5. */
final class CorrectionsAuditPaiementTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    private function traiter(Order $order, PaymentOutcome $issue = PaymentOutcome::Succeeded): PaymentFeedback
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

    /** M1 : rupture détectée alors qu'une autre requête a déjà payé la commande -> pas de 500, pas d'annulation. */
    public function testRuptureConcurrenteSurCommandeDejaPayeeNAnnulePasEtNeLevePasDErreur(): void
    {
        self::bootKernel();
        $produit = $this->produitDeTest(5);
        $order = $this->commandeEnAttente([[$produit, 2]]);

        // Un autre paiement a validé la commande et vidé le stock ; l'objet en mémoire est périmé.
        $connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connexion->executeStatement("UPDATE customer_order SET status = 'paid', version = version + 1");
        $connexion->executeStatement('UPDATE product SET stock = 0');

        self::assertSame(PaymentFeedback::AlreadyProcessed, $this->traiter($order));

        self::assertSame(OrderStatus::Paid, $this->statut($order), 'La commande payée ne doit pas être annulée.');
        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
    }

    /** M2 : « pay » appliqué directement, hors transaction : refusé avant tout décrément. */
    public function testPayHorsTransactionLeveUneExceptionSansDecrementNiEmail(): void
    {
        self::bootKernel();
        $produit = $this->produitDeTest(5);
        $order = $this->commandeEnAttente([[$produit, 2]]);

        try {
            self::getContainer()->get('state_machine.order_process')->apply($order, 'pay');
            self::fail('Une LogicException était attendue.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('PayOrder', $e->getMessage());
        }

        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
        self::assertSame(5, $this->stock($produit));
    }

    /** B1 : l'email étant asynchrone, une panne du mailer ne touche pas le paiement (le worker réessaiera). */
    public function testEchecDuRenduDeLEmailNAnnulePasLePaiement(): void
    {
        self::bootKernel();
        self::getContainer()->set(MailerInterface::class, new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new \RuntimeException('Erreur de rendu simulée.');
            }
        });
        $produit = $this->produitDeTest(5);
        $order = $this->commandeEnAttente([[$produit, 2]]);

        self::assertSame(PaymentFeedback::Paid, $this->traiter($order));

        self::assertSame(OrderStatus::Paid, $this->statut($order));
        self::assertSame(3, $this->stock($produit));
        self::assertSame(1, $this->messagesEnFile(), 'Le message reste en file pour être réessayé.');
    }

    /** B5 : un produit désactivé entre la commande et le paiement n'est pas vendu ; aucun décrément partiel. */
    public function testProduitDesactiveAnnuleLaCommandeSansDecrementNiEmail(): void
    {
        self::bootKernel();
        $actif = $this->produitDeTest(5);
        $desactive = $this->produitDeTest(5);
        $order = $this->commandeEnAttente([[$actif, 1], [$desactive, 1]]);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('UPDATE product SET is_active = 0 WHERE id = ?', [$desactive->getId()->toBinary()]);

        self::assertSame(PaymentFeedback::OutOfStock, $this->traiter($order));

        self::assertSame(OrderStatus::Cancelled, $this->statut($order));
        self::assertSame(5, $this->stock($actif));
        self::assertSame(5, $this->stock($desactive));
        self::assertSame(0, $this->messagesEnFile());
        self::assertEmailCount(0);
    }
}
