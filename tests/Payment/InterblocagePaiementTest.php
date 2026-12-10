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
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit 10 B3 : interblocage ou délai de verrou dépassé au paiement = « réessayez », jamais une erreur 500. */
final class InterblocagePaiementTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    /** Bus de test qui lève toujours l'exception donnée (la transaction réelle est supposée annulée par la base). */
    private function busEnEchec(\Throwable $exception): MessageBusInterface
    {
        return new class($exception) implements MessageBusInterface {
            public function __construct(private readonly \Throwable $exception)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                throw $this->exception;
            }
        };
    }

    private function processeur(\Throwable $exception): PaymentProcessor
    {
        return new PaymentProcessor($this->busEnEchec($exception), self::getContainer()->get(ManagerRegistry::class), new NullLogger());
    }

    private function pilote(): DriverException
    {
        return new class('Verrou', null, 1213) extends \Exception implements DriverException {
            public function __construct(string $message, private readonly ?string $sqlState, int $code)
            {
                parent::__construct($message, $code);
            }

            public function getSQLState(): ?string
            {
                return $this->sqlState;
            }
        };
    }

    private function interblocage(): DeadlockException
    {
        return new DeadlockException($this->pilote(), null);
    }

    private function delaiDeVerrou(): LockWaitTimeoutException
    {
        return new LockWaitTimeoutException($this->pilote(), null);
    }

    private function enveloppe(\Throwable $cause): HandlerFailedException
    {
        return new HandlerFailedException(new Envelope(new \stdClass()), [$cause]);
    }

    /** @return iterable<string, array{0: string}> */
    public static function exceptions(): iterable
    {
        yield 'interblocage nu' => ['interblocage'];
        yield 'délai de verrou nu' => ['delaiDeVerrou'];
        yield 'interblocage dans HandlerFailedException' => ['interblocageEnveloppe'];
        yield 'délai de verrou dans HandlerFailedException' => ['delaiDeVerrouEnveloppe'];
    }

    private function fabriquer(string $type): \Throwable
    {
        return match ($type) {
            'interblocage' => $this->interblocage(),
            'delaiDeVerrou' => $this->delaiDeVerrou(),
            'interblocageEnveloppe' => $this->enveloppe($this->interblocage()),
            'delaiDeVerrouEnveloppe' => $this->enveloppe($this->delaiDeVerrou()),
        };
    }

    #[DataProvider('exceptions')]
    public function testUnVerrouBaseDeDonneesDonneTemporaryFailureSansToucherALaCommandeNiAuStock(string $type): void
    {
        self::bootKernel();
        $produit = $this->produitDeTest(5);
        $order = $this->commandeEnAttente([[$produit, 2]]);
        $passerelle = self::getContainer()->get(FakePaymentGateway::class);

        $feedback = $this->processeur($this->fabriquer($type))->process($order, $passerelle->createResult(PaymentOutcome::Succeeded));

        self::assertSame(PaymentFeedback::TemporaryFailure, $feedback);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        self::assertSame(OrderStatus::PendingPayment, $em->find(Order::class, $order->getId())->getStatus(), 'La commande doit rester à payer.');
        self::assertSame(5, $em->find(Product::class, $produit->getId())->getStock(), 'Le stock ne doit pas changer.');
    }

    public function testUnInterblocageALAbandonDonneAbandonTemporaryFailure(): void
    {
        self::bootKernel();
        $order = $this->commandeEnAttente([[$this->produitDeTest(5), 1]]);
        $passerelle = self::getContainer()->get(FakePaymentGateway::class);

        $feedback = $this->processeur($this->enveloppe($this->interblocage()))->process($order, $passerelle->createResult(PaymentOutcome::Abandoned));

        self::assertSame(PaymentFeedback::AbandonTemporaryFailure, $feedback);
    }

    public function testUneExceptionInconnueEstRelancee(): void
    {
        self::bootKernel();
        $order = $this->commandeEnAttente([[$this->produitDeTest(5), 1]]);
        $passerelle = self::getContainer()->get(FakePaymentGateway::class);
        $inconnue = new \RuntimeException('panne inattendue');

        try {
            $this->processeur($inconnue)->process($order, $passerelle->createResult(PaymentOutcome::Succeeded));
            self::fail('L\'exception inconnue doit être relancée.');
        } catch (\RuntimeException $e) {
            self::assertSame($inconnue, $e);
        }

        try {
            $this->processeur($this->enveloppe($inconnue))->process($order, $passerelle->createResult(PaymentOutcome::Succeeded));
            self::fail('L\'exception enveloppée inconnue doit être relancée.');
        } catch (HandlerFailedException $e) {
            self::assertSame([$inconnue], array_values($e->getWrappedExceptions()));
        }
    }
}
