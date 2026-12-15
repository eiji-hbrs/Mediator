<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit 12 I4 : 10 commandes créées par heure et par utilisateur ; 429 et aucune commande au-delà. */
final class CheckoutLimiteTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connecter(KernelBrowser $client): User
    {
        self::getContainer()->get('cache.checkout_limiter')->clear();
        $user = UserFactory::createOne();
        $client->loginUser($user);

        return $user;
    }

    private function remplirLePanier(KernelBrowser $client): void
    {
        $produit = ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => 2000,
            'stock' => 500,
        ]);
        $client->request('GET', '/panier');
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($client->getCookieJar()->get('MOCKSESSID')->getValue());
        $session->start();
        $session->set('cart', [$produit->getId()->toRfc4122() => 1]);
        $session->save();
    }

    /** @param array<string, string> $surcharge */
    private function soumettre(KernelBrowser $client, array $surcharge = []): void
    {
        $this->remplirLePanier($client);
        $client->request('GET', '/commande');
        $client->submitForm('Confirmer la commande', $surcharge + [
            'checkout_form[fullName]' => 'Ada Lovelace',
            'checkout_form[street]' => '1 rue des Luths',
            'checkout_form[postalCode]' => '75001',
            'checkout_form[city]' => 'Paris',
            'checkout_form[countryCode]' => 'FR',
        ]);
    }

    private function nombreDeCommandes(User $user): int
    {
        return \count(self::getContainer()->get(OrderRepository::class)->findForCustomer($user));
    }

    public function testLOnziemeCommandeDansLHeureEstRefuseeEn429(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = $this->connecter($client);

        for ($i = 1; $i <= 10; ++$i) {
            $this->soumettre($client);
            self::assertResponseRedirects(null, null, sprintf('Commande n°%d.', $i));
        }
        self::assertSame(10, $this->nombreDeCommandes($user));

        $this->soumettre($client);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('body', 'Trop de commandes');
        self::assertSame(10, $this->nombreDeCommandes($user), 'Aucune commande créée au-delà de la limite.');
    }

    public function testUnFormulaireInvalideNeConsommePasLeQuota(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = $this->connecter($client);

        for ($i = 1; $i <= 11; ++$i) {
            $this->soumettre($client, ['checkout_form[postalCode]' => '']);
            self::assertResponseStatusCodeSame(422);
        }

        $this->soumettre($client);

        self::assertResponseRedirects();
        self::assertSame(1, $this->nombreDeCommandes($user));
    }

    public function testLeQuotaEstParUtilisateur(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $premier = $this->connecter($client);
        for ($i = 1; $i <= 10; ++$i) {
            $this->soumettre($client);
        }
        self::assertSame(10, $this->nombreDeCommandes($premier));

        $second = UserFactory::createOne();
        $client->restart();
        $client->loginUser($second);
        $this->soumettre($client);

        self::assertResponseRedirects();
        self::assertSame(1, $this->nombreDeCommandes($second));
    }
}
