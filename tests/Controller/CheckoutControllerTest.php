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

final class CheckoutControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** Connecte un client et remplit son panier de session ([uuid => quantité]). */
    private function connecter(KernelBrowser $client, array $panier = []): User
    {
        $user = UserFactory::createOne();
        $client->loginUser($user);

        if ([] !== $panier) {
            // loginUser() a créé la session : on y écrit le panier sans passer par l'interface.
            $client->request('GET', '/panier');
            $session = self::getContainer()->get('session.factory')->createSession();
            $session->setId($client->getCookieJar()->get('MOCKSESSID')->getValue());
            $session->start();
            $session->set('cart', $panier);
            $session->save();
        }

        return $user;
    }

    /** @return array<string, int> */
    private function panierUnProduit(int $quantite = 1, int $prix = 20000): array
    {
        $produit = ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => $prix,
            'stock' => 5,
        ]);

        return [$produit->getId()->toRfc4122() => $quantite];
    }

    /** @param array<string, string> $surcharge */
    private function soumettre(KernelBrowser $client, array $surcharge = []): void
    {
        $client->request('GET', '/commande');
        $client->submitForm('Confirmer la commande', $surcharge + [
            'checkout_form[fullName]' => 'Ada Lovelace',
            'checkout_form[street]' => '1 rue des Luths',
            'checkout_form[postalCode]' => '75001',
            'checkout_form[city]' => 'Paris',
            'checkout_form[countryCode]' => 'FR',
        ]);
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $client = self::createClient();
        $client->request('GET', '/commande');

        self::assertResponseRedirects('/connexion');
    }

    public function testPanierVideRedirigeVersLePanier(): void
    {
        $client = self::createClient();
        $this->connecter($client);

        $client->request('GET', '/commande');

        self::assertResponseRedirects('/panier');
    }

    public function testRecapitulatifAfficheLivraisonEtTotal(): void
    {
        $client = self::createClient();
        $this->connecter($client, $this->panierUnProduit(2, 20000));

        $client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-shipping', '9,90');
        self::assertSelectorTextContains('.cart-total', '409,90');
    }

    public function testSoumissionValideCreeLaCommande(): void
    {
        $client = self::createClient();
        $user = $this->connecter($client, $this->panierUnProduit(2, 20000));

        $this->soumettre($client);

        $commandes = self::getContainer()->get(OrderRepository::class)->findForCustomer($user);
        self::assertCount(1, $commandes);
        self::assertResponseRedirects('/commande/'.$commandes[0]->getId()->toRfc4122().'/paiement-factice');
        self::assertSame(40990, $commandes[0]->getTotalInCents());
        self::assertSame('pending_payment', $commandes[0]->getStatus()->value);

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $commandes[0]->getReference());

        // Le panier est vide : une seconde soumission est renvoyée vers le panier.
        $client->request('GET', '/commande');
        self::assertResponseRedirects('/panier');
    }

    public function testDoubleSoumissionNeCreeQuUneSeuleCommande(): void
    {
        $client = self::createClient();
        $user = $this->connecter($client, $this->panierUnProduit());

        $client->request('GET', '/commande');
        $valeurs = $client->getCrawler()->selectButton('Confirmer la commande')->form([
            'checkout_form[fullName]' => 'Ada Lovelace',
            'checkout_form[street]' => '1 rue des Luths',
            'checkout_form[postalCode]' => '75001',
            'checkout_form[city]' => 'Paris',
        ])->getPhpValues();

        // Même requête rejouée deux fois (double clic, rechargement).
        $client->request('POST', '/commande', $valeurs);
        $client->request('POST', '/commande', $valeurs);

        self::assertCount(1, self::getContainer()->get(OrderRepository::class)->findForCustomer($user), 'La seconde soumission ne doit pas créer de commande.');
        self::assertResponseRedirects('/panier');
    }

    public function testAdresseInvalideRefusee(): void
    {
        $client = self::createClient();
        $user = $this->connecter($client, $this->panierUnProduit());

        $this->soumettre($client, ['checkout_form[street]' => '', 'checkout_form[city]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], self::getContainer()->get(OrderRepository::class)->findForCustomer($user));
    }

    public function testPaysHorsListeRefuse(): void
    {
        $client = self::createClient();
        $user = $this->connecter($client, $this->panierUnProduit());

        $client->request('GET', '/commande');
        $formulaire = $client->getCrawler()->selectButton('Confirmer la commande')->form([
            'checkout_form[fullName]' => 'Ada Lovelace',
            'checkout_form[street]' => '1 rue des Luths',
            'checkout_form[postalCode]' => '10001',
            'checkout_form[city]' => 'New York',
        ]);
        // Valeur forgée hors de la liste proposée (le navigateur ne le permettrait pas).
        $valeurs = $formulaire->getPhpValues();
        $valeurs['checkout_form']['countryCode'] = 'US';
        $client->request('POST', '/commande', $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], self::getContainer()->get(OrderRepository::class)->findForCustomer($user));
    }

    public function testEmpreinteObsoleteRenvoieAuRecapitulatif(): void
    {
        $client = self::createClient();
        $user = $this->connecter($client, $this->panierUnProduit());

        $client->request('GET', '/commande');
        $valeurs = $client->getCrawler()->selectButton('Confirmer la commande')->form([
            'checkout_form[fullName]' => 'Ada Lovelace',
            'checkout_form[street]' => '1 rue des Luths',
            'checkout_form[postalCode]' => '75001',
            'checkout_form[city]' => 'Paris',
        ])->getPhpValues();
        $valeurs['checkout_form']['cartFingerprint'] = 'obsolete';
        $client->request('POST', '/commande', $valeurs);

        self::assertResponseRedirects('/commande');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'panier a changé');
        self::assertSame([], self::getContainer()->get(OrderRepository::class)->findForCustomer($user));
    }

    public function testListeEtDetailDesCommandesDuClient(): void
    {
        $client = self::createClient();
        $this->connecter($client, $this->panierUnProduit());
        $this->soumettre($client);

        $client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.cart-table tbody tr');
    }
}
