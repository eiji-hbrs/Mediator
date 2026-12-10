<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Uploads d'image du back-office (CLAUDE.md §5.1) : type, taille, nom de fichier.
 * Parcours réel : formulaire d'édition EasyAdmin avec son jeton CSRF.
 */
final class ProductUploadTest extends WebTestCase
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
        $this->dossierTemporaire = dirname(__DIR__, 3).'/var/upload-test-'.bin2hex(random_bytes(6));
        mkdir($this->dossierTemporaire, 0777, true);
    }

    protected function tearDown(): void
    {
        // Nettoyage même en cas d'échec : on supprime uniquement les fichiers apparus pendant le test.
        if ([] !== $this->fichiersAvant || is_dir($this->dossierUploads())) {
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

    private function creerPng(string $nom = 'photo.png'): string
    {
        $chemin = $this->dossierTemporaire.'/'.$nom;
        $image = imagecreatetruecolor(20, 20);
        imagepng($image, $chemin);

        return $chemin;
    }

    /**
     * Soumet le formulaire d'édition réel avec le fichier donné.
     * Le nom d'origine envoyé par le « navigateur » peut différer du nom sur disque.
     */
    private function soumettre(KernelBrowser $client, string $id, string $chemin, string $nomOriginal, string $mime): void
    {
        $this->vieillir($id);
        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();

        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $fichiers = $formulaire->getPhpFiles();
        $fichiers['Product']['imageFile']['file'] = new UploadedFile($chemin, $nomOriginal, $mime, null, true);

        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $fichiers);
        // Le test lit l'état en base : on vide l'identity map du test.
        self::getContainer()->get('doctrine')->getManager()->clear();
    }

    /**
     * Antidate updatedAt : la colonne est à la seconde ; un produit créé et modifié dans la même
     * seconde ne verrait aucun changement (voir compte rendu, remarque sur l'édition « image seule »).
     */
    private function vieillir(string $id): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->createQuery('UPDATE '.Product::class.' p SET p.updatedAt = :d WHERE p.id = :id')
            ->setParameter('d', new \DateTimeImmutable('-1 day'), 'datetime_immutable')
            ->setParameter('id', $id, 'uuid')
            ->execute();
        $em->clear();
    }

    public function testImageValideEstEnregistreeAvecUnNomGenere(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['imageFilename' => 'ancien.jpg']);
        $id = $produit->getId()->toRfc4122();

        $this->soumettre($client, $id, $this->creerPng(), 'ma-photo-perso.png', 'image/png');

        $nouveaux = array_values(array_diff($this->listerUploads(), $this->fichiersAvant));
        self::assertCount(1, $nouveaux, 'Un seul fichier doit avoir été écrit.');
        $nom = $nouveaux[0];

        $enBase = self::getContainer()->get(ProductRepository::class)->find($id);
        self::assertSame($nom, $enBase->getImageFilename(), 'imageFilename doit pointer le fichier écrit.');
        self::assertNotSame('ancien.jpg', $enBase->getImageFilename());
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_.-]+\.png$/', $nom, 'Nom sûr, extension cohérente avec le contenu.');
    }

    public function testFichierPhpRenommeEnJpgEstRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['imageFilename' => 'ancien.jpg']);
        $id = $produit->getId()->toRfc4122();
        $chemin = $this->dossierTemporaire.'/faux.jpg';
        file_put_contents($chemin, '<?php echo 1;');

        $this->soumettre($client, $id, $chemin, 'faux.jpg', 'image/jpeg');

        self::assertResponseStatusCodeSame(422);
        self::assertSame($this->fichiersAvant, $this->listerUploads(), 'Aucun fichier ne doit être écrit.');
        self::assertSame('ancien.jpg', self::getContainer()->get(ProductRepository::class)->find($id)->getImageFilename());
    }

    public function testSvgEstRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['imageFilename' => 'ancien.jpg']);
        $id = $produit->getId()->toRfc4122();
        $chemin = $this->dossierTemporaire.'/dessin.svg';
        file_put_contents($chemin, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>');

        $this->soumettre($client, $id, $chemin, 'dessin.svg', 'image/svg+xml');

        self::assertResponseStatusCodeSame(422);
        self::assertSame($this->fichiersAvant, $this->listerUploads(), 'Aucun fichier ne doit être écrit.');
        self::assertSame('ancien.jpg', self::getContainer()->get(ProductRepository::class)->find($id)->getImageFilename());
    }

    public function testImageDepassantDeuxMoEstRefusee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne(['imageFilename' => 'ancien.jpg']);
        $id = $produit->getId()->toRfc4122();
        $chemin = $this->creerPng('grosse.png');
        // PNG valide suivi de bourrage : reste une image lisible mais dépasse 2 Mo.
        file_put_contents($chemin, str_repeat("\0", 2 * 1024 * 1024 + 1024), FILE_APPEND);

        $this->soumettre($client, $id, $chemin, 'grosse.png', 'image/png');

        self::assertResponseStatusCodeSame(422);
        self::assertSame($this->fichiersAvant, $this->listerUploads(), 'Aucun fichier ne doit être écrit.');
        self::assertSame('ancien.jpg', self::getContainer()->get(ProductRepository::class)->find($id)->getImageFilename());
    }

    /** Refus attendu : 422, aucun fichier écrit, image précédente conservée. */
    private function assertImageRefusee(KernelBrowser $client, string $id): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame($this->fichiersAvant, $this->listerUploads(), 'Aucun fichier ne doit être écrit.');
        self::assertSame('ancien.jpg', self::getContainer()->get(ProductRepository::class)->find($id)->getImageFilename());
    }

    public function testImageTropLargeEstRefusee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['imageFilename' => 'ancien.jpg'])->getId()->toRfc4122();
        $chemin = $this->dossierTemporaire.'/large.png';
        imagepng(imagecreatetruecolor(4001, 10), $chemin);

        $this->soumettre($client, $id, $chemin, 'large.png', 'image/png');

        $this->assertImageRefusee($client, $id);
    }

    public function testImageDeDimensionsEnormesMaisLegereEstRefusee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['imageFilename' => 'ancien.jpg'])->getId()->toRfc4122();
        $chemin = $this->dossierTemporaire.'/enorme.png';
        // PNG monochrome 30 000 x 30 000 construit à la main : quelques Ko une fois compressé,
        // sans allouer l'image en mémoire (une bombe de décompression).
        $this->ecrirePngMonochrome($chemin, 30000, 30000);
        self::assertLessThan(2 * 1024 * 1024, filesize($chemin));

        $this->soumettre($client, $id, $chemin, 'enorme.png', 'image/png');

        $this->assertImageRefusee($client, $id);
    }

    public function testImageTronqueeEstRefusee(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['imageFilename' => 'ancien.jpg'])->getId()->toRfc4122();
        $chemin = $this->dossierTemporaire.'/tronquee.png';
        // Image réaliste (bruit) tronquée à mi-chemin : l'en-tête est lisible, les données non.
        $image = imagecreatetruecolor(300, 300);
        for ($i = 0; $i < 3000; ++$i) {
            imagesetpixel($image, random_int(0, 299), random_int(0, 299), random_int(0, 0xFFFFFF));
        }
        imagepng($image, $chemin, 0);
        file_put_contents($chemin, substr((string) file_get_contents($chemin), 0, (int) (filesize($chemin) / 2)));

        $this->soumettre($client, $id, $chemin, 'tronquee.png', 'image/png');

        $this->assertImageRefusee($client, $id);
    }

    /** Écrit un PNG 1 bit uniforme sans jamais construire l'image en mémoire. */
    private function ecrirePngMonochrome(string $chemin, int $largeur, int $hauteur): void
    {
        $morceau = static fn (string $type, string $donnees): string => pack('N', strlen($donnees)).$type.$donnees.pack('N', crc32($type.$donnees));
        $octetsParLigne = intdiv($largeur + 7, 8) + 1;
        $deflate = deflate_init(ZLIB_ENCODING_DEFLATE);
        $flux = '';
        $ligne = str_repeat("\0", $octetsParLigne);
        for ($y = 0; $y < $hauteur; ++$y) {
            $flux .= deflate_add($deflate, $ligne, ZLIB_NO_FLUSH);
        }
        $flux .= deflate_add($deflate, '', ZLIB_FINISH);

        file_put_contents($chemin, "\x89PNG\r\n\x1a\n"
            .$morceau('IHDR', pack('NNCCCCC', $largeur, $hauteur, 1, 0, 0, 0, 0))
            .$morceau('IDAT', $flux)
            .$morceau('IEND', ''));
    }

    /** @return iterable<string, array{string}> */
    public static function nomsHostiles(): iterable
    {
        yield 'traversée de répertoire' => ['../../evil.png'];
        yield 'espaces et accents' => ['Ma guitare été (copie).png'];
        yield 'double extension' => ['evil.php.png'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nomsHostiles')]
    public function testNomDeFichierHostileDonneUnNomStockeSur(string $nomHostile): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $produit = ProductFactory::createOne();
        $id = $produit->getId()->toRfc4122();

        $this->soumettre($client, $id, $this->creerPng(), $nomHostile, 'image/png');

        $nouveaux = array_values(array_diff($this->listerUploads(), $this->fichiersAvant));
        self::assertCount(1, $nouveaux, 'Le fichier doit être stocké dans le dossier prévu, et nulle part ailleurs.');
        $nom = $nouveaux[0];
        self::assertStringNotContainsString('..', $nom);
        self::assertStringNotContainsString('/', $nom);
        self::assertStringNotContainsString('\\', $nom);
        self::assertStringNotContainsString(' ', $nom);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_.-]+\.png$/', $nom);
        self::assertFileDoesNotExist($this->dossierUploads().'/../../evil.png');
        self::assertSame($nom, self::getContainer()->get(ProductRepository::class)->find($id)->getImageFilename());
    }

    /**
     * Le nom stocké est opaque (Base64Namer) : le nom fourni par l'utilisateur
     * n'apparaît ni en base ni dans l'URL publique.
     */
    public function testNomStockeNeReprendPasLeNomOriginal(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne()->getId()->toRfc4122();

        $this->soumettre($client, $id, $this->creerPng(), 'ma-photo-perso.png', 'image/png');

        $nom = (string) self::getContainer()->get(ProductRepository::class)->find($id)->getImageFilename();
        self::assertStringNotContainsString('ma-photo', $nom);
        self::assertStringNotContainsString('perso', $nom);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{24}\.png$/', $nom);
    }
}
