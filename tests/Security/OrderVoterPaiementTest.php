<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Order;
use App\Entity\ShippingAddress;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Security\Voter\OrderVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/** Tests unitaires de l'OrderVoter : ORDER_PAY dépend en plus du statut, ORDER_VIEW non. */
final class OrderVoterPaiementTest extends TestCase
{
    private function utilisateur(string $email): User
    {
        return new User($email, 'Ada', 'Lovelace');
    }

    private function commande(User $proprietaire, OrderStatus $statut): Order
    {
        $commande = new Order($proprietaire, new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        $commande->setWorkflowMarking($statut);

        return $commande;
    }

    private function vote(?User $utilisateur, string $attribut, Order $commande): int
    {
        $jeton = null === $utilisateur
            ? new NullToken()
            : new UsernamePasswordToken($utilisateur, 'main', $utilisateur->getRoles());

        return (new OrderVoter())->vote($jeton, $commande, [$attribut]);
    }

    public function testPaiementAccordeAuProprietaireEnAttenteDePaiement(): void
    {
        $proprietaire = $this->utilisateur('a@example.test');
        $commande = $this->commande($proprietaire, OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($proprietaire, OrderVoter::PAY, $commande));
    }

    /** @return iterable<string, array{OrderStatus}> */
    public static function autresStatuts(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            if (OrderStatus::PendingPayment !== $statut) {
                yield $statut->value => [$statut];
            }
        }
    }

    #[DataProvider('autresStatuts')]
    public function testPaiementRefuseAuProprietaireHorsAttenteDePaiement(OrderStatus $statut): void
    {
        $proprietaire = $this->utilisateur('a@example.test');
        $commande = $this->commande($proprietaire, $statut);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($proprietaire, OrderVoter::PAY, $commande), 'Statut '.$statut->value.' : paiement interdit.');
    }

    public function testPaiementRefuseAUnAutreClient(): void
    {
        $commande = $this->commande($this->utilisateur('a@example.test'), OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->utilisateur('b@example.test'), OrderVoter::PAY, $commande));
    }

    public function testPaiementRefuseAUnAnonyme(): void
    {
        $commande = $this->commande($this->utilisateur('a@example.test'), OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(null, OrderVoter::PAY, $commande));
    }

    #[DataProvider('autresStatuts')]
    public function testConsultationAccordeeAuProprietaireQuelQueSoitLeStatut(OrderStatus $statut): void
    {
        $proprietaire = $this->utilisateur('a@example.test');

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($proprietaire, OrderVoter::VIEW, $this->commande($proprietaire, $statut)));
    }

    public function testConsultationRefuseeAUnAutreClientEtAUnAnonyme(): void
    {
        $commande = $this->commande($this->utilisateur('a@example.test'), OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->utilisateur('b@example.test'), OrderVoter::VIEW, $commande));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(null, OrderVoter::VIEW, $commande));
    }
}
