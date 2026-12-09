<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** CRUD Commande : lecture seule. Le statut s'affiche sans jamais être éditable. */
final class OrderCrudTest extends WebTestCase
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

    public function testIndexAfficheLaCommande(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandeEnAttente([[$this->produitDeTest(), 2]]);

        $client->request('GET', $this->urlAdmin('order', 'index'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $commande->getReference());
        self::assertSelectorTextContains('body', OrderStatus::PendingPayment->label());
    }

    public function testDetailAfficheLesLignesFigees(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produitDeTest(5, ['name' => 'Lyre de test Calliope']);
        $commande = $this->commandeEnAttente([[$produit, 2]]);

        $client->request('GET', $this->urlAdmin('order', 'detail', $commande->getId()->toRfc4122()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Lyre de test Calliope');
        self::assertSelectorTextContains('body', '1 rue des Luths');
        // Total : 2 x 20000 + 990 de livraison = 40990 centimes, affiché en euros.
        self::assertSelectorTextContains('body', '409,90');
        // Lecture seule : aucun formulaire de saisie du statut ni des montants.
        self::assertCount(0, $client->getCrawler()->filter('select[name*="status"], input[name*="status"]'));
    }

    public function testCreationEditionEtSuppressionIndisponibles(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandeEnAttente([[$this->produitDeTest(), 1]]);
        $id = $commande->getId()->toRfc4122();

        $client->request('GET', $this->urlAdmin('order', 'new'));
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', $this->urlAdmin('order', 'edit', $id));
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', $this->urlAdmin('order', 'delete', $id));
        self::assertResponseStatusCodeSame(403);

        self::assertInstanceOf(Order::class, self::getContainer()->get(EntityManagerInterface::class)->find(Order::class, $commande->getId()));
    }
}
