<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\ProductImage;
use App\Factory\ProductFactory;
use App\Tests\Support\FichiersImageTrait;
use App\Tests\Support\UploadsProduitsTrait;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityUpdatedEvent;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Audit du lot 8, B1 : ajustement de stock refusé par l'UPDATE conditionnel alors que la galerie est modifiée
 * (alt, position, remplacement de fichier, nouvelle image) : rollBack() + clear(), aucun flush, aucun fichier écrit.
 */
final class ProductGalerieTransactionTest extends WebTestCase
{
    use Factories;
    use FichiersImageTrait;
    use ResetDatabase;
    use SupportAdminTrait;
    use UploadsProduitsTrait;

    private function televerse(File $fichier): UploadedFile
    {
        return new UploadedFile($fichier->getPathname(), $fichier->getFilename(), 'image/png', null, true);
    }

    private function connexion(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return array{id: string, a: string, b: string} */
    private function produitAvecDeuxImages(): array
    {
        $a = $this->poserFichierExistant('galerie-b1-a-'.bin2hex(random_bytes(4)).'.png');
        $b = $this->poserFichierExistant('galerie-b1-b-'.bin2hex(random_bytes(4)).'.png');
        $produit = ProductFactory::createOne(['name' => 'Nom initial', 'stock' => 5, 'reference' => 'MED-B1-001']);
        $produit->addImage((new ProductImage())->setImageFilename($a)->setPosition(0)->setAlt('Alt A'));
        $produit->addImage((new ProductImage())->setImageFilename($b)->setPosition(1)->setAlt('Alt B'));
        $this->connexion()->flush();
        $this->connexion()->clear();

        return ['id' => $produit->getId()->toRfc4122(), 'a' => $a, 'b' => $b];
    }

    /** @return list<array{alt: ?string, position: int, filename: string}> */
    private function imagesEnBase(string $id): array
    {
        return array_map(
            static fn (array $l): array => ['alt' => $l['alt'], 'position' => (int) $l['position'], 'filename' => $l['image_filename']],
            $this->connexion()->getConnection()->fetchAllAssociative(
                'SELECT alt, position, image_filename FROM product_image WHERE product_id = ? ORDER BY position',
                [Uuid::fromString($id)->toBinary()],
            ),
        );
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: \Symfony\Component\DomCrawler\Form} */
    private function ouvrir(KernelBrowser $client, string $id): array
    {
        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();

        return [$formulaire->getPhpValues(), $formulaire->getPhpFiles(), $formulaire];
    }

    private function simulerVenteConcurrente(KernelBrowser $client, string $id): void
    {
        $client->disableReboot();
        $binaire = Uuid::fromString($id)->toBinary();
        self::getContainer()->get('event_dispatcher')->addListener(
            BeforeEntityUpdatedEvent::class,
            function () use ($binaire): void {
                $this->connexion()->getConnection()->executeStatement('UPDATE product SET stock = 0 WHERE id = ?', [$binaire]);
            },
        );
    }

    public function testAjustementRefuseAvecGalerieModifieeNEnregistreRienEtNEcritAucunFichier(): void
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        $this->memoriserUploads();
        $this->connecterAdmin($client);
        $p = $this->produitAvecDeuxImages();
        $avantPost = $this->listerUploads();
        $imagesAvant = $this->imagesEnBase($p['id']);

        [$valeurs, $fichiers, $formulaire] = $this->ouvrir($client, $p['id']);
        $this->simulerVenteConcurrente($client, $p['id']);

        $valeurs['Product']['name'] = 'Nom modifié';
        $valeurs['Product']['stockAdjustment'] = '-2';
        $valeurs['Product']['images'][0]['alt'] = 'ALT MODIFIE';
        $valeurs['Product']['images'][0]['position'] = '9';
        $fichiers['Product']['images'][1] = ['imageFile' => ['file' => $this->televerse($this->imagePng(30, 30, 'remplacement.png'))]];
        $valeurs['Product']['images'][2] = ['alt' => 'Nouvelle', 'position' => '2'];
        $fichiers['Product']['images'][2] = ['imageFile' => ['file' => $this->televerse($this->imagePng(25, 25, 'nouvelle.png'))]];

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $fichiers);

        self::assertResponseRedirects(null, null, 'Pas de 500 après le clear() : une redirection est attendue.');
        $client->followRedirect();
        self::assertResponseIsSuccessful('La page suivante (index) doit s\'afficher malgré le clear() de l\'EntityManager.');
        self::assertStringContainsString('Rien n\'a été enregistré', (string) $client->getResponse()->getContent(), 'Le flash danger doit annoncer que rien n\'a été enregistré.');

        self::assertSame($imagesAvant, $this->imagesEnBase($p['id']), 'alt, position, nombre d\'images et noms de fichiers doivent rester inchangés.');
        self::assertSame(
            'Nom initial',
            $this->connexion()->getConnection()->fetchOne('SELECT name FROM product WHERE id = ?', [Uuid::fromString($p['id'])->toBinary()]),
            'Le nom ne doit pas être modifié.',
        );
        self::assertSame(
            0,
            (int) $this->connexion()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = ?', [Uuid::fromString($p['id'])->toBinary()]),
            'Le stock reste celui de la vente concurrente.',
        );
        self::assertSame($avantPost, $this->listerUploads(), 'Aucun nouveau fichier ne doit être écrit.');
        self::assertTrue($this->fichierPresent($p['b']), 'L\'ancien fichier de l\'image remplacée doit rester intact.');
        self::assertTrue($this->fichierPresent($p['a']));
    }

    public function testLaPageEditionSAffichePendantUnAjustementRefuseApresLeClear(): void
    {
        // Suite immédiate : l'utilisateur connecté (détaché par clear()) doit rester utilisable pour la page suivante.
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        $this->memoriserUploads();
        $this->connecterAdmin($client);
        $p = $this->produitAvecDeuxImages();
        [$valeurs, $fichiers, $formulaire] = $this->ouvrir($client, $p['id']);
        $this->simulerVenteConcurrente($client, $p['id']);
        $valeurs['Product']['stockAdjustment'] = '-2';

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $fichiers);
        $client->followRedirect();
        self::assertResponseIsSuccessful();

        // Seconde navigation : toujours authentifié, la fiche s'ouvre encore (pas de 403 ni de redirection vers /connexion).
        $client->request('GET', $this->urlAdmin('product', 'edit', $p['id']));
        self::assertResponseIsSuccessful('L\'administrateur doit rester connecté après le clear().');
    }

    public function testUnSecondEnvoiAvecLeMemeJetonEstIgnoreAvecAvertissement(): void
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        $this->memoriserUploads();
        $this->connecterAdmin($client);
        $p = $this->produitAvecDeuxImages();
        [$valeurs, $fichiers, $formulaire] = $this->ouvrir($client, $p['id']);
        $valeurs['Product']['stockAdjustment'] = '3';

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $fichiers);
        self::assertResponseRedirects();
        self::assertSame(8, (int) $this->connexion()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = ?', [Uuid::fromString($p['id'])->toBinary()]));

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $fichiers);
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertStringContainsString('Ajustement de stock ignoré', (string) $client->getResponse()->getContent());
        self::assertSame(8, (int) $this->connexion()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = ?', [Uuid::fromString($p['id'])->toBinary()]), 'Le stock ne doit être ajusté qu\'une fois.');
    }
}
