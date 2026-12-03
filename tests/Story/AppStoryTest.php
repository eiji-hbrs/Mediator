<?php

declare(strict_types=1);

namespace App\Tests\Story;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\InstrumentFamily;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Story\AppStory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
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

        $total = ProductFactory::repository()->count();
        self::assertGreaterThanOrEqual(30, $total, 'Le catalogue doit contenir au moins 30 produits.');
        self::assertLessThanOrEqual(40, $total, 'Le catalogue ne doit pas dépasser 40 produits.');

        foreach (InstrumentFamily::cases() as $famille) {
            self::assertGreaterThan(
                0,
                ProductFactory::repository()->count(['instrumentFamily' => $famille]),
                sprintf('Aucun produit pour la famille « %s ».', $famille->label()),
            );
        }

        self::assertGreaterThan(0, ProductFactory::repository()->count(['stock' => 0]), 'Il faut au moins un produit en rupture.');
        self::assertGreaterThan(0, ProductFactory::repository()->count(['isActive' => false]), 'Il faut au moins un produit inactif.');
        self::assertGreaterThan(0, ProductFactory::repository()->count(['imageFilename' => null]), 'Il faut au moins un produit sans image.');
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

    public function testLaStoryNeCreeAucuneCommande(): void
    {
        AppStory::load();

        $nombre = self::getContainer()->get('doctrine')->getRepository(Order::class)->count([]);
        self::assertSame(0, $nombre, 'Le statut ne doit passer que par le workflow : aucune commande de démo attendue.');
    }
}
