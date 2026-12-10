<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Product;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** CRUD Produit : pas de suppression, famille jamais saisie, prix en centimes. */
final class ProductCrudTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportAdminTrait;

    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();

        return $client;
    }

    public function testIndexListeLesProduits(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['name' => 'Ukulélé de test Corail', 'instrumentType' => InstrumentType::UkuleleSoprano]);

        $client->request('GET', $this->urlAdmin('product', 'index'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Ukulélé de test Corail');
        self::assertStringContainsString($produit->getBrand(), (string) $client->getResponse()->getContent());
    }

    public function testSuppressionDeProduitIndisponible(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne();
        $id = $produit->getId()->toRfc4122();

        // Action DELETE désactivée : requête directe refusée, produit conservé.
        $client->request('POST', $this->urlAdmin('product', 'delete', $id));
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', $this->urlAdmin('product', 'index'));
        self::assertStringNotContainsString('crudAction=delete', (string) $client->getResponse()->getContent());

        self::assertInstanceOf(Product::class, self::getContainer()->get(ProductRepository::class)->find($id));
    }

    public function testSuppressionEnLotIndisponible(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $client->request('GET', $this->urlAdmin('product', 'index'));

        self::assertStringNotContainsString('batchDelete', (string) $client->getResponse()->getContent());
    }

    public function testFormulaireNeContientPasLaFamille(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne();
        $id = $produit->getId()->toRfc4122();

        $client->request('GET', $this->urlAdmin('product', 'edit', $id));

        self::assertResponseIsSuccessful();
        // La famille se déduit du type : aucun champ de saisie ne doit l'exposer.
        self::assertCount(0, $client->getCrawler()->filter('[name*="instrumentFamily"]'));
        self::assertCount(1, $client->getCrawler()->filter('[name*="instrumentType"]'));
        // L'identifiant UUIDv7 n'est pas éditable.
        self::assertCount(0, $client->getCrawler()->filter('[name*="[id]"]'));
    }

    /** Soumet le formulaire d'édition avec un prix et un ajustement de stock saisis tels quels (en édition, le stock lui-même n'est plus saisissable). */
    private function soumettreEdition(KernelBrowser $client, string $id, string $prix, string $ajustementStock): void
    {
        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['Product']['priceInCents'] = $prix;
        $valeurs['Product']['stockAdjustment'] = $ajustementStock;

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $formulaire->getPhpFiles());
        self::getContainer()->get('doctrine')->getManager()->clear();
    }

    /** @return iterable<string, array{string, int}> */
    public static function prixValides(): iterable
    {
        yield '19,99' => ['19,99', 1999];
        yield '19.99' => ['19.99', 1999];
        yield '0,07' => ['0,07', 7];
        yield '0,29 (piège float)' => ['0,29', 29];
        yield '1129,03' => ['1129,03', 112903];
        yield 'plafond 99 990' => ['99990', 9_999_000];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('prixValides')]
    public function testPrixSaisiEstConvertiEnCentimesExacts(string $saisie, int $attendu): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['priceInCents' => 5000, 'stock' => 3])->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, $saisie, '0');

        self::assertSame($attendu, self::getContainer()->get(ProductRepository::class)->find($id)->getPriceInCents());
    }

    /** @return iterable<string, array{string, string}> */
    public static function saisiesHorsBornes(): iterable
    {
        yield 'prix 50 000 000 €' => ['50000000', '0'];
        yield 'prix juste au-dessus du plafond' => ['99990,01', '0'];
        yield 'ancien plafond 1 000 000 €' => ['1000000', '0'];
        yield 'prix 1e20' => ['1e20', '0'];
        yield 'prix colossal' => ['99999999999999999999', '0'];
        yield 'stock 5 milliards' => ['50', '5000000000'];
        yield 'stock juste au-dessus du plafond' => ['50', '100001'];
        yield 'stock 1e20' => ['50', '1e20'];
        yield 'prix négatif' => ['-5', '0'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('saisiesHorsBornes')]
    public function testPrixOuStockHorsBornesDonneUneErreurDeFormulaire(string $prix, string $ajustementStock): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['priceInCents' => 5000, 'stock' => 3])->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, $prix, $ajustementStock);

        self::assertResponseStatusCodeSame(422);
        $produit = self::getContainer()->get(ProductRepository::class)->find($id);
        self::assertSame(5000, $produit->getPriceInCents(), 'La base doit rester inchangée.');
        self::assertSame(3, $produit->getStock());
    }

    public function testFormulaireNouveauProduitDisponible(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $client->request('GET', $this->urlAdmin('product', 'new'));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[type="file"]');
    }

    /** Soumet le formulaire de création avec la référence donnée (les autres champs sont valides). */
    private function soumettreCreation(KernelBrowser $client, string $reference, string $nom = 'Luth de création'): void
    {
        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['Product']['reference'] = $reference;
        $valeurs['Product']['name'] = $nom;
        $valeurs['Product']['brand'] = 'Muzikkon';
        // Les options du select portent l'index du cas dans l'enum (EasyAdmin), pas sa valeur.
        $valeurs['Product']['instrumentType'] = (string) array_search(InstrumentType::LuthBaroque, InstrumentType::cases(), true);
        $valeurs['Product']['priceInCents'] = '250';
        $valeurs['Product']['stock'] = '3';
        $valeurs['Product']['description'] = 'Description de test.';
        $valeurs['Product']['isActive'] = '1';

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $formulaire->getPhpFiles());
        self::getContainer()->get('doctrine')->getManager()->clear();
    }

    public function testLeFormulaireDeCreationExposeLaReference(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $client->request('GET', $this->urlAdmin('product', 'new'));

        self::assertSelectorExists('input[name="Product[reference]"]');
    }

    public function testLaCreationEnregistreLaReferenceNormalisee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $this->soumettreCreation($client, ' med-lut-001 ');

        self::assertResponseRedirects();
        $produit = self::getContainer()->get(ProductRepository::class)->findOneBy(['reference' => 'MED-LUT-001']);
        self::assertInstanceOf(Product::class, $produit, 'Le produit doit être créé avec la référence en majuscules.');
        self::assertSame(25000, $produit->getPriceInCents());
    }

    public function testLaCreationSansReferenceDonneUneErreurDeFormulaire(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $this->soumettreCreation($client, '', 'Luth sans référence');

        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getContainer()->get(ProductRepository::class)->findOneBy(['name' => 'Luth sans référence']));
    }

    /** Non-régression (code-review) : nom ou marque vides donnaient une erreur 500 (null vers un setter string). */
    public function testLaCreationAvecNomOuMarqueVidesDonneUneErreurDeFormulaire(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $this->soumettreCreation($client, 'MED-LUT-901', '');
        self::assertResponseStatusCodeSame(422);

        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['Product']['reference'] = '';
        $valeurs['Product']['name'] = '';
        $valeurs['Product']['brand'] = '';
        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $formulaire->getPhpFiles());
        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getContainer()->get(ProductRepository::class)->findOneBy(['reference' => 'MED-LUT-901']));
    }

    public function testUnDoublonDeReferenceALaCreationDonneUneErreurDeFormulaire(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        ProductFactory::createOne(['reference' => 'MED-DUP-001']);

        $this->soumettreCreation($client, 'med-dup-001', 'Luth doublon');

        self::assertResponseStatusCodeSame(422, 'Un doublon doit être une erreur de formulaire, pas une erreur 500.');
        self::assertStringContainsString('Cette référence est déjà utilisée', (string) $client->getResponse()->getContent());
        self::assertNull(self::getContainer()->get(ProductRepository::class)->findOneBy(['name' => 'Luth doublon']));
        self::assertSame(1, self::getContainer()->get(ProductRepository::class)->count([]));
    }

    public function testUnDoublonDeReferenceALEditionDonneUneErreurDeFormulaire(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        ProductFactory::createOne(['reference' => 'MED-DUP-002']);
        $id = ProductFactory::createOne(['reference' => 'MED-AUT-002'])->getId()->toRfc4122();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['Product']['reference'] = 'MED-DUP-002';
        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $formulaire->getPhpFiles());
        self::getContainer()->get('doctrine')->getManager()->clear();

        self::assertResponseStatusCodeSame(422);
        self::assertSame('MED-AUT-002', self::getContainer()->get(ProductRepository::class)->find($id)->getReference(), 'La référence ne doit pas avoir changé.');
    }
}
