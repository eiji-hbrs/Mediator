<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Product;
use App\Entity\ProductImage;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\ProductRepository;
use App\Tests\Support\FichiersImageTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lot 2 (ADR 0004) : galerie, points forts, caractéristiques et ajustement de stock dans le formulaire à onglets.
 * Complète ProductFicheAdminTest : upload réel à l'édition, bornes de position, refus d'upload, non-régression du stock.
 */
final class ProductGalerieAdminTest extends WebTestCase
{
    use Factories;
    use FichiersImageTrait;
    use ResetDatabase;
    use SupportAdminTrait;

    /** @var list<string> */
    private array $uploadsAvant = [];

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

    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        $this->uploadsAvant = $this->listerUploads();

        return $client;
    }

    protected function tearDown(): void
    {
        // Nettoyage même en cas d'échec : seuls les fichiers apparus pendant le test sont supprimés.
        if (is_dir($this->dossierUploads())) {
            foreach (array_diff($this->listerUploads(), $this->uploadsAvant) as $fichier) {
                @unlink($this->dossierUploads().'/'.$fichier);
            }
        }
        $this->nettoyerImages();

        parent::tearDown();
    }

    private function televerse(File $fichier, string $type = 'image/png'): UploadedFile
    {
        return new UploadedFile($fichier->getPathname(), $fichier->getFilename(), $type, null, true);
    }

    /** @return list<string> fichiers apparus dans public/uploads/products depuis le début du test */
    private function nouveauxFichiers(): array
    {
        return array_values(array_diff($this->listerUploads(), $this->uploadsAvant));
    }

    private function produitAvecGalerie(int $nombre, array $attributs = []): Product
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $produit = ProductFactory::createOne($attributs + ['reference' => 'MED-GLR-'.random_int(100, 999)]);
        for ($i = 1; $i <= $nombre; ++$i) {
            $image = (new ProductImage())->setImageFilename(sprintf('galerie-existante-%d.png', $i))->setPosition($i - 1)->setAlt('Galerie '.$i);
            $produit->addImage($image);
        }
        $em->flush();
        // Pas de recul de `updated_at` : le remplacement dans la même seconde doit être détecté (correctif de setImageFile()).
        $em->clear();

        return self::getContainer()->get(ProductRepository::class)->find($produit->getId());
    }

    /**
     * Ouvre l'édition, laisse $modifier changer valeurs et fichiers, soumet.
     *
     * @param callable(array<string, mixed>, array<string, mixed>): array{0: array<string, mixed>, 1: array<string, mixed>} $modifier
     */
    private function soumettreEdition(KernelBrowser $client, string $id, callable $modifier): void
    {
        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        [$valeurs, $fichiers] = $modifier($formulaire->getPhpValues(), $formulaire->getPhpFiles());
        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $fichiers);
    }

    private function recharger(string $id): Product
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(ProductRepository::class)->find($id);
    }

    private function stockEnBase(string $id): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT stock FROM product WHERE id = ?', [Uuid::fromString($id)->toBinary()]);
    }

    public function testAjoutDUneImageDeGalerieALEditionEcritLeFichierSousUnNomGenere(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(1)->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['images'][1] = ['alt' => 'Nouvelle vue', 'position' => '1'];
            $fichiers['Product']['images'][1] = ['imageFile' => ['file' => $this->televerse($this->imagePng(20, 20, 'original-utilisateur.png'))]];

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        $images = $this->recharger($id)->getImages();
        self::assertCount(2, $images, 'La ligne product_image doit être créée.');
        $nouveaux = $this->nouveauxFichiers();
        self::assertCount(1, $nouveaux, 'Un seul fichier doit être écrit.');
        self::assertStringNotContainsString('original-utilisateur', $nouveaux[0], 'Le nom d\'origine ne doit pas être conservé.');
        $noms = array_map(static fn (ProductImage $i): ?string => $i->getImageFilename(), $images->toArray());
        self::assertContains($nouveaux[0], $noms);
    }

    public function testRemplacementDuFichierDUneImageDeGalerieExistante(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(2)->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, function (array $valeurs, array $fichiers): array {
            $fichiers['Product']['images'][0] = ['imageFile' => ['file' => $this->televerse($this->imagePng(30, 30, 'remplacement.png'))]];

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        $images = $this->recharger($id)->getImages();
        self::assertCount(2, $images, 'Le remplacement ne crée pas de ligne supplémentaire.');
        $nouveaux = $this->nouveauxFichiers();
        self::assertCount(1, $nouveaux, 'Le nouveau fichier doit être écrit.');
        $noms = array_map(static fn (ProductImage $i): ?string => $i->getImageFilename(), $images->toArray());
        self::assertContains($nouveaux[0], $noms, 'Le nom de fichier de la ligne remplacée doit pointer vers le nouveau fichier.');
        self::assertNotContains('galerie-existante-1.png', $noms, 'L\'ancien nom doit avoir été remplacé.');
        self::assertContains('galerie-existante-2.png', $noms, 'L\'autre image ne doit pas changer.');
    }

    /** @return iterable<string, array{string, bool, int}> */
    public static function positions(): iterable
    {
        yield 'borne basse 0' => ['0', true, 0];
        yield 'borne haute 99' => ['99', true, 99];
        yield '100 refusé' => ['100', false, 0];
        yield '-1 refusé' => ['-1', false, 0];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('positions')]
    public function testPositionDUneImageDeGalerieAuxBornes(string $saisie, bool $accepte, int $attendue): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(0)->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, function (array $valeurs, array $fichiers) use ($saisie): array {
            $valeurs['Product']['images'][0] = ['alt' => 'Borne', 'position' => $saisie];
            $fichiers['Product']['images'][0] = ['imageFile' => ['file' => $this->televerse($this->imagePng(20, 20, 'borne.png'))]];

            return [$valeurs, $fichiers];
        });

        if ($accepte) {
            self::assertResponseRedirects();
            $images = $this->recharger($id)->getImages();
            self::assertCount(1, $images);
            self::assertSame($attendue, $images->first()->getPosition());
        } else {
            self::assertResponseStatusCodeSame(422);
            self::assertCount(0, $this->recharger($id)->getImages());
            self::assertSame([], $this->nouveauxFichiers(), 'Aucun fichier ne doit être écrit.');
        }
    }

    /**
     * BUG CONNU (signalé au lot 2) : `empty_data => 0` (int) dans ProductImageType n'est pas valide pour IntegerType
     * (la donnée de vue doit être la chaîne '0') ; une position vide donne « Cette valeur n'est pas un entier valide » (422)
     * au lieu de 0. Ce test passera une fois ProductImageType corrigé.
     */
    public function testUnePositionVideDevientZero(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(0)->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['images'][0] = ['alt' => 'Position vide', 'position' => ''];
            $fichiers['Product']['images'][0] = ['imageFile' => ['file' => $this->televerse($this->imagePng(20, 20, 'vide.png'))]];

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects(null, null, 'Une position vide doit valoir 0, pas provoquer une erreur de formulaire.');
        $images = $this->recharger($id)->getImages();
        self::assertCount(1, $images);
        self::assertSame(0, $images->first()->getPosition());
    }

    public function testUneLigneDeGalerieAjouteeSansFichierDonneUneErreur(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(0)->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['images'][0] = ['alt' => 'Sans fichier', 'position' => '0'];

            return [$valeurs, $fichiers];
        });

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Choisissez une image', (string) $client->getResponse()->getContent());
        self::assertCount(0, $this->recharger($id)->getImages());
    }

    /** @return iterable<string, array{string}> */
    public static function fichiersRefuses(): iterable
    {
        yield 'GIF' => ['gif'];
        yield 'faux JPEG contenant du PHP' => ['faux'];
        yield 'PNG de plus de 2 Mo' => ['lourd'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fichiersRefuses')]
    public function testUploadRefuseDansLaGalerieDonne422SansEcrireDeFichier(string $cas): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(0)->getId()->toRfc4122();
        $televerse = match ($cas) {
            'gif' => $this->televerse($this->imageGif(), 'image/gif'),
            'faux' => $this->televerse($this->fichierTexte('faux.jpg'), 'image/jpeg'),
            'lourd' => $this->televerse($this->imageTropLourde()),
        };

        $this->soumettreEdition($client, $id, function (array $valeurs, array $fichiers) use ($televerse): array {
            $valeurs['Product']['images'][0] = ['alt' => 'Refusée', 'position' => '0'];
            $fichiers['Product']['images'][0] = ['imageFile' => ['file' => $televerse]];

            return [$valeurs, $fichiers];
        });

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->nouveauxFichiers(), 'Aucun fichier ne doit être écrit.');
        self::assertCount(0, $this->recharger($id)->getImages());
    }

    public function testPointsFortsEtCaracteristiquesAvecEspacesSeulsSontRetires(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(0)->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, static function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['highlights'] = [
                ['label' => '   ', 'value' => "  \t "],
                ['label' => '  Table  ', 'value' => '  Épicéa  '],
            ];
            $valeurs['Product']['specifications'] = [
                ['label' => ' ', 'value' => ' '],
                ['label' => ' Cordes ', 'value' => ' 6 '],
            ];

            return [$valeurs, $fichiers];
        });

        self::assertResponseRedirects();
        $produit = $this->recharger($id);
        self::assertSame([['label' => 'Table', 'value' => 'Épicéa']], $produit->getHighlights());
        self::assertSame([['label' => 'Cordes', 'value' => '6']], $produit->getSpecifications());
    }

    public function testUnLibelleTropLongDonneUneErreurDeFormulaire(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(0)->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, static function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['highlights'] = [['label' => str_repeat('a', 41), 'value' => 'ok']];

            return [$valeurs, $fichiers];
        });
        self::assertResponseStatusCodeSame(422, 'Un libellé de point fort de 41 caractères doit être refusé.');
        self::assertSame([], $this->recharger($id)->getHighlights());

        $this->soumettreEdition($client, $id, static function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['specifications'] = [['label' => str_repeat('a', 61), 'value' => 'ok']];

            return [$valeurs, $fichiers];
        });
        self::assertResponseStatusCodeSame(422, 'Un libellé de caractéristique de 61 caractères doit être refusé.');
        self::assertSame([], $this->recharger($id)->getSpecifications());
    }

    public function testCreationSansGalerieEstLeCasNominal(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['Product'] = array_merge($valeurs['Product'] ?? [], [
            'reference' => 'MED-NOM-001',
            'name' => 'Ukulélé nominal',
            'brand' => 'Muzikkon',
            'instrumentType' => (string) array_search(InstrumentType::LuthBaroque, InstrumentType::cases(), true),
            'priceInCents' => '120',
            'description' => 'Sans galerie.',
            'isActive' => '1',
            'stock' => '2',
        ]);
        unset($valeurs['Product']['imageFile'], $valeurs['Product']['images']);

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs);

        self::assertResponseRedirects();
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $produit = self::getContainer()->get(ProductRepository::class)->findOneBy(['reference' => 'MED-NOM-001']);
        self::assertInstanceOf(Product::class, $produit);
        self::assertCount(0, $produit->getImages());
        self::assertSame([], $produit->getHighlights());
        self::assertSame([], $this->nouveauxFichiers());
    }

    public function testIndexEtDetailAvecGalerieEtPointsFortsRepondent200(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = $this->produitAvecGalerie(2, ['highlights' => [['label' => 'Table', 'value' => 'Épicéa']], 'specifications' => [['label' => 'Cordes', 'value' => '6']]]);

        $client->request('GET', $this->urlAdmin('product', 'index'));
        self::assertResponseIsSuccessful();

        $client->request('GET', $this->urlAdmin('product', 'detail', $produit->getId()->toRfc4122()));
        self::assertResponseIsSuccessful();
    }

    public function testAjustementDeStockEtModificationDeLaFicheEnMemeTemps(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(0, ['stock' => 5])->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, static function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['stockAdjustment'] = '3';
            $valeurs['Product']['summary'] = 'Nouvelle accroche';
            $valeurs['Product']['highlights'] = [['label' => 'Table', 'value' => 'Cèdre']];

            return [$valeurs, $fichiers];
        });
        self::assertResponseRedirects();
        self::assertSame(8, $this->stockEnBase($id));
        $produit = $this->recharger($id);
        self::assertSame('Nouvelle accroche', $produit->getSummary());
        self::assertSame([['label' => 'Table', 'value' => 'Cèdre']], $produit->getHighlights());

        $this->soumettreEdition($client, $id, static function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['stockAdjustment'] = '-2';

            return [$valeurs, $fichiers];
        });
        self::assertResponseRedirects();
        self::assertSame(6, $this->stockEnBase($id));
    }

    public function testUneFicheInvalideNAppliquePasLAjustementDeStock(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(0, ['stock' => 5])->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, static function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['stockAdjustment'] = '4';
            $valeurs['Product']['highlights'] = array_map(
                static fn (int $i): array => ['label' => 'P'.$i, 'value' => 'V'.$i],
                range(1, 7),
            );

            return [$valeurs, $fichiers];
        });

        self::assertResponseStatusCodeSame(422);
        self::assertSame(5, $this->stockEnBase($id), 'Le stock ne doit pas changer quand la fiche est refusée.');
    }

    public function testCreationEtEditionRefuseesAuRoleUser(): void
    {
        $client = $this->creerClient();
        $id = ProductFactory::createOne()->getId()->toRfc4122();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', $this->urlAdmin('product', 'new'));
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseStatusCodeSame(403);
    }

    public function testCreationEtEditionRedirigentLAnonymeVersLaConnexion(): void
    {
        $client = $this->creerClient();
        $id = ProductFactory::createOne()->getId()->toRfc4122();

        $client->request('GET', $this->urlAdmin('product', 'new'));
        self::assertResponseRedirects('/connexion');

        $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseRedirects('/connexion');
    }

    public function testLaFichePubliqueAfficheCeQuiAEteSaisiAuBackOffice(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->produitAvecGalerie(0)->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, function (array $valeurs, array $fichiers): array {
            $valeurs['Product']['origin'] = 'Atelier de Mirecourt';
            $valeurs['Product']['summary'] = 'Accroche visible publiquement';
            $valeurs['Product']['highlights'] = [['label' => 'Table', 'value' => 'Épicéa alpin']];
            $valeurs['Product']['specifications'] = [['label' => 'Nombre de cordes', 'value' => 'Dix-huit']];
            $valeurs['Product']['isActive'] = '1';
            foreach ([0, 1] as $i) {
                $valeurs['Product']['images'][$i] = ['alt' => 'Vue '.$i, 'position' => (string) $i];
                $fichiers['Product']['images'][$i] = ['imageFile' => ['file' => $this->televerse($this->imagePng(20, 20, "pub-$i.png"))]];
            }

            return [$valeurs, $fichiers];
        });
        self::assertResponseRedirects();
        $produit = $this->recharger($id);
        self::assertCount(2, $produit->getImages());

        $client->request('GET', sprintf('/produit/%s/%s', $id, $produit->getSlug()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.product-origin', 'Atelier de Mirecourt');
        self::assertSelectorTextContains('.product-summary', 'Accroche visible publiquement');
        self::assertSelectorTextContains('.product-highlights', 'Épicéa alpin');
        self::assertSelectorTextContains('.product-specifications', 'Dix-huit');
        self::assertSelectorCount(2, '[data-gallery-target="thumb"]', 'Les deux vignettes de galerie doivent être affichées.');
    }
}
