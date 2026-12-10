<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Factory\UserFactory;
use App\Message\PayOrder;
use App\Tests\Controller\Admin\SupportAdminTrait;
use App\Tests\Service\SupportCommandeTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lot 7 de l'étape 14 (ADR 0004 D15) : habillage des pages existantes sans régression
 * (confirmation Stimulus du back-office, thème de formulaire accessible, bouton mot de passe, paiement factice).
 */
final class HabillageLot7Test extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportAdminTrait;
    use SupportCommandeTrait;

    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        self::getContainer()->get('cache.registration_limiter')->clear();
        self::getContainer()->get('cache.contact_limiter')->clear();

        return $client;
    }

    /** Vérifie que chaque aria-describedby d'un champ pointe vers un élément existant de la page. */
    private function assertDescribedByResolu(Crawler $page, string $contexte): void
    {
        $champs = $page->filter('[aria-invalid="true"]');
        self::assertGreaterThan(0, $champs->count(), $contexte.' : au moins un champ doit être marqué aria-invalid.');
        foreach ($champs as $noeud) {
            $ids = preg_split('/\s+/', trim($noeud->getAttribute('aria-describedby')), -1, PREG_SPLIT_NO_EMPTY);
            self::assertNotEmpty($ids, $contexte.' : un champ invalide doit avoir aria-describedby.');
            foreach ($ids as $id) {
                self::assertCount(1, $page->filter('[id="'.$id.'"]'), $contexte.' : l\'élément #'.$id.' référencé par aria-describedby doit exister.');
            }
        }
    }

    // --- Back-office ---

    /** @return array{0: KernelBrowser, 1: Order} */
    private function detailCommande(bool $payee): array
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $commande = $this->commandeEnAttente([[$this->produitDeTest(), 1]]);
        if ($payee) {
            self::getContainer()->get(MessageBusInterface::class)->dispatch(new PayOrder($commande->getId()->toRfc4122(), 'fake', 'PAY-TEST'));
            self::getContainer()->get(EntityManagerInterface::class)->refresh($commande);
        }
        $client->request('GET', $this->urlAdmin('order', 'detail', $commande->getId()->toRfc4122()));
        self::assertResponseIsSuccessful();

        return [$client, $commande];
    }

    private function formTransition(KernelBrowser $client, Order $commande, string $transition): Crawler
    {
        $url = self::getContainer()->get('router')->generate('admin_order_apply_transition', [
            'id' => $commande->getId()->toRfc4122(),
            'transition' => $transition,
        ]);

        return $client->getCrawler()->filter('form[action="'.$url.'"]');
    }

    public function testAnnulerDemandeUneConfirmationStimulusSansOnsubmit(): void
    {
        [$client, $commande] = $this->detailCommande(false);
        $form = $this->formTransition($client, $commande, 'cancel');
        self::assertCount(1, $form, 'Le formulaire « cancel » doit être présent.');
        self::assertSame('confirm', $form->attr('data-controller'));
        self::assertNotSame('', trim((string) $form->attr('data-confirm-message-value')), 'Le message de confirmation ne doit pas être vide.');
        self::assertFalse($form->getNode(0)->hasAttribute('onsubmit'), 'Plus d\'onsubmit inline.');
        self::assertStringNotContainsString('onsubmit=', (string) $client->getResponse()->getContent(), 'Aucun onsubmit sur la page.');
    }

    public function testRembourserDemandeUneConfirmationEtExpedierNonSansOnsubmit(): void
    {
        [$client, $commande] = $this->detailCommande(true);
        $refund = $this->formTransition($client, $commande, 'refund');
        self::assertCount(1, $refund, 'Le formulaire « refund » doit être présent.');
        self::assertSame('confirm', $refund->attr('data-controller'));
        self::assertNotSame('', trim((string) $refund->attr('data-confirm-message-value')));
        self::assertFalse($refund->getNode(0)->hasAttribute('onsubmit'));

        $ship = $this->formTransition($client, $commande, 'ship');
        self::assertCount(1, $ship, 'Le formulaire « ship » doit être présent.');
        self::assertFalse($ship->getNode(0)->hasAttribute('data-controller'), 'Expédier ne demande pas de confirmation.');
        self::assertFalse($ship->getNode(0)->hasAttribute('data-confirm-message-value'));
        self::assertFalse($ship->getNode(0)->hasAttribute('onsubmit'));
        self::assertStringNotContainsString('onsubmit=', (string) $client->getResponse()->getContent(), 'Aucun onsubmit sur la page.');
    }

    public function testLeBackOfficeChargeLImportmapAdminSansLeCssTailwind(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertMatchesRegularExpression('#<script type="importmap"[^>]*>.*admin.*</script>#s', $html, 'L\'importmap doit contenir l\'entrée « admin ».');
        self::assertMatchesRegularExpression('#import\s+(\'|")admin(\'|")#', $html, 'Le point d\'entrée « admin » doit être importé.');
        self::assertStringContainsString('stimulus', strtolower($html), 'Stimulus doit être chargé dans le back-office.');
        // L'importmap référence l'entrée « app.css » (carte des modules) mais seule l'entrée « admin » est importée.
        self::assertSame(0, $client->getCrawler()->filter('link[rel="stylesheet"][href*="/assets/styles/"], link[rel="stylesheet"][href*="tailwind"]')->count(), 'Le CSS Tailwind de l\'application ne doit pas être chargé dans EasyAdmin.');
        self::assertDoesNotMatchRegularExpression('#import\s+[\'"](app|tailwind)[\'"]#', $html, 'Le point d\'entrée « app » ne doit pas être importé dans le back-office.');
        self::assertStringContainsString('/bundles/easyadmin/', $html, 'EasyAdmin garde son propre thème.');
    }

    // --- Thème de formulaire : aria-invalid / aria-describedby ---

    public function testInscriptionInvalideRelieLesErreursAuxChamps(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/inscription');
        $client->submitForm("S'inscrire", [
            'registration_form[firstName]' => '',
            'registration_form[lastName]' => 'Lovelace',
            'registration_form[email]' => 'ada@example.test',
            'registration_form[plainPassword][first]' => 'un-mot-de-passe-solide',
            'registration_form[plainPassword][second]' => 'un-mot-de-passe-solide',
        ]);

        self::assertResponseStatusCodeSame(422);
        $page = $client->getCrawler();
        $this->assertDescribedByResolu($page, 'Inscription');
        self::assertSame('true', $page->filter('#registration_form_firstName')->attr('aria-invalid'));
        self::assertCount(0, $page->filter('#registration_form_lastName[aria-invalid="true"]'), 'Un champ valide n\'est pas invalide.');
        self::assertCount(0, $page->filter('#registration_form_email[aria-invalid="true"]'));
    }

    public function testContactInvalideRelieLesErreursAuxChamps(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/contact');
        $client->submitForm('Envoyer le message', [
            'contact_form[firstName]' => 'Ada',
            'contact_form[lastName]' => 'Lovelace',
            'contact_form[email]' => 'ada@example.test',
            'contact_form[subject]' => 'conseil_harpe',
            'contact_form[message]' => 'court',
            'contact_form[consent]' => true,
        ]);

        self::assertResponseStatusCodeSame(422);
        $page = $client->getCrawler();
        $this->assertDescribedByResolu($page, 'Contact');
        self::assertSame('true', $page->filter('#contact_form_message')->attr('aria-invalid'));
        self::assertCount(0, $page->filter('#contact_form_firstName[aria-invalid="true"]'));
        self::assertCount(0, $page->filter('#contact_form_email[aria-invalid="true"]'));
    }

    public function testCheckoutInvalideRelieLesErreursAuxChamps(): void
    {
        $client = $this->creerClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $produit = $this->produitDeTest();
        $client->request('GET', '/panier');
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($client->getCookieJar()->get('MOCKSESSID')->getValue());
        $session->start();
        $session->set('cart', [$produit->getId()->toRfc4122() => 1]);
        $session->save();

        $client->request('GET', '/commande');
        $client->submitForm('Confirmer la commande', [
            'checkout_form[fullName]' => '',
            'checkout_form[street]' => '1 rue des Luths',
            'checkout_form[postalCode]' => '75001',
            'checkout_form[city]' => 'Paris',
            'checkout_form[countryCode]' => 'FR',
        ]);

        self::assertResponseStatusCodeSame(422);
        $page = $client->getCrawler();
        $this->assertDescribedByResolu($page, 'Checkout');
        self::assertSame('true', $page->filter('#checkout_form_fullName')->attr('aria-invalid'));
        self::assertCount(0, $page->filter('#checkout_form_street[aria-invalid="true"]'));
    }

    public function testFormulairesNeufsSansChampInvalide(): void
    {
        $client = $this->creerClient();
        foreach (['/inscription', '/contact'] as $url) {
            $client->request('GET', $url);
            self::assertSelectorNotExists('[aria-invalid="true"]', $url.' : aucun champ invalide au premier affichage.');
        }
    }

    /** Un champ valide ne doit porter AUCUN attribut aria-invalid / aria-describedby, pas même vide. */
    public function testChampsValidesSansAttributsAriaVides(): void
    {
        $client = $this->creerClient();
        foreach (['/inscription', '/contact'] as $url) {
            $client->request('GET', $url);
            self::assertSelectorNotExists('[aria-invalid]', $url.' : pas d\'attribut aria-invalid sur un champ valide.');
            self::assertSelectorNotExists('[aria-describedby=""]', $url.' : pas d\'aria-describedby vide.');
        }
    }

    // --- Mot de passe, connexion, inscription ---

    public function testBoutonAfficherMotDePasseSurConnexionEtInscription(): void
    {
        $client = $this->creerClient();
        foreach (['/connexion', '/inscription'] as $url) {
            $page = $client->request('GET', $url);
            self::assertGreaterThan(0, $page->filter('[data-controller="password-toggle"]')->count(), $url.' : contrôleur password-toggle attendu.');
            $bouton = $page->filter('[data-controller="password-toggle"] button[data-password-toggle-target="button"]')->first();
            self::assertSame('button', $bouton->attr('type'));
            self::assertNotSame('', trim((string) $bouton->attr('aria-label')), $url.' : aria-label attendu.');
            self::assertSame('false', $bouton->attr('aria-pressed'), $url.' : aria-pressed attendu.');
        }
        $client->request('GET', '/inscription');
        self::assertCount(2, $client->getCrawler()->filter('[data-controller="password-toggle"]'), 'Un bouton par champ mot de passe.');
    }

    public function testConnexionEnErreurRelieLeMessageAuxChamps(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/connexion');
        $client->submitForm('Se connecter', ['_username' => 'inconnu@example.test', '_password' => 'mauvais']);
        $client->followRedirect();

        self::assertSelectorExists('#erreur-connexion');
        self::assertSelectorExists('#username[aria-describedby="erreur-connexion"]');
        self::assertSelectorExists('#password[aria-describedby="erreur-connexion"]');
        self::assertSelectorExists('#username[aria-invalid="true"]');
    }

    public function testConnexionLienMotDePasseOublieVersContactSansSouvenirDeMoi(): void
    {
        $client = $this->creerClient();
        $page = $client->request('GET', '/connexion');

        self::assertCount(1, $page->filter('a[href="/contact"]:contains("Mot de passe oublié")'));
        self::assertSelectorNotExists('input[name="_remember_me"]');
        self::assertStringNotContainsStringIgnoringCase('se souvenir', (string) $client->getResponse()->getContent());
    }

    public function testInscriptionNAAucunChampAjoute(): void
    {
        $client = $this->creerClient();
        $page = $client->request('GET', '/inscription');

        $noms = [];
        foreach ($page->filter('form[name="registration_form"] input, form[name="registration_form"] select, form[name="registration_form"] textarea')->each(static fn (Crawler $n) => [$n->attr('name'), $n->attr('type')]) as [$nom, $type]) {
            if (null !== $nom && 'submit' !== $type && 'button' !== $type) {
                $noms[] = $nom;
            }
        }
        sort($noms);
        $attendus = [
            'registration_form[_token]',
            'registration_form[email]',
            'registration_form[firstName]',
            'registration_form[lastName]',
            'registration_form[plainPassword][first]',
            'registration_form[plainPassword][second]',
        ];
        sort($attendus);
        self::assertSame($attendus, $noms, 'L\'inscription ne doit contenir que prénom, nom, email, mot de passe x2 et le jeton.');
    }

    // --- Paiement factice ---

    public function testPaiementFacticeExposeLesTroisActionsAttendues(): void
    {
        $client = $this->creerClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);
        $commande = $this->commandeEnAttenteDe($user);

        $page = $client->request('GET', '/commande/'.$commande->getId()->toRfc4122().'/paiement-factice');
        self::assertResponseIsSuccessful();

        $valeurs = $page->filter('form button[name="outcome"]')->each(static fn (Crawler $b) => $b->attr('value'));
        sort($valeurs);
        self::assertSame(['abandon', 'failure', 'success'], $valeurs, 'Les trois boutons succès, échec et abandon doivent soumettre les bonnes valeurs.');
        self::assertSame(1, $page->filter('form input[name="_token"]')->count(), 'Un jeton CSRF doit accompagner le formulaire.');
    }

    private function commandeEnAttenteDe(\App\Entity\User $user): Order
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $order = new Order($user, new \App\Entity\ShippingAddress('Ada Lovelace', '1 rue des Luths', '75001', 'Paris', 'FR'), 990);
        $order->addItem(\App\Entity\OrderItem::fromProduct($order, $this->produitDeTest(), 1));
        self::getContainer()->get('state_machine.order_process')->apply($order, 'submit');
        $em->persist($order);
        $em->flush();

        return $order;
    }

    // --- Panier Live : crochets du rendu habillé ---

    public function testRenduDuPanierConserveLesCrochetsLive(): void
    {
        $client = $this->creerClient();
        $client->loginUser(UserFactory::createOne());
        $produit = $this->produitDeTest();
        $id = $produit->getId()->toRfc4122();
        $client->request('GET', '/panier');
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($client->getCookieJar()->get('MOCKSESSID')->getValue());
        $session->start();
        $session->set('cart', [$id => 2]);
        $session->save();

        $page = $client->request('GET', '/panier');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('input[data-model="on(change)|quantities['.$id.']"]'), 'Saisie de quantité liée au modèle Live.');
        foreach (['increment', 'decrement', 'remove'] as $action) {
            self::assertCount(1, $page->filter('[data-action="live#action"][data-live-action-param="'.$action.'"][data-live-id-param="'.$id.'"]'), 'Action Live « '.$action.' » attendue.');
        }
        self::assertCount(1, $page->filter('[data-action="live#action"][data-live-action-param="clear"]'), 'Action « vider » attendue.');
    }

    public function testRenduDuBoutonDAjoutConserveLeModeleEtLAction(): void
    {
        $client = $this->creerClient();
        $produit = $this->produitDeTest();
        $page = $client->request('GET', sprintf('/produit/%s/%s', $produit->getId()->toRfc4122(), $produit->getSlug()));

        self::assertCount(1, $page->filter('.add-to-cart input[data-model="quantity"]'));
        self::assertCount(1, $page->filter('.add-to-cart [data-action="live#action"][data-live-action-param="add"]'));
    }
}
