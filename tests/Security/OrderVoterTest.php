<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Order;
use App\Entity\ShippingAddress;
use App\Factory\UserFactory;
use App\Security\Voter\OrderVoter;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class OrderVoterTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function commande(): Order
    {
        $proprietaire = UserFactory::createOne();
        $commande = new Order($proprietaire, new ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($commande);
        $em->flush();

        return $commande;
    }

    public function testLeProprietaireVoitSaCommande(): void
    {
        $client = self::createClient();
        $commande = $this->commande();
        $client->loginUser($commande->getCustomer());

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }

    public function testUnAutreClientRecoitUn403(): void
    {
        $client = self::createClient();
        $commande = $this->commande();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = self::createClient();
        $commande = $this->commande();

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseRedirects('/connexion');
    }
}
