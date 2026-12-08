<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Entity\Product;
use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Cas limites et non-régressions des composants Live du panier. */
final class CartComponentsEdgeCasesTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private function produit(int $prix = 12050, int $stock = 5, bool $actif = true): Product
    {
        return ProductFactory::createOne([
            'instrumentType' => InstrumentType::UkuleleSoprano,
            'priceInCents' => $prix,
            'stock' => $stock,
            'isActive' => $actif,
        ]);
    }

    public function testLeCompteurRefleteLAjoutAuPanier(): void
    {
        $client = self::createClient();
        $produit = $this->produit();

        $compteur = $this->createLiveComponent('CartCounter', [], $client);
        self::assertStringContainsString('>0</span>', (string) $compteur->render());

        $bouton = $this->createLiveComponent('AddToCartButton', ['productId' => $produit->getId()->toRfc4122()], $client);
        $bouton->set('quantity', '3');
        $bouton->call('add');

        // Le navigateur re-rend le compteur à réception de « cart:updated » : nouveau rendu, même session.
        $compteur = $this->createLiveComponent('CartCounter', [], $client);
        self::assertStringContainsString('>3</span>', (string) $compteur->render(), 'Le compteur doit afficher 3 articles.');
    }

    public function testUnProduitDesactiveDisparaitDuPanierEtLeSousTotalEstRecalcule(): void
    {
        $client = self::createClient();
        $a = $this->produit(prix: 10000);
        $b = $this->produit(prix: 5000);

        foreach ([$a, $b] as $produit) {
            $this->createLiveComponent('AddToCartButton', ['productId' => $produit->getId()->toRfc4122()], $client)->call('add');
        }

        $panier = $this->createLiveComponent('CartLive', [], $client);
        self::assertStringContainsString('150,00', (string) $panier->render());

        $em = $client->getContainer()->get('doctrine')->getManager();
        $em->find(Product::class, $a->getId())->setIsActive(false);
        $em->flush();

        $rendu = (string) $this->createLiveComponent('CartLive', [], $client)->render();
        self::assertStringNotContainsString('150,00', $rendu, 'Le sous-total doit être recalculé.');
        self::assertStringContainsString('50,00', $rendu);
        self::assertSame(1, substr_count($rendu, 'Retirer '), 'La ligne du produit désactivé doit disparaître.');
    }

    public function testUnProduitSupprimeDisparaitDuPanier(): void
    {
        $client = self::createClient();
        $produit = $this->produit();

        $this->createLiveComponent('AddToCartButton', ['productId' => $produit->getId()->toRfc4122()], $client)->call('add');
        $panier = $this->createLiveComponent('CartLive', [], $client);
        self::assertSame(1, substr_count((string) $panier->render(), 'Retirer '));

        $em = $client->getContainer()->get('doctrine')->getManager();
        $em->remove($em->find(Product::class, $produit->getId()));
        $em->flush();

        self::assertStringContainsString('Votre panier est vide', (string) $this->createLiveComponent('CartLive', [], $client)->render());
    }

    /** @return iterable<string, array{string}> */
    public static function quantitesInvalides(): iterable
    {
        yield 'vide' => [''];
        yield 'texte' => ['abc'];
        yield 'négative' => ['-4'];
        yield 'zéro' => ['0'];
        yield 'décimale' => ['2.5'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('quantitesInvalides')]
    public function testUneQuantiteInvalideNeProvoquePasDErreurEtAjouteUnExemplaire(string $saisie): void
    {
        $client = self::createClient();
        $produit = $this->produit();

        $bouton = $this->createLiveComponent('AddToCartButton', ['productId' => $produit->getId()->toRfc4122()], $client);
        $bouton->set('quantity', $saisie);
        $bouton->call('add');

        self::assertStringContainsString('Ajouté au panier', (string) $bouton->render());
        $rendu = (string) $this->createLiveComponent('CartLive', [], $client)->render();
        self::assertSame(1, substr_count($rendu, 'Retirer '));
    }

    public function testUnUuidInvalideOuInconnuNEntraineAucuneErreur(): void
    {
        $client = self::createClient();
        $produit = $this->produit();
        $this->createLiveComponent('AddToCartButton', ['productId' => $produit->getId()->toRfc4122()], $client)->call('add');

        $panier = $this->createLiveComponent('CartLive', [], $client);
        $inconnu = '0199a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

        foreach (['pas-un-uuid', '', $inconnu] as $id) {
            $panier->call('increment', ['id' => $id]);
            $panier->call('decrement', ['id' => $id]);
            $panier->call('remove', ['id' => $id]);
        }

        self::assertSame(1, substr_count((string) $panier->render(), 'Retirer '), 'Le panier existant doit rester intact.');
    }

    public function testUneQuantiteSaisieSuperieureAuPlafondEstPlafonnee(): void
    {
        $client = self::createClient();
        $produit = $this->produit(stock: 50);
        $id = $produit->getId()->toRfc4122();

        $this->createLiveComponent('AddToCartButton', ['productId' => $id], $client)->call('add');
        $panier = $this->createLiveComponent('CartLive', [], $client);
        $panier->set('quantities', [$id => '999']);

        self::assertStringContainsString('Quantité limitée à 10', (string) $panier->render());
        self::assertSame([$id => CartService::MAX_QUANTITY_PER_LINE], $panier->component()->quantities);
    }

    public function testUneSaisieNonNumeriqueDansLePanierEstIgnoree(): void
    {
        $client = self::createClient();
        $produit = $this->produit();
        $id = $produit->getId()->toRfc4122();

        $this->createLiveComponent('AddToCartButton', ['productId' => $id], $client)->call('add');
        $panier = $this->createLiveComponent('CartLive', [], $client);
        $panier->set('quantities', [$id => 'abc']);

        self::assertSame(1, substr_count((string) $panier->render(), 'Retirer '));
    }

    public function testLeSousTotalAfficheEstExactEnCentimes(): void
    {
        $client = self::createClient();
        $a = $this->produit(prix: 1999);
        $b = $this->produit(prix: 33333);

        $this->createLiveComponent('AddToCartButton', ['productId' => $a->getId()->toRfc4122()], $client)->call('add');
        $bouton = $this->createLiveComponent('AddToCartButton', ['productId' => $b->getId()->toRfc4122()], $client);
        $bouton->set('quantity', '3');
        $bouton->call('add');

        $rendu = (string) $this->createLiveComponent('CartLive', [], $client)->render();

        // 1999 + 3 x 33333 = 101998 centimes, soit 1 019,98 (séparateur de milliers variable)
        self::assertMatchesRegularExpression('/1\D{0,8}019,98/u', $rendu);
    }

    public function testLaSessionNeContientQueDesUuidEtDesEntiers(): void
    {
        $client = self::createClient();
        $produit = $this->produit();
        $id = $produit->getId()->toRfc4122();

        $bouton = $this->createLiveComponent('AddToCartButton', ['productId' => $id], $client);
        $bouton->call('add');
        $this->createLiveComponent('CartLive', [], $client)->call('increment', ['id' => $id]);

        $contenu = $client->getRequest()->getSession()->get('cart');

        self::assertSame([$id => 2], $contenu, 'La session ne doit contenir que uuid => quantité.');
    }

    public function testAucunAppelFetchOuXhrManuelDansLesAssets(): void
    {
        $racine = \dirname(__DIR__, 2).'/assets';
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));
        $fautifs = [];
        $analyses = 0;

        foreach ($iterateur as $fichier) {
            $chemin = str_replace('\\', '/', $fichier->getPathname());
            if (str_contains($chemin, '/assets/vendor/') || str_ends_with($chemin, '/assets/controllers.json') || !$fichier->isFile()) {
                continue;
            }
            ++$analyses;
            $contenu = (string) file_get_contents($chemin);
            if (1 === preg_match('/\bfetch\s*\(|XMLHttpRequest/', $contenu)) {
                $fautifs[] = $chemin;
            }
        }

        self::assertGreaterThan(0, $analyses, 'Aucun fichier analysé dans assets/.');
        self::assertSame([], $fautifs, 'Le panier doit passer par Symfony UX Live, pas par fetch()/XMLHttpRequest manuel.');
    }
}
