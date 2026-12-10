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

    private function binaire(string $id): string
    {
        return \Symfony\Component\Uid\Uuid::fromString($id)->toBinary();
    }

    private function descriptionEnBase(string $id): string
    {
        return (string) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne(
            'SELECT description FROM product WHERE id = ?',
            [$this->binaire($id)],
        );
    }

    /** Ouvre le formulaire d'édition (GET : émet un jeton) et renvoie [méthode, URL, valeurs, fichiers]. */
    private function ouvrir(KernelBrowser $client, string $id): array
    {
        $crawler = $client->request('GET', $this->urlAdmin('product', 'edit', $id));
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        self::assertNotEmpty($valeurs['Product']['stockAdjustmentToken'] ?? null, 'Le GET doit émettre un jeton.');

        return [$formulaire->getMethod(), $formulaire->getUri(), $valeurs, $formulaire->getPhpFiles()];
    }

    /** @param array{0: string, 1: string, 2: array<string, mixed>, 3: array<string, mixed>} $formulaire */
    private function envoyer(KernelBrowser $client, array $formulaire, array $modifications): void
    {
        [$methode, $uri, $valeurs, $fichiers] = $formulaire;
        foreach ($modifications as $champ => $valeur) {
            $valeurs['Product'][$champ] = $valeur;
        }
        $client->request($methode, $uri, $valeurs, $fichiers);
    }

    private function contenuApresRedirection(KernelBrowser $client): string
    {
        self::assertResponseRedirects();
        $client->followRedirect();

        return (string) $client->getResponse()->getContent();
    }

    private function creerProduit(int $stock = 3): string
    {
        return ProductFactory::createOne(['instrumentType' => InstrumentType::UkuleleSoprano, 'stock' => $stock])->getId()->toRfc4122();
    }

    public function testLeRejeuDuMemeFormulaireNAjusteLeStockQuUneSeuleFois(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->creerProduit();
        $formulaire = $this->ouvrir($client, $id);

        $this->envoyer($client, $formulaire, ['stockAdjustment' => '5', 'description' => 'Première soumission']);
        $contenu = $this->contenuApresRedirection($client);
        self::assertStringNotContainsString('Ajustement de stock ignoré', $contenu, 'La première soumission ne doit pas être avertie.');
        self::assertSame(8, $this->stockEnBase($id));

        $this->envoyer($client, $formulaire, ['stockAdjustment' => '5', 'description' => 'Rejeu du formulaire']);
        $contenu = $this->contenuApresRedirection($client);

        self::assertStringContainsString('Ajustement de stock ignoré', $contenu, 'Le rejeu doit afficher un avertissement.');
        self::assertSame(8, $this->stockEnBase($id), 'Le stock ne doit être ajusté qu\'une seule fois.');
        self::assertSame('Rejeu du formulaire', $this->descriptionEnBase($id), 'Les autres champs sont enregistrés malgré le rejeu.');
    }

    public function testUnJetonAbsentOuForgeAvecAjustementNonNulEstIgnoreAvecAvertissement(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->creerProduit();
        $formulaire = $this->ouvrir($client, $id);

        foreach (['' => 'absent', 'jeton-forge-0123456789' => 'forgé'] as $jeton => $libelle) {
            $this->envoyer($client, $formulaire, ['stockAdjustment' => '4', 'stockAdjustmentToken' => (string) $jeton, 'description' => 'Jeton '.$libelle]);
            $contenu = $this->contenuApresRedirection($client);

            self::assertStringContainsString('Ajustement de stock ignoré', $contenu, sprintf('Jeton %s : avertissement attendu.', $libelle));
            self::assertSame(3, $this->stockEnBase($id), sprintf('Jeton %s : le stock ne doit pas changer.', $libelle));
            self::assertSame('Jeton '.$libelle, $this->descriptionEnBase($id));
        }
    }

    public function testUnAjustementNulSansJetonEstUneEditionNormale(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->creerProduit();
        $formulaire = $this->ouvrir($client, $id);

        $this->envoyer($client, $formulaire, ['stockAdjustment' => '0', 'stockAdjustmentToken' => '', 'description' => 'Sans ajustement']);
        $contenu = $this->contenuApresRedirection($client);

        self::assertStringNotContainsString('Ajustement de stock ignoré', $contenu, 'Sans ajustement, aucun avertissement.');
        self::assertSame(3, $this->stockEnBase($id));
        self::assertSame('Sans ajustement', $this->descriptionEnBase($id));
    }

    public function testUnJetonEmisPourUnAutreProduitEstRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $idA = $this->creerProduit();
        $idB = $this->creerProduit();
        $formulaireA = $this->ouvrir($client, $idA);
        $formulaireB = $this->ouvrir($client, $idB);
        $jetonA = $formulaireA[2]['Product']['stockAdjustmentToken'];

        $this->envoyer($client, $formulaireB, ['stockAdjustment' => '5', 'stockAdjustmentToken' => $jetonA]);
        $contenu = $this->contenuApresRedirection($client);

        self::assertStringContainsString('Ajustement de stock ignoré', $contenu);
        self::assertSame(3, $this->stockEnBase($idB), 'Un jeton lié à un autre produit ne doit pas autoriser l\'ajustement.');
        self::assertSame(3, $this->stockEnBase($idA));

        // Le jeton du produit A reste valable pour A.
        $this->envoyer($client, $formulaireA, ['stockAdjustment' => '5']);
        self::assertResponseRedirects();
        self::assertSame(8, $this->stockEnBase($idA));
    }

    public function testApresUneErreurDeValidationLeJetonSoumisResteUtilisable(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->creerProduit();
        $formulaire = $this->ouvrir($client, $id);

        $this->envoyer($client, $formulaire, ['stockAdjustment' => '-10']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(3, $this->stockEnBase($id));
        self::assertStringContainsString($formulaire[2]['Product']['stockAdjustmentToken'], (string) $client->getResponse()->getContent(), 'Le formulaire réaffiché conserve le jeton soumis.');

        $this->envoyer($client, $formulaire, ['stockAdjustment' => '2']);
        $contenu = $this->contenuApresRedirection($client);

        self::assertStringNotContainsString('Ajustement de stock ignoré', $contenu, 'Le jeton n\'a pas été consommé par la 422.');
        self::assertSame(5, $this->stockEnBase($id));
    }

    public function testUnEchecDuFlushAnnuleLAjustementEtLeJetonRedevientUtilisable(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->creerProduit();
        $formulaire = $this->ouvrir($client, $id);

        // Échec réaliste du flush : un écouteur Doctrine onFlush lève (comme une contrainte ou une panne en base).
        $client->disableReboot();
        $client->catchExceptions(false);
        $ecouteur = new class {
            public function onFlush(): void
            {
                throw new \RuntimeException('Échec simulé du flush.');
            }
        };
        self::getContainer()->get(EntityManagerInterface::class)->getEventManager()->addEventListener('onFlush', $ecouteur);

        try {
            $this->envoyer($client, $formulaire, ['stockAdjustment' => '5', 'description' => 'Ne doit pas être enregistrée']);
            self::fail('L\'exception du flush devait remonter.');
        } catch (\RuntimeException $e) {
            self::assertSame('Échec simulé du flush.', $e->getMessage());
        }

        self::assertSame(3, $this->stockEnBase($id), 'Le stock doit être annulé avec la transaction.');

        // Nouveau noyau (sans l'écouteur) : le même formulaire, donc le même jeton, fonctionne.
        $client->enableReboot();
        $client->catchExceptions(true);
        $this->envoyer($client, $formulaire, ['stockAdjustment' => '5']);
        $contenu = $this->contenuApresRedirection($client);

        self::assertStringNotContainsString('Ajustement de stock ignoré', $contenu, 'Le jeton doit être de nouveau utilisable.');
        self::assertSame(8, $this->stockEnBase($id));
    }

    public function testUnAjustementRefuseParLUpdateConditionnelNEnregistreRienEtNeProvoquePasDe500(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->creerProduit();
        $formulaire = $this->ouvrir($client, $id);

        // Une vente concurrente vide le stock après la validation du formulaire, juste avant l'enregistrement.
        $client->disableReboot();
        $binaire = $this->binaire($id);
        self::getContainer()->get('event_dispatcher')->addListener(
            \EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityUpdatedEvent::class,
            static function () use ($binaire): void {
                self::getContainer()->get(EntityManagerInterface::class)->getConnection()
                    ->executeStatement('UPDATE product SET stock = 0 WHERE id = ?', [$binaire]);
            },
        );

        $this->envoyer($client, $formulaire, ['stockAdjustment' => '-2', 'description' => 'Ne doit pas être enregistrée']);
        $contenu = $this->contenuApresRedirection($client);

        self::assertResponseIsSuccessful('Pas de 500 : redirection puis page affichée.');
        self::assertStringContainsString('Ajustement refusé', $contenu, 'Le flash danger doit expliquer le refus.');
        self::assertSame(0, $this->stockEnBase($id), 'Le stock reste celui de la vente concurrente.');
    }

    /**
     * Non-régression : quand l'UPDATE conditionnel est refusé, EntityManager::wrapInTransaction() fait quand même un flush()
     * avant le commit ; le produit doit avoir été rechargé pour que les autres modifications (ici la description) ne soient
     * pas enregistrées, conformément au flash « rien n'a été enregistré ».
     */
    public function testUnAjustementRefuseParLUpdateConditionnelNEnregistreAucuneAutreModification(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->creerProduit();
        $formulaire = $this->ouvrir($client, $id);
        $descriptionInitiale = $this->descriptionEnBase($id);

        $client->disableReboot();
        $binaire = $this->binaire($id);
        self::getContainer()->get('event_dispatcher')->addListener(
            \EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityUpdatedEvent::class,
            static function () use ($binaire): void {
                self::getContainer()->get(EntityManagerInterface::class)->getConnection()
                    ->executeStatement('UPDATE product SET stock = 0 WHERE id = ?', [$binaire]);
            },
        );

        $this->envoyer($client, $formulaire, ['stockAdjustment' => '-2', 'description' => 'Ne doit pas être enregistrée']);

        self::assertSame($descriptionInitiale, $this->descriptionEnBase($id), 'Rien ne doit être enregistré.');
    }

    public function testLaSessionNeMemorisePasPlusDeVingtJetons(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $id = $this->creerProduit();

        $premier = $this->ouvrir($client, $id);
        for ($i = 0; $i < 20; ++$i) {
            $dernier = $this->ouvrir($client, $id);
        }

        $this->envoyer($client, $premier, ['stockAdjustment' => '5']);
        $contenu = $this->contenuApresRedirection($client);
        self::assertStringContainsString('Ajustement de stock ignoré', $contenu, 'Le plus ancien jeton (21e émis) a été évincé.');
        self::assertSame(3, $this->stockEnBase($id));

        $this->envoyer($client, $dernier, ['stockAdjustment' => '5']);
        self::assertResponseRedirects();
        self::assertSame(8, $this->stockEnBase($id), 'Le jeton le plus récent reste valable.');
    }
}
