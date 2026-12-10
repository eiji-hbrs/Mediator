<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use App\Tests\Support\FichiersImageTrait;
use App\Tests\Support\UploadsProduitsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Audit du lot 8, B2 : les fichiers de galerie retirés, remplacés ou dont le produit est supprimé sont effacés du disque
 * (mapping `product_gallery`), sauf les fichiers `demo-*` (ProtegerFichiersDemoListener) ; l'image principale n'est
 * jamais supprimée (mapping `products` inchangé).
 */
final class ProductGalerieSuppressionFichiersTest extends WebTestCase
{
    use Factories;
    use FichiersImageTrait;
    use ResetDatabase;
    use SupportAdminTrait;
    use UploadsProduitsTrait;

    private const DEMO = 'demo-galerie-lyre_4_cordes-face.jpg';

    private function client(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        $this->memoriserUploads();
        $this->poserFichierDemo();
        $this->connecterAdmin($client);

        return $client;
    }

    /**
     * Le fichier de démo partagé n'est pas versionné (public/uploads/ est ignoré par git) : il n'existe en local que
     * si les fixtures ont été chargées. On le dépose s'il manque (clone propre, CI) ; posé après memoriserUploads(),
     * il est alors retiré par tearDown(), sinon le fichier réel du poste n'est jamais touché.
     */
    private function poserFichierDemo(): void
    {
        if (!$this->fichierPresent(self::DEMO)) {
            imagejpeg(imagecreatetruecolor(12, 12), $this->dossierUploads().'/'.self::DEMO);
        }
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function nom(string $prefixe): string
    {
        return $prefixe.'-'.bin2hex(random_bytes(4)).'.png';
    }

    /** @param list<string> $fichiers */
    private function produit(array $fichiers, ?string $principale = null): Product
    {
        $produit = ProductFactory::createOne(['imageFilename' => $principale, 'reference' => 'MED-B2-'.random_int(100, 999).random_int(0, 9)]);
        foreach ($fichiers as $rang => $nom) {
            $produit->addImage((new ProductImage())->setImageFilename($nom)->setPosition($rang));
        }
        $this->em()->flush();
        $this->em()->clear();

        return $produit;
    }

    /** @param callable(array<string, mixed>, array<string, mixed>): array{0: array<string, mixed>, 1: array<string, mixed>} $modifier */
    private function soumettre(KernelBrowser $client, string $id, callable $modifier): void
    {
        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        [$valeurs, $fichiers] = $modifier($formulaire->getPhpValues(), $formulaire->getPhpFiles());
        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $fichiers);
    }

    private function televerse(File $fichier): UploadedFile
    {
        return new UploadedFile($fichier->getPathname(), $fichier->getFilename(), 'image/png', null, true);
    }

    public function testRetirerUneImageDeGalerieSupprimeLeFichierDuDisque(): void
    {
        $client = $this->client();
        $garde = $this->poserFichierExistant($this->nom('b2-garde'));
        $retire = $this->poserFichierExistant($this->nom('b2-retire'));
        $id = $this->produit([$garde, $retire])->getId()->toRfc4122();

        $this->soumettre($client, $id, static function (array $valeurs, array $fichiers): array {
            unset($valeurs['Product']['images'][1], $fichiers['Product']['images'][1]);

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        self::assertFalse($this->fichierPresent($retire), 'Le fichier de l\'image retirée doit être supprimé du disque.');
        self::assertTrue($this->fichierPresent($garde), 'L\'autre image ne doit pas être touchée.');
        // En test, nginx n'est pas servi : l'absence du fichier suffit à ce que /uploads/products/<nom> renvoie 404.
        self::assertFileDoesNotExist($this->dossierUploads().'/'.$retire);
    }

    public function testRemplacerLeFichierSupprimeLAncienFichier(): void
    {
        $client = $this->client();
        $ancien = $this->poserFichierExistant($this->nom('b2-ancien'));
        $id = $this->produit([$ancien])->getId()->toRfc4122();
        $avant = $this->listerUploads();

        $this->soumettre($client, $id, function (array $valeurs, array $fichiers): array {
            $fichiers['Product']['images'][0] = ['imageFile' => ['file' => $this->televerse($this->imagePng(22, 22, 'nouveau.png'))]];

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        self::assertFalse($this->fichierPresent($ancien), 'L\'ancien fichier remplacé doit être supprimé.');
        $nouveaux = array_values(array_diff($this->listerUploads(), $avant));
        self::assertCount(1, $nouveaux, 'Un seul nouveau fichier doit exister.');
    }

    public function testSupprimerUnProduitSupprimeSesFichiersDeGalerieNonDemoEtGardeLesFichiersDeDemo(): void
    {
        $this->client();
        $perso = $this->poserFichierExistant($this->nom('b2-perso'));
        $principale = $this->poserFichierExistant($this->nom('b2-principale'));
        $id = $this->produit([$perso, self::DEMO], $principale)->getId()->toRfc4122();
        self::assertFileExists($this->dossierUploads().'/'.self::DEMO);

        $produit = self::getContainer()->get(ProductRepository::class)->find($id);
        $this->em()->remove($produit);
        $this->em()->flush();

        self::assertFalse($this->fichierPresent($perso), 'Le fichier de galerie non-démo doit être supprimé avec le produit.');
        self::assertFileExists($this->dossierUploads().'/'.self::DEMO, 'Le fichier de démo doit être conservé.');
        self::assertTrue($this->fichierPresent($principale), 'L\'image principale n\'est jamais supprimée (mapping products).');
    }

    public function testRetirerUneImageDeDemoConserveLeFichierEtLaGalerieDeLAutreProduit(): void
    {
        $client = $this->client();
        $idA = $this->produit([self::DEMO])->getId()->toRfc4122();
        $idB = $this->produit([self::DEMO])->getId()->toRfc4122();

        $this->soumettre($client, $idA, static function (array $valeurs, array $fichiers): array {
            unset($valeurs['Product']['images'][0], $fichiers['Product']['images'][0]);

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        self::assertFileExists($this->dossierUploads().'/'.self::DEMO, 'Le fichier de démo ne doit jamais être supprimé.');
        $this->em()->clear();
        $repo = self::getContainer()->get(ProductRepository::class);
        self::assertCount(0, $repo->find($idA)->getImages());
        self::assertCount(1, $repo->find($idB)->getImages(), 'L\'autre produit garde sa galerie.');
    }

    public function testRemplacerUneImageDeDemoConserveLeFichierDeDemo(): void
    {
        $client = $this->client();
        $id = $this->produit([self::DEMO])->getId()->toRfc4122();

        $this->soumettre($client, $id, function (array $valeurs, array $fichiers): array {
            $fichiers['Product']['images'][0] = ['imageFile' => ['file' => $this->televerse($this->imagePng(20, 20, 'autre.png'))]];

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        self::assertFileExists($this->dossierUploads().'/'.self::DEMO, 'Remplacer une image de démo ne supprime pas le fichier partagé.');
    }

    public function testSupprimerUnProduitDeDemoConserveLeFichierEtLaGalerieDeLAutre(): void
    {
        $this->client();
        $idA = $this->produit([self::DEMO])->getId()->toRfc4122();
        $idB = $this->produit([self::DEMO])->getId()->toRfc4122();

        $this->em()->remove(self::getContainer()->get(ProductRepository::class)->find($idA));
        $this->em()->flush();
        $this->em()->clear();

        self::assertFileExists($this->dossierUploads().'/'.self::DEMO);
        self::assertCount(1, self::getContainer()->get(ProductRepository::class)->find($idB)->getImages());
    }

    public function testLImagePrincipaleRemplaceeNEstJamaisSupprimee(): void
    {
        $client = $this->client();
        $principale = $this->poserFichierExistant($this->nom('b2-main'));
        $id = $this->produit([], $principale)->getId()->toRfc4122();

        $this->soumettre($client, $id, function (array $valeurs, array $fichiers): array {
            $fichiers['Product']['imageFile'] = ['file' => $this->televerse($this->imagePng(24, 24, 'main.png'))];

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        self::assertTrue($this->fichierPresent($principale), 'Le mapping products garde l\'ancienne image principale (snapshots de commande).');
    }

    public function testLeNomDUnFichierDeGalerieEstAleatoireSansLeNomDOrigineEtAvecLExtensionDuContenu(): void
    {
        $client = $this->client();
        $id = $this->produit([])->getId()->toRfc4122();
        $avant = $this->listerUploads();

        $this->soumettre($client, $id, function (array $valeurs, array $fichiers): array {
            // Contenu PNG, nom d'origine annonçant du JPEG : l'extension doit venir du contenu.
            $valeurs['Product']['images'][0] = ['alt' => 'x', 'position' => '0'];
            $fichiers['Product']['images'][0] = ['imageFile' => ['file' => $this->televerse($this->imagePng(20, 20, 'mon-secret-original.jpg'))]];

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        $nouveaux = array_values(array_diff($this->listerUploads(), $avant));
        self::assertCount(1, $nouveaux);
        self::assertMatchesRegularExpression('/^[0-9a-zA-Z_-]{24}\.png$/', $nouveaux[0], 'Nom aléatoire de 24 caractères, extension déduite du contenu.');
        self::assertStringNotContainsString('secret', $nouveaux[0]);
    }

    public function testLeNomDeLImagePrincipaleEstAleatoireSansLeNomDOrigineEtAvecLExtensionDuContenu(): void
    {
        $client = $this->client();
        $id = $this->produit([])->getId()->toRfc4122();
        $avant = $this->listerUploads();

        $this->soumettre($client, $id, function (array $valeurs, array $fichiers): array {
            $fichiers['Product']['imageFile'] = ['file' => $this->televerse($this->imagePng(20, 20, 'principale-secrete.jpg'))];

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        $nouveaux = array_values(array_diff($this->listerUploads(), $avant));
        self::assertCount(1, $nouveaux);
        self::assertMatchesRegularExpression('/^[0-9a-zA-Z_-]{24}\.png$/', $nouveaux[0], 'Nom de 24 caractères, extension déduite du contenu.');
        self::assertStringNotContainsString('secrete', $nouveaux[0]);
    }
}
