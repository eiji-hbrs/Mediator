<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Message\CancelOrder;
use App\Message\PayOrder;
use App\Message\RefundOrder;
use App\Message\ShipOrder;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Contrôle optimiste des handlers d'expédition, d'annulation et de remboursement (audit 11 I1). */
final class TransitionsAdminVersionHandlerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    private function bus(): MessageBusInterface
    {
        return self::getContainer()->get(MessageBusInterface::class);
    }

    private function commande(bool $payee): Order
    {
        $commande = $this->commandeEnAttente([[$this->produitDeTest(5), 1]]);
        if ($payee) {
            $this->bus()->dispatch(new PayOrder($commande->getId()->toRfc4122(), 'fake', 'PAY-TEST'));
            self::getContainer()->get(EntityManagerInterface::class)->refresh($commande);
        }

        return $commande;
    }

    private function statut(Order $commande): OrderStatus
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $commande->getId())->getStatus();
    }

    /** @return iterable<string, array{0: class-string, 1: bool, 2: OrderStatus}> */
    public static function messages(): iterable
    {
        yield 'expédition' => [ShipOrder::class, true, OrderStatus::Shipped];
        yield 'annulation' => [CancelOrder::class, false, OrderStatus::Cancelled];
        yield 'remboursement' => [RefundOrder::class, true, OrderStatus::Refunded];
    }

    /** @param class-string $classe */
    #[DataProvider('messages')]
    public function testUneVersionDifferenteLeveUneOptimisticLockException(string $classe, bool $payee, OrderStatus $apres): void
    {
        self::bootKernel();
        $commande = $this->commande($payee);
        $avant = $commande->getStatus();

        try {
            $this->bus()->dispatch(new $classe($commande->getId()->toRfc4122(), $commande->getVersion() + 1));
            self::fail('Une OptimisticLockException était attendue.');
        } catch (HandlerFailedException $e) {
            self::assertInstanceOf(OptimisticLockException::class, array_values($e->getWrappedExceptions())[0]);
        }

        self::assertSame($avant, $this->statut($commande));
    }

    /** @param class-string $classe */
    #[DataProvider('messages')]
    public function testLaVersionCouranteApplique(string $classe, bool $payee, OrderStatus $apres): void
    {
        self::bootKernel();
        $commande = $this->commande($payee);

        $this->bus()->dispatch(new $classe($commande->getId()->toRfc4122(), $commande->getVersion()));

        self::assertSame($apres, $this->statut($commande));
    }

    /** @param class-string $classe */
    #[DataProvider('messages')]
    public function testSansVersionAucunControle(string $classe, bool $payee, OrderStatus $apres): void
    {
        self::bootKernel();
        $commande = $this->commande($payee);

        $this->bus()->dispatch(new $classe($commande->getId()->toRfc4122()));

        self::assertSame($apres, $this->statut($commande));
    }
}
