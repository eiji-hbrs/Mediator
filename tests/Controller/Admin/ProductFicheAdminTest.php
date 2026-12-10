<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Back-office de la fiche enrichie (ADR 0004) : points forts, caractéristiques, galerie, onglets.
 * Parcours réels : formulaires EasyAdmin avec leur jeton CSRF.
 */
final class ProductFicheAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportAdminTrait;

    private string $dossierTemporaire;

    /** @var list<string> fichiers présents dans public/uploads/products avant le test */
    private array $fichiersAvant = [];

    private function dossierUploads(): string
    {
        return self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products';
    }

    /** @return list<string> */
    private function listerUploads(): array
    {
        $liste = array_values(array_diff(scandir($this->dossierUploads()) ?: [], ['.', '..']));
        sort($liste);

        return $liste;
    }

    protected function setUp(): void
    {
        $this->dossierTemporaire = dirname(__DIR__, 3).'/var/fiche-test-'.bin2hex(random_bytes(6));
        mkdir($this->dossierTemporaire, 0777, true);
    }

    protected function tearDown(): void
    {
        // Nettoyage même en cas d'échec : seuls les fichiers apparus pendant le test sont supprimés.
        if (is_dir($this->dossierUploads())) {
            foreach (array_diff($this->listerUploads(), $this->fichiersAvant) as $fichier) {
                @unlink($this->dossierUploads().'/'.$fichier);
            }
        }
        foreach (glob($this->dossierTemporaire.'/*') ?: [] as $fichier) {
            @unlink($fichier);
        }
        @rmdir($this->dossierTemporaire);

        parent::tearDown();
    }

    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        $this->fichiersAvant = $this->listerUploads();

        return $client;
    }

    /** Image PNG réelle (GD) dans var/, copiée ensuite par VichUploader. */
    private function creerPng(string $nom): string
    {
        $chemin = $this->dossierTemporaire.'/'.$nom;
        $image = imagecreatetruecolor(20, 20);
        imagepng($image, $chemin);

        return $chemin;
    }

    private function fichierImage(string $nom): UploadedFile
    {
        return new UploadedFile($this->creerPng($nom), $nom, 'image/png', null, true);
    }

    /** @return array<string, mixed> valeurs par défaut d'une fiche valide (création) */
    private function valeursFicheValide(string $reference): array
    {
        return [
            'reference' => $reference,
            'name' => 'Luth de la fiche enrichie',
            'brand' => 'Muzikkon',
            // Les options du select portent l'index du cas dans l'enum (EasyAdmin), pas sa valeur.
            'instrumentType' => (string) array_search(InstrumentType::LuthBaroque, InstrumentType::cases(), true),
            'priceInCents' => '250',
            'description' => 'Description de test.',
            'origin' => 'Atelier de test',
            'summary' => 'Accroche de test.',
            'isActive' => '1',
            'stock' => '3',
        ];
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} valeurs et fichiers du formulaire de création */
    private function formulaireNouveau(KernelBrowser $client): array
    {
        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();

        return [$formulaire->getPhpValues(), $formulaire->getPhpFiles(), $formulaire->getMethod(), $formulaire->getUri()];
    }

    public function testFormulaireDeCreationAfficheLesOngletsEtLaFiche(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $client->request('GET', $this->urlAdmin('product', 'new'));

        self::assertResponseIsSuccessful();
        $contenu = (string) $client->getResponse()->getContent();
        foreach (['Général', 'Fiche', 'Galerie', 'Stock'] as $onglet) {
            self::assertStringContainsString($onglet, $contenu);
        }
        self::assertSelectorExists('textarea[name="Product[summary]"]');
        self::assertSelectorExists('input[name="Product[origin]"]');
        self::assertSelectorExists('input[type="file"]');
    }

    public function testCreationAvecPointsFortsCaracteristiquesEtImageDeGalerie(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        [$valeurs, , $methode, $uri] = $this->formulaireNouveau($client);

        $valeurs['Product'] = array_merge($valeurs['Product'] ?? [], $this->valeursFicheValide('MED-FCH-001'));
        $valeurs['Product']['highlights'] = [
            ['label' => 'Table', 'value' => 'Épicéa massif'],
            ['label' => 'Fond', 'value' => 'Érable'],
        ];
        $valeurs['Product']['specifications'] = [
            ['label' => 'Cordes', 'value' => '10'],
            ['label' => 'Accord', 'value' => 'Sol'],
        ];
        $valeurs['Product']['images'] = [['alt' => 'Vue de face', 'position' => '0']];
        $fichiers = ['Product' => ['images' => [0 => ['imageFile' => ['file' => $this->fichierImage('galerie-creation.png')]]]]];
        // Le fichier de l'image principale n'est pas fourni : seule la galerie est testée ici.
        unset($valeurs['Product']['imageFile']);

        $client->request($methode, $uri, $valeurs, $fichiers);

        self::assertResponseRedirects();
        self::getContainer()->get('doctrine')->getManager()->clear();
        $produit = self::getContainer()->get(ProductRepository::class)->findOneBy(['reference' => 'MED-FCH-001']);
        self::assertInstanceOf(Product::class, $produit);
        self::assertSame([['label' => 'Table', 'value' => 'Épicéa massif'], ['label' => 'Fond', 'value' => 'Érable']], $produit->getHighlights());
        self::assertSame([['label' => 'Cordes', 'value' => '10'], ['label' => 'Accord', 'value' => 'Sol']], $produit->getSpecifications());
        self::assertSame('Atelier de test', $produit->getOrigin());
        self::assertCount(1, $produit->getImages());
        self::assertSame('Vue de face', $produit->getImages()->first()->getAlt());
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_.-]+\.png$/', (string) $produit->getImages()->first()->getImageFilename());
    }

    public function testUnSeptiemePointFortDonneUneErreurDeFormulaire(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        [$valeurs, , $methode, $uri] = $this->formulaireNouveau($client);

        $valeurs['Product'] = array_merge($valeurs['Product'] ?? [], $this->valeursFicheValide('MED-FCH-002'));
        $valeurs['Product']['highlights'] = array_map(
            static fn (int $i): array => ['label' => 'Point '.$i, 'value' => 'Valeur '.$i],
            range(1, 7),
        );
        unset($valeurs['Product']['imageFile']);

        $client->request($methode, $uri, $valeurs);

        self::assertResponseStatusCodeSame(422, 'Un 7e point fort doit être une erreur de formulaire, pas une erreur 500.');
        self::assertNull(self::getContainer()->get(ProductRepository::class)->findOneBy(['reference' => 'MED-FCH-002']));
    }

    public function testUnePaireIncompleteDonneUneErreurDeFormulaire(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        [$valeurs, , $methode, $uri] = $this->formulaireNouveau($client);

        $valeurs['Product'] = array_merge($valeurs['Product'] ?? [], $this->valeursFicheValide('MED-FCH-003'));
        $valeurs['Product']['highlights'] = [['label' => 'Seulement un libellé', 'value' => '']];
        unset($valeurs['Product']['imageFile']);

        $client->request($methode, $uri, $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getContainer()->get(ProductRepository::class)->findOneBy(['reference' => 'MED-FCH-003']));
    }

    public function testUnePositionVideOuDemesureeNeProvoquePasUneErreur500(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        [$valeurs, , $methode, $uri] = $this->formulaireNouveau($client);

        $valeurs['Product'] = array_merge($valeurs['Product'] ?? [], $this->valeursFicheValide('MED-FCH-004'));
        $valeurs['Product']['images'] = [['alt' => '', 'position' => '99999999999999999999']];
        $fichiers = ['Product' => ['images' => [0 => ['imageFile' => ['file' => $this->fichierImage('position-demesuree.png')]]]]];
        unset($valeurs['Product']['imageFile']);

        $client->request($methode, $uri, $valeurs, $fichiers);

        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getContainer()->get(ProductRepository::class)->findOneBy(['reference' => 'MED-FCH-004']));
    }

    public function testUneSixiemeImageDeGalerieDonneUneErreurDeFormulaire(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produitAvecGalerie(5);
        $id = $produit->getId()->toRfc4122();
        $fichiersAvantEnvoi = $this->listerUploads();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['Product']['images'][5] = ['alt' => 'Sixième', 'position' => '5'];
        $fichiers = $formulaire->getPhpFiles();
        $fichiers['Product']['images'][5] = ['imageFile' => ['file' => $this->fichierImage('sixieme.png')]];

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $fichiers);

        self::assertResponseStatusCodeSame(422, 'Une 6e image doit être refusée par le formulaire, pas par une erreur 500.');
        self::assertSame($fichiersAvantEnvoi, $this->listerUploads(), 'Aucun fichier ne doit être écrit.');
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::assertCount(5, self::getContainer()->get(ProductRepository::class)->find($id)->getImages());
    }

    public function testLaSuppressionDUneImageDeGalerieALEditionLaRetire(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produitAvecGalerie(2);
        $id = $produit->getId()->toRfc4122();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $fichiers = $formulaire->getPhpFiles();
        // Retire la première image de galerie : comme dans le navigateur, sa ligne (valeurs et champ fichier) n'est plus envoyée.
        unset($valeurs['Product']['images'][0], $fichiers['Product']['images'][0]);

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $fichiers);

        self::assertResponseRedirects();
        self::getContainer()->get('doctrine')->getManager()->clear();
        $enBase = self::getContainer()->get(ProductRepository::class)->find($id);
        self::assertCount(1, $enBase->getImages());
        self::assertSame('galerie-test-2.png', $enBase->getImages()->first()->getImageFilename());
    }

    public function testLaListeAfficheLaReferenceEtLaRecherchePasseParLaReference(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        ProductFactory::createOne(['reference' => 'MED-SRC-042', 'name' => 'Instrument sans rapport']);

        $client->request('GET', $this->urlAdmin('product', 'index').'?query=MED-SRC-042');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'MED-SRC-042');
    }

    public function testLaPageDeDetailAfficheLaFicheSansErreur(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produitAvecGalerie(1);
        $id = $produit->getId()->toRfc4122();

        $client->request('GET', $this->urlAdmin('product', 'detail', $id));

        self::assertResponseIsSuccessful();
    }

    /** Produit de test avec N images de galerie (fichiers absents du disque : seule la base est concernée). */
    private function produitAvecGalerie(int $nombre): Product
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $produit = ProductFactory::createOne(['reference' => 'MED-GAL-'.str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT)]);
        for ($i = 1; $i <= $nombre; ++$i) {
            $image = new ProductImage();
            $image->setImageFilename(sprintf('galerie-test-%d.png', $i));
            $image->setPosition($i - 1);
            $image->setAlt('Galerie '.$i);
            $produit->addImage($image);
        }
        $em->flush();
        $em->clear();

        return self::getContainer()->get(ProductRepository::class)->find($produit->getId());
    }
}
