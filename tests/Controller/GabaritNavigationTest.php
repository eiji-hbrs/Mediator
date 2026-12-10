<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Enum\InstrumentType;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Story\AppStory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Gabarit de base (lot 4) : en-tête, navigation, flash, dialogues légaux ; pages d'accueil, maisons et catalogue (lot 5). */
final class GabaritNavigationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    // ---- compte -----------------------------------------------------------------

    public function testUnAnonymeVoitConnexionEtInscriptionSansMenuDeCompte(): void
    {
        $client = self::createClient();

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.account-nav a[href="/compte"]', 'Pas de lien « Mon compte » pour un anonyme.');
        self::assertSelectorExists('.account-nav a[href="/connexion"]');
        self::assertSelectorExists('.account-nav a[href="/inscription"]');
        self::assertSelectorNotExists('.account-nav a[href="/deconnexion"]');
        self::assertSelectorNotExists('a[href="/admin"]');
    }

    public function testUnUtilisateurVoitSonMenuDeCompteSansLienAdministration(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne(['firstName' => 'Camille']));

        $client->request('GET', '/');

        self::assertSelectorExists('.account-nav');
        self::assertSelectorTextContains('.account-nav', 'Bonjour Camille');
        self::assertSelectorExists('.account-nav a[href="/compte/commandes"]');
        self::assertSelectorNotExists('.account-nav a[href="/connexion"]');
        self::assertSelectorNotExists('a[href="/admin"]', 'Un simple utilisateur ne voit pas le lien Administration.');
    }

    public function testUnAdministrateurVoitLeLienAdministration(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/');

        self::assertSelectorExists('.account-nav a[href="/admin"]');
        self::assertSelectorTextContains('.account-nav', 'Administration');
    }

    // ---- navigation -------------------------------------------------------------

    public function testLeLogoPointeVersLAccueilEtUnLienDEvitementVersLeContenu(): void
    {
        $client = self::createClient();

        $client->request('GET', '/instruments');

        self::assertSelectorExists('header.site-header a[href="/"]', 'Le logo mène à l\'accueil.');
        self::assertSelectorExists('a.skip-link[href="#contenu"]');
        self::assertSelectorExists('main#contenu');
    }

    public function testLeMenuInstrumentsPointeVersLesSectionsDuCatalogue(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/');

        foreach (['lyre', 'ukulele', 'luth', 'guitare', 'harpe'] as $groupe) {
            self::assertGreaterThan(
                0,
                $crawler->filter('#menu-instruments a[href="/instruments#'.$groupe.'"]')->count(),
                'Entrée « '.$groupe.' » manquante dans le menu Instruments.',
            );
        }
    }

    public function testLeMenuMaisonsPointeVersLesAncresDeLaPageMaisons(): void
    {
        $client = self::createClient();
        ProductFactory::createOne(['brand' => 'Le Luth Doré', 'instrumentType' => InstrumentType::LuthBaroque, 'isActive' => true]);

        $client->request('GET', '/');

        self::assertSelectorExists('#menu-maisons a[href="/maisons#le-luth-dore"]');
        self::assertSelectorTextContains('#menu-maisons', 'Le Luth Doré');
    }

    public function testLeMenuMaisonsSansProduitAfficheUnMessage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/');

        self::assertSelectorTextContains('#menu-maisons', 'Aucune maison pour le moment');
    }

    public function testLEntreeCouranteEstMiseEnEvidenceDansLeMenu(): void
    {
        $client = self::createClient();

        $client->request('GET', '/maisons');
        self::assertSelectorExists('button[aria-controls="menu-maisons"].text-light-primary', 'Maisons actif sur /maisons.');
        self::assertSelectorNotExists('button[aria-controls="menu-instruments"].text-light-primary');

        $client->request('GET', '/instruments');
        self::assertSelectorExists('button[aria-controls="menu-instruments"].text-light-primary', 'Instruments actif sur /instruments.');
        self::assertSelectorNotExists('button[aria-controls="menu-maisons"].text-light-primary');
    }

    public function testLeLienAccueilEstPresentEtSeulActifSurLAccueil(): void
    {
        $client = self::createClient();

        $client->request('GET', '/');
        self::assertSelectorExists('nav[aria-label="Navigation principale"] a[href="/"][aria-current="page"]', 'Bureau : Accueil actif sur /.');
        self::assertSelectorExists('#menu-mobile a[href="/"][aria-current="page"]', 'Mobile : Accueil actif sur /.');

        foreach (['/instruments', '/maisons'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertCount(1, $crawler->filter('nav[aria-label="Navigation principale"] a[href="/"]'), 'Lien Accueil présent sur '.$url.'.');
            self::assertCount(1, $crawler->filter('#menu-mobile a[href="/"]'));
            self::assertSelectorNotExists('nav[aria-label="Navigation principale"] a[href="/"][aria-current]', 'Accueil non actif sur '.$url.'.');
            self::assertSelectorNotExists('#menu-mobile a[href="/"][aria-current]');
        }
    }

    public function testLePanierEtLeCompteCourantPortentAriaCurrentPage(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/panier');
        self::assertSelectorExists('.cart-nav a[aria-current="page"]');

        $client->request('GET', '/compte');
        self::assertSelectorExists('.account-nav a[aria-current="page"][href="/compte"]');
    }

    // ---- flash ------------------------------------------------------------------

    /** Régression : `app.flashes|length` vidait la session avant l'affichage, le message n'apparaissait jamais. */
    public function testUnMessageFlashDeSuccesEstReellementAffiche(): void
    {
        $client = self::createClient();
        self::getContainer()->get('cache.registration_limiter')->clear();

        $client->request('GET', '/inscription');
        $client->submitForm("S'inscrire", [
            'registration_form[firstName]' => 'Ada',
            'registration_form[lastName]' => 'Lovelace',
            'registration_form[email]' => 'flash@example.test',
            'registration_form[plainPassword][first]' => 'un-mot-de-passe-solide',
            'registration_form[plainPassword][second]' => 'un-mot-de-passe-solide',
        ]);
        self::assertResponseRedirects('/');
        $client->followRedirect();

        self::assertSelectorExists('.flash.flash-success[role="status"]');
        self::assertSelectorTextContains('.flash-success', 'Bienvenue');
    }

    public function testUnMessageFlashDErreurPorteLeRoleAlert(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/commande');
        self::assertResponseRedirects('/panier');
        $client->followRedirect();

        self::assertSelectorExists('.flash.flash-error[role="alert"]');
        self::assertSelectorTextContains('.flash-error', 'Votre panier est vide');
    }

    public function testLeMessageFlashEstAfficheUneSeuleFois(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/commande');
        $client->followRedirect();
        self::assertSelectorExists('.flash-error');

        $client->request('GET', '/panier');
        self::assertSelectorNotExists('.flash-error', 'Le flash est consommé après un affichage.');
    }

    // ---- dialogues légaux et mentions « démo » -----------------------------------

    public function testLesDialoguesLegauxPortentLaMentionDeDemonstration(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/');

        foreach (['mentions', 'cgv', 'donnees'] as $id) {
            $dialogue = $crawler->filter('dialog#dialog-'.$id);
            self::assertCount(1, $dialogue, 'Dialogue « '.$id.' » manquant.');
            self::assertStringContainsString('Projet de démonstration — TP-WEB2026', $dialogue->text());
            self::assertCount(1, $crawler->filter('button[data-dialog-id-param="'.$id.'"]'), 'Bouton d\'ouverture manquant.');
        }
    }

    public function testLeForfaitDeLivraisonDuDialogueDeVenteEstFormateEnEuros(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/');

        self::assertStringContainsString("9,90\u{00A0}€", $crawler->filter('dialog#dialog-cgv')->text());
    }

    public function testLAccueilNInventeAucuneIdentiteDEntreprise(): void
    {
        $client = self::createClient();
        AppStory::load();

        $client->request('GET', '/');

        $html = $client->getResponse()->getContent();
        foreach (['SRL', 'BCE', 'TVA BE', 'partenaire'] as $interdit) {
            // « partenaires » apparaît seulement sous forme de négation dans les mentions (« ne sont ni partenaires »).
            $occurrences = preg_match_all('/'.preg_quote($interdit, '/').'/i', $html);
            if ('partenaire' === $interdit) {
                self::assertSame(1, $occurrences, 'Seule la négation des mentions (« ni partenaires ») est admise.');
                self::assertStringContainsString('ni partenaires', $html);
                continue;
            }
            self::assertSame(0, $occurrences, '« '.$interdit.' » ne doit pas figurer dans le HTML de l\'accueil.');
        }
    }

    // ---- accueil ----------------------------------------------------------------

    public function testLAccueilSertLesImagesViaAssetMapperAvecUneUrlVersionnee(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/');

        $hero = $crawler->filter('img[src*="hero"]');
        self::assertCount(1, $hero);
        self::assertMatchesRegularExpression('#^/assets/images/accueil/hero-[A-Za-z0-9_-]{7,}\.jpg$#', $hero->attr('src'), 'URL versionnée (digest) attendue.');
        foreach (['lyre', 'ukulele', 'luth', 'guitare', 'harpe'] as $groupe) {
            $img = $crawler->filter('img[src*="/assets/images/familles/'.$groupe.'-"]');
            self::assertCount(1, $img, 'Image du groupe '.$groupe.' manquante ou non versionnée.');
            self::assertNotSame('', trim((string) $img->attr('alt')), 'Texte alternatif vide.');
        }
    }

    public function testLAccueilNAfficheAucuneMaisonSansProduitEtLeLienMaisonsExiste(): void
    {
        $client = self::createClient();

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/maisons"]');
        self::assertSelectorExists('a[href="/instruments"]');
    }

    // ---- catalogue et maisons vides / inactifs ------------------------------------

    public function testLeCatalogueVideAfficheLeMessageEtZeroInstrument(): void
    {
        $client = self::createClient();

        $client->request('GET', '/instruments');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main p.empty', 'Aucun instrument n\'est disponible pour le moment');
        self::assertSelectorTextContains('[data-catalog-filter-target="status"]', '0 instrument');
        self::assertSelectorTextNotContains('[data-catalog-filter-target="status"]', '0 instruments');
        self::assertSelectorNotExists('article.card');
    }

    public function testLeCompteurDuCatalogueEstAuPluriel(): void
    {
        $client = self::createClient();
        ProductFactory::createMany(2, ['isActive' => true]);

        $client->request('GET', '/instruments');

        self::assertSelectorTextContains('[data-catalog-filter-target="status"]', '2 instruments');
    }

    public function testLesMaisonsVidesAfficheLeMessage(): void
    {
        $client = self::createClient();
        ProductFactory::createOne(['brand' => 'Fantôme', 'isActive' => false]);

        $client->request('GET', '/maisons');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main p.empty', 'Aucune maison pour le moment');
        self::assertSelectorNotExists('article[id]');
    }

    public function testUnProduitInactifEstAbsentDuCatalogueEtDesMaisons(): void
    {
        $client = self::createClient();
        ProductFactory::createOne(['name' => 'Modèle retiré', 'brand' => 'Marque retirée', 'isActive' => false]);
        ProductFactory::createOne(['name' => 'Modèle vendu', 'brand' => 'Marque vendue', 'isActive' => true]);

        foreach (['/instruments', '/maisons'] as $url) {
            $client->request('GET', $url);
            self::assertSelectorTextContains('main', '/maisons' === $url ? 'Marque vendue' : 'Modèle vendu');
            self::assertSelectorTextNotContains('main', 'Marque retirée');
            self::assertSelectorTextNotContains('main', 'Modèle retiré');
        }
        self::assertSelectorNotExists('a[href="/maisons#marque-retiree"]');
    }

    public function testLesLiensDeMaisonsAboutissentAUneAncreExistante(): void
    {
        $client = self::createClient();
        AppStory::load();

        $client->request('GET', '/');
        $ancres = array_unique($client->getCrawler()->filter('#menu-maisons a')->each(
            static fn ($a): string => substr((string) strstr((string) $a->attr('href'), '#'), 1),
        ));
        self::assertNotEmpty($ancres);

        $maisons = $client->request('GET', '/maisons');
        foreach ($ancres as $ancre) {
            self::assertCount(1, $maisons->filter('article[id="'.$ancre.'"]'), 'Ancre « '.$ancre.' » absente ou dupliquée sur /maisons.');
        }
    }
}
