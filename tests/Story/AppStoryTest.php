<?php

declare(strict_types=1);

namespace App\Tests\Story;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\InstrumentFamily;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Story\AppStory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AppStoryTest extends KernelTestCase
{
    use ResetDatabase;

    public function testLaStoryChargeLesComptesDeDemo(): void
    {
        AppStory::load();

        self::assertSame(
            2 + AppStory::NB_CLIENTS_ALEATOIRES,
            UserFactory::repository()->count(),
            "Le nombre total d'utilisateurs est incorrect.",
        );

        $admin = UserFactory::repository()->findOneBy(['email' => AppStory::ADMIN_EMAIL]);
        $client = UserFactory::repository()->findOneBy(['email' => AppStory::CLIENT_EMAIL]);
        self::assertInstanceOf(User::class, $admin, 'Le compte administrateur de démo est absent.');
        self::assertInstanceOf(User::class, $client, 'Le compte client de démo est absent.');
        self::assertContains('ROLE_ADMIN', $admin->getRoles(), "L'administrateur doit avoir ROLE_ADMIN.");
        self::assertNotContains('ROLE_ADMIN', $client->getRoles(), 'Le client ne doit pas avoir ROLE_ADMIN.');

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertNotSame(UserFactory::DEFAULT_PASSWORD, $admin->getPassword(), 'Le mot de passe ne doit pas être stocké en clair.');
        self::assertTrue($hasher->isPasswordValid($admin, UserFactory::DEFAULT_PASSWORD), "Le mot de passe haché de l'admin est invalide.");
        self::assertTrue($hasher->isPasswordValid($client, UserFactory::DEFAULT_PASSWORD), 'Le mot de passe haché du client est invalide.');
    }

    public function testLaStoryChargeUnCatalogueVarie(): void
    {
        AppStory::load();

        self::assertSame(
            AppStory::NB_PRODUITS,
            ProductFactory::repository()->count(),
            sprintf('Le catalogue de démo doit contenir %d produits.', AppStory::NB_PRODUITS),
        );

        foreach (InstrumentFamily::cases() as $famille) {
            self::assertGreaterThan(
                0,
                ProductFactory::repository()->count(['instrumentFamily' => $famille]),
                sprintf('Aucun produit pour la famille « %s ».', $famille->label()),
            );
        }

        self::assertGreaterThan(0, ProductFactory::repository()->count(['stock' => 0]), 'Il faut au moins un produit en rupture.');
        self::assertGreaterThan(0, ProductFactory::repository()->count(['isActive' => false]), 'Il faut au moins un produit inactif.');
        self::assertSame(
            0,
            ProductFactory::repository()->count(['imageFilename' => null]),
            'Aucun produit de démo ne doit rester sans image principale.',
        );
    }

    public function testChaqueSousTypeADesProduits(): void
    {
        AppStory::load();

        foreach (InstrumentType::cases() as $type) {
            self::assertGreaterThan(
                0,
                ProductFactory::repository()->count(['instrumentType' => $type]),
                sprintf('Aucun produit pour le sous-type « %s ».', $type->label()),
            );
        }
    }

    public function testFamilleEtMarqueSontCoherentesAvecLeSousType(): void
    {
        AppStory::load();

        foreach (ProductFactory::repository()->findAll() as $produit) {
            self::assertInstanceOf(Product::class, $produit);
            $type = $produit->getInstrumentType();
            self::assertNotNull($type, sprintf('« %s » n\'a pas de sous-type.', $produit->getName()));
            self::assertSame($type->family(), $produit->getInstrumentFamily(), sprintf('Famille incohérente pour « %s ».', $produit->getName()));
            self::assertContains(
                $produit->getBrand(),
                ProductFactory::brandsFor($type),
                sprintf('La marque « %s » n\'est pas prévue pour « %s ».', $produit->getBrand(), $type->label()),
            );
            self::assertNotSame('À renseigner', $produit->getBrand(), sprintf('« %s » a une marque non renseignée.', $produit->getName()));
        }
    }

    public function testToutesLesMarquesDuFichierSontUtilisees(): void
    {
        AppStory::load();

        $attendues = [];
        foreach (InstrumentType::cases() as $type) {
            foreach (ProductFactory::brandsFor($type) as $marque) {
                $attendues[$marque] = true;
            }
        }
        $utilisees = [];
        foreach (ProductFactory::repository()->findAll() as $produit) {
            $utilisees[$produit->getBrand()] = true;
        }

        foreach (array_keys($attendues) as $marque) {
            self::assertArrayHasKey($marque, $utilisees, sprintf('La marque « %s » n\'est utilisée par aucun produit.', $marque));
        }
    }

    /**
     * Le fichier projet liste les marques par famille (lyres, ukulélés, luths) ou par sous-type
     * (guitares, basse, harpes) : on vérifie chaque couple au niveau où le fichier le définit.
     */
    public function testChaqueCoupleSousTypeMarqueEstRepresente(): void
    {
        AppStory::load();

        $parFamille = [];
        $parType = [];
        foreach (ProductFactory::repository()->findAll() as $produit) {
            $type = $produit->getInstrumentType();
            self::assertNotNull($type, sprintf('« %s » n\'a pas de sous-type.', $produit->getName()));
            $parFamille[$type->family()->value.'|'.$produit->getBrand()] = true;
            $parType[$type->value.'|'.$produit->getBrand()] = true;
        }

        foreach (InstrumentFamily::cases() as $famille) {
            $types = array_filter(InstrumentType::cases(), static fn (InstrumentType $t): bool => $t->family() === $famille);
            $listes = array_map(static fn (InstrumentType $t): array => ProductFactory::brandsFor($t), $types);
            $marquesIdentiques = 1 === count(array_unique(array_map('serialize', $listes)));

            foreach ($types as $type) {
                foreach (ProductFactory::brandsFor($type) as $marque) {
                    if ($marquesIdentiques) {
                        self::assertArrayHasKey(
                            $famille->value.'|'.$marque,
                            $parFamille,
                            sprintf('Aucun produit pour le couple famille « %s » × « %s ».', $famille->label(), $marque),
                        );
                    } else {
                        self::assertArrayHasKey(
                            $type->value.'|'.$marque,
                            $parType,
                            sprintf('Aucun produit pour le couple « %s » × « %s ».', $type->label(), $marque),
                        );
                    }
                }
            }
        }
    }

    public function testLesImagesReferenceesExistentSurLeDisque(): void
    {
        AppStory::load();

        $dossier = self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products/';
        foreach (ProductFactory::repository()->findAll() as $produit) {
            self::assertInstanceOf(Product::class, $produit);
            if (null === $produit->getImageFilename()) {
                continue;
            }
            self::assertFileExists($dossier.$produit->getImageFilename(), sprintf('Image manquante pour « %s ».', $produit->getName()));
        }
    }

    public function testChaqueProduitADesReferencesUniquesAuBonFormat(): void
    {
        AppStory::load();

        $codes = [
            'lyre' => 'LYR', 'ukulele' => 'UKU', 'luth' => 'LUT', 'guitare_classique' => 'GCL',
            'guitare_electrique' => 'GEL', 'basse' => 'BAS', 'harpe' => 'HAR',
        ];
        $vues = [];
        foreach (ProductFactory::repository()->findAll() as $produit) {
            self::assertInstanceOf(Product::class, $produit);
            $reference = $produit->getReference();
            self::assertMatchesRegularExpression('/^MED-[A-Z]{3}-\d{3}$/', $reference, sprintf('Format de référence invalide pour « %s ».', $produit->getName()));
            self::assertStringStartsWith(
                'MED-'.$codes[$produit->getInstrumentFamily()->value].'-',
                $reference,
                sprintf('Le code de « %s » ne correspond pas à sa famille.', $produit->getName()),
            );
            self::assertArrayNotHasKey($reference, $vues, sprintf('Référence en double : %s.', $reference));
            $vues[$reference] = true;
        }
        self::assertCount(AppStory::NB_PRODUITS, $vues, 'Chaque produit doit avoir sa référence.');
    }

    public function testChaqueProduitRespecteLesLimitesEtEstValide(): void
    {
        AppStory::load();

        $validateur = self::getContainer()->get(ValidatorInterface::class);
        foreach (ProductFactory::repository()->findAll() as $produit) {
            self::assertInstanceOf(Product::class, $produit);
            $erreurs = $validateur->validate($produit);
            self::assertCount(0, $erreurs, sprintf('« %s » est invalide : %s', $produit->getName(), (string) $erreurs));
            self::assertLessThanOrEqual(200, mb_strlen((string) $produit->getSummary()), sprintf('Résumé trop long pour « %s ».', $produit->getName()));
            self::assertLessThanOrEqual(Product::MAX_HIGHLIGHTS, count($produit->getHighlights()));
            self::assertLessThanOrEqual(Product::MAX_SPECIFICATIONS, count($produit->getSpecifications()));
            self::assertLessThanOrEqual(Product::MAX_GALLERY_IMAGES, $produit->getImages()->count());
            if ([] !== $produit->getSpecifications()) {
                self::assertGreaterThanOrEqual(5, count($produit->getSpecifications()), sprintf('« %s » : 5 caractéristiques au moins.', $produit->getName()));
                self::assertLessThanOrEqual(8, count($produit->getSpecifications()), sprintf('« %s » : 8 caractéristiques au plus.', $produit->getName()));
            }
        }
    }

    public function testUnProduitActifSansPointsFortsNiCaracteristiquesIllustreLEtatVide(): void
    {
        AppStory::load();

        $vides = array_filter(
            ProductFactory::repository()->findBy(['isActive' => true]),
            static fn (Product $p): bool => [] === $p->getHighlights() && [] === $p->getSpecifications(),
        );
        self::assertNotEmpty($vides, 'Il faut au moins un produit actif sans points forts ni caractéristiques.');
    }

    public function testLesGaleriesSontDuBonTypeEtLesFichiersExistent(): void
    {
        AppStory::load();

        $dossier = self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products/';
        $sansGalerie = 0;
        $avecGalerie = 0;
        foreach (ProductFactory::repository()->findAll() as $produit) {
            self::assertInstanceOf(Product::class, $produit);
            $images = $produit->getImages();
            if (0 === $images->count()) {
                ++$sansGalerie;
                continue;
            }
            ++$avecGalerie;
            self::assertNotNull($produit->getImageFilename(), sprintf('« %s » a une galerie sans image principale.', $produit->getName()));
            $positions = [];
            foreach ($images as $image) {
                $nom = (string) $image->getImageFilename();
                self::assertStringStartsWith(
                    'demo-galerie-'.$produit->getInstrumentType()?->value.'-',
                    $nom,
                    sprintf('Image de galerie « %s » d\'un autre type que « %s ».', $nom, $produit->getName()),
                );
                self::assertFileExists($dossier.$nom, sprintf('Fichier de galerie manquant pour « %s ».', $produit->getName()));
                self::assertNotSame('', (string) $image->getAlt(), sprintf('Texte alternatif manquant pour « %s ».', $produit->getName()));
                $positions[] = $image->getPosition();
            }
            self::assertSame(range(0, count($positions) - 1), $positions, sprintf('Positions de galerie non contiguës pour « %s ».', $produit->getName()));
        }

        self::assertGreaterThan(0, $avecGalerie, 'Il faut des produits avec galerie.');
        self::assertGreaterThan(0, $sansGalerie, 'Il faut au moins un produit sans galerie.');
    }

    public function testLImagePrincipaleEstUnePhotoDuSousTypeSansDoublonDansLaGalerie(): void
    {
        AppStory::load();

        $dossier = self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products/';
        foreach (ProductFactory::repository()->findAll() as $produit) {
            self::assertInstanceOf(Product::class, $produit);
            $principale = $produit->getImageFilename();
            self::assertNotNull($principale, sprintf('« %s » doit avoir une image principale.', $produit->getName()));
            self::assertStringStartsWith('demo-galerie-', $principale, sprintf('« %s » : photo Stitch attendue, pas une vignette générée.', $produit->getName()));
            self::assertFileExists($dossier.$principale, sprintf('Image principale manquante pour « %s ».', $produit->getName()));
            $type = $produit->getInstrumentType();
            self::assertNotNull($type);

            $attendue = match (true) {
                InstrumentType::UkuleleBaryton === $type => 'ukulele_tenor-face2',
                InstrumentType::HarpeCeltique === $type => 'harpe_celtique-profil',
                in_array($type, [InstrumentType::GuitareClassique, InstrumentType::LuthRenaissance, InstrumentType::UkuleleConcert], true) => $type->value.'-detail',
                default => $type->value.'-face',
            };
            self::assertSame(
                sprintf('demo-galerie-%s.jpg', $attendue),
                $principale,
                sprintf('L\'image principale de « %s » doit être « %s ».', $produit->getName(), $attendue),
            );
            foreach ($produit->getImages() as $image) {
                self::assertNotSame($principale, $image->getImageFilename(), sprintf('Doublon image principale/galerie pour « %s ».', $produit->getName()));
            }
        }
    }

    public function testAucunProduitDeDemoNEstSansImage(): void
    {
        AppStory::load();

        self::assertCount(0, ProductFactory::repository()->findBy(['imageFilename' => null]), 'Aucun produit de démo ne doit être sans image.');
    }

    public function testAucunProduitInactifNEstCasse(): void
    {
        AppStory::load();

        $inactifs = ProductFactory::repository()->findBy(['isActive' => false]);
        self::assertNotEmpty($inactifs, 'Il faut au moins un produit inactif.');
        $dossier = self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products/';
        foreach ($inactifs as $produit) {
            self::assertInstanceOf(Product::class, $produit);
            self::assertNotSame('', $produit->getReference(), sprintf('« %s » n\'a pas de référence.', $produit->getName()));
            foreach ($produit->getGalleryFilenames() as $nom) {
                self::assertFileExists($dossier.$nom, sprintf('Fichier manquant pour le produit inactif « %s ».', $produit->getName()));
            }
        }
    }

    public function testLaStoryNeCreeAucuneCommande(): void
    {
        AppStory::load();

        $nombre = self::getContainer()->get('doctrine')->getRepository(Order::class)->count([]);
        self::assertSame(0, $nombre, 'Le statut ne doit passer que par le workflow : aucune commande de démo attendue.');
    }
}
