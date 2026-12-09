<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Audit étape 11, constat B4 : le back-office refuse l'injection de rôles et de champs
 * non prévus (mass assignment), ainsi que toute soumission sans jeton CSRF valide.
 */
final class InjectionBackOfficeTest extends WebTestCase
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

    private function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }

    /**
     * Valeurs du vrai formulaire d'édition (jeton CSRF compris), prêtes à être modifiées à la main.
     *
     * @return array{string, array<string, mixed>}
     */
    private function formulaireReel(KernelBrowser $client, string $entite, string $nomFormulaire, string $id): array
    {
        $crawler = $client->request('GET', $this->urlAdmin($entite, 'edit', $id));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter(sprintf('form[name="%s"]', $nomFormulaire))->form();

        return [$formulaire->getUri(), $formulaire->getPhpValues()];
    }

    /** @return iterable<string, array{string}> */
    public static function rolesInconnus(): iterable
    {
        yield 'ROLE_SUPER_ADMIN' => ['ROLE_SUPER_ADMIN'];
        yield 'ROLE_ALLOWED_TO_SWITCH' => ['ROLE_ALLOWED_TO_SWITCH'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesInconnus')]
    public function testRoleHorsListeRefuseEtRolesInchanges(string $roleInjecte): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $cible = UserFactory::createOne();
        $id = $cible->getId()->toRfc4122();
        $rolesAvant = $cible->getRoles();

        [$uri, $valeurs] = $this->formulaireReel($client, 'user', 'User', $id);
        $valeurs['User']['roles'] = ['ROLE_USER', $roleInjecte];
        $client->request('POST', $uri, $valeurs);

        self::assertResponseStatusCodeSame(422, 'Un rôle hors liste doit invalider le formulaire.');
        $apres = $this->em()->getRepository(User::class)->find($cible->getId())->getRoles();
        self::assertSame($rolesAvant, $apres, 'Les rôles ne doivent pas changer en base.');
        self::assertNotContains($roleInjecte, $apres);
    }

    public function testChampsEnTropIgnoresSurUtilisateur(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $cible = UserFactory::createOne(['email' => 'victime@example.test']);
        $id = $cible->getId()->toRfc4122();
        $hashAvant = $cible->getPassword();
        $prenomAvant = $cible->getFirstName();

        [$uri, $valeurs] = $this->formulaireReel($client, 'user', 'User', $id);
        $valeurs['User']['password'] = 'piratage';
        $valeurs['User']['email'] = 'pirate@example.test';
        $valeurs['User']['firstName'] = 'Pirate';
        $client->request('POST', $uri, $valeurs);

        // EasyAdmin fixe « allow_extra_fields » à true : les champs inconnus sont ignorés (pas de 422),
        // seule la soumission légitime (rôles) est enregistrée. L'essentiel : aucune propriété sensible ne bouge.
        self::assertResponseRedirects();
        $utilisateur = $this->em()->getRepository(User::class)->find($cible->getId());
        self::assertSame($hashAvant, $utilisateur->getPassword(), 'Le hash du mot de passe ne doit pas changer.');
        self::assertSame('victime@example.test', $utilisateur->getEmail(), "L'email ne doit pas changer.");
        self::assertSame($prenomAvant, $utilisateur->getFirstName(), 'Le prénom ne doit pas changer.');
    }

    public function testChampsEnTropIgnoresSurProduit(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['priceInCents' => 5000, 'stock' => 3]);
        $id = $produit->getId()->toRfc4122();
        $familleAvant = $produit->getInstrumentFamily();
        $slugAvant = $produit->getSlug();
        $creeAvant = $produit->getCreatedAt();

        [$uri, $valeurs] = $this->formulaireReel($client, 'product', 'Product', $id);
        $valeurs['Product']['instrumentFamily'] = 'harpe';
        $valeurs['Product']['slug'] = 'slug-pirate';
        $valeurs['Product']['createdAt'] = '2000-01-01 00:00:00';
        $client->request('POST', $uri, $valeurs);

        // Champs inconnus ignorés (allow_extra_fields = true côté EasyAdmin), jamais appliqués à l'entité.
        self::assertResponseRedirects();
        $apres = $this->em()->getRepository(Product::class)->find($produit->getId());
        self::assertSame($familleAvant, $apres->getInstrumentFamily());
        self::assertSame($slugAvant, $apres->getSlug());
        // Comparaison à la seconde : la base tronque les microsecondes.
        self::assertSame($creeAvant->format('Y-m-d H:i:s'), $apres->getCreatedAt()->format('Y-m-d H:i:s'));
        self::assertSame(5000, $apres->getPriceInCents());
    }

    public function testEditionProduitSansJetonCsrfNiOriginRefusee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['priceInCents' => 5000, 'stock' => 3]);
        $id = $produit->getId()->toRfc4122();

        [$uri, $valeurs] = $this->formulaireReel($client, 'product', 'Product', $id);
        $valeurs['Product']['_token'] = '';
        $valeurs['Product']['priceInCents'] = '1';
        $valeurs['Product']['stock'] = '999';
        // Requête forgée hors navigateur : ni Origin ni Referer.
        $client->request('POST', $uri, $valeurs, [], ['HTTP_ORIGIN' => null, 'HTTP_REFERER' => null]);

        self::assertResponseStatusCodeSame(422, 'Sans jeton ni origine valides, le formulaire est invalide.');
        $apres = $this->em()->getRepository(Product::class)->find($produit->getId());
        self::assertSame(5000, $apres->getPriceInCents());
        self::assertSame(3, $apres->getStock());
    }

    public function testPostDirectSurEditionCommandeRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandeEnAttente([[$this->produitDeTest(), 2]]);
        $id = $commande->getId()->toRfc4122();
        $statutAvant = $commande->getStatus();
        $totalAvant = $commande->getTotalInCents();

        $client->request('POST', $this->urlAdmin('order', 'edit', $id), ['Order' => [
            'status' => 'paid',
            'totalInCents' => '1',
            'workflowMarking' => 'paid',
        ]]);

        self::assertResponseStatusCodeSame(403);
        $apres = $this->em()->getRepository(Order::class)->find($commande->getId());
        self::assertSame($statutAvant, $apres->getStatus());
        self::assertSame($totalAvant, $apres->getTotalInCents());
    }
}
