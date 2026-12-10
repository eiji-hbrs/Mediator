<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Stock en back-office : en édition, lecture seule + ajustement relatif atomique (pas d'écrasement d'une vente concurrente). */
final class ProductStockAdminTest extends WebTestCase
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

    private function stockEnBase(string $id): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne(
            'SELECT stock FROM product WHERE id = ?',
            [\Symfony\Component\Uid\Uuid::fromString($id)->toBinary()],
        );
    }

    /** @param array<string, string> $modifications valeurs à remplacer dans Product[...] */
    private function soumettreEdition(KernelBrowser $client, string $id, array $modifications, ?callable $entreTemps = null): void
    {
        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();

        if (null !== $entreTemps) {
            $entreTemps();
        }

        foreach ($modifications as $champ => $valeur) {
            $valeurs['Product'][$champ] = $valeur;
        }
        $client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs, $formulaire->getPhpFiles());
    }

    public function testScenarioDeCourseLeStockVenduEntreTempsNEstPasEcrase(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 3])->getId()->toRfc4122();

        // Le formulaire est ouvert à stock 3 ; une vente ramène le stock à 1 avant la soumission.
        $this->soumettreEdition(
            $client,
            $id,
            ['description' => 'Nouvelle description soumise après la vente'],
            fn () => self::getContainer()->get(EntityManagerInterface::class)->getConnection()
                ->executeStatement('UPDATE product SET stock = 1 WHERE id = ?', [\Symfony\Component\Uid\Uuid::fromString($id)->toBinary()]),
        );

        self::assertResponseRedirects();
        self::assertSame(1, $this->stockEnBase($id), 'Le stock vendu entre-temps ne doit pas être écrasé par la valeur périmée du formulaire.');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertSame('Nouvelle description soumise après la vente', self::getContainer()->get(ProductRepository::class)->find($id)->getDescription());
    }

    public function testAjustementPositifAjouteAuStock(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 3])->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, ['stockAdjustment' => '5']);

        self::assertResponseRedirects();
        self::assertSame(8, $this->stockEnBase($id), 'Un ajustement de +5 sur un stock de 3 doit donner 8.');
    }

    public function testAjustementNegatifRetireDuStock(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 3])->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, ['stockAdjustment' => '-2']);

        self::assertResponseRedirects();
        self::assertSame(1, $this->stockEnBase($id));
    }

    public function testAjustementTropNegatifEstRefuseEn422AvecStockInchange(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 3])->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, ['stockAdjustment' => '-10']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Ajustement refusé', (string) $client->getResponse()->getContent());
        self::assertSame(3, $this->stockEnBase($id), 'Un ajustement refusé ne doit pas modifier le stock.');
    }

    public function testAjustementAuDessusDuPlafondEstRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 99_999])->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, ['stockAdjustment' => '2']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(99_999, $this->stockEnBase($id));
    }

    public function testAjustementVideOuNulNeChangeRien(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 3])->getId()->toRfc4122();

        $this->soumettreEdition($client, $id, ['stockAdjustment' => '']);
        self::assertResponseRedirects();
        $this->soumettreEdition($client, $id, ['stockAdjustment' => '0']);
        self::assertResponseRedirects();

        self::assertSame(3, $this->stockEnBase($id));
    }

    public function testLeChampStockEstDesactiveEnEditionEtUneSaisieDirecteEstIgnoree(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => 3])->getId()->toRfc4122();

        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="Product[stock]"][disabled]'), 'Le champ stock doit être désactivé en édition.');
        self::assertCount(1, $crawler->filter('input[name="Product[stockAdjustment]"]'), 'Le champ d\'ajustement doit être présent en édition.');

        // Un POST forgé avec une saisie directe du stock ne doit rien changer.
        $this->soumettreEdition($client, $id, ['stock' => '99']);
        self::assertSame(3, $this->stockEnBase($id), 'La saisie directe du stock en édition doit être ignorée.');
    }

    public function testALaCreationLeStockEstSaisissableDirectementSansAjustement(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $crawler = $client->request('GET', $this->urlAdmin('product', 'new'));
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="Product[stock]"]:not([disabled])'), 'Le stock doit être saisissable à la création.');
        self::assertCount(0, $crawler->filter('[name="Product[stockAdjustment]"]'), 'Pas d\'ajustement à la création.');
    }
}
