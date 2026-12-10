<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Message\SendContactMessage;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/** Formulaire de contact (ADR 0004 D10) : envoi asynchrone, piège anti-robot, CSRF, limiteur. */
final class ContactControllerTest extends WebTestCase
{
    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->get('cache.contact_limiter')->clear();

        return $client;
    }

    private function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    /** @param array<string, mixed> $remplacements */
    private function soumettre(KernelBrowser $client, string $ip, array $remplacements = []): void
    {
        $client->setServerParameter('REMOTE_ADDR', $ip);
        $client->request('GET', '/contact');
        $client->submitForm('Envoyer le message', $remplacements + [
            'contact_form[firstName]' => 'Ada',
            'contact_form[lastName]' => 'Lovelace',
            'contact_form[email]' => 'ada@example.test',
            'contact_form[subject]' => 'conseil_harpe',
            'contact_form[message]' => 'Bonjour, je cherche une harpe celtique.',
            'contact_form[consent]' => true,
        ]);
    }

    public function testLaPageSAffiche(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/contact');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="contact_form[email]"]');
        self::assertSelectorExists('header a[aria-current="page"]');
    }

    /** Non-régression (code-review) : des champs obligatoires vides (client sans `required`) donnaient une 500. */
    public function testDesChampsObligatoiresVidesDonnentUne422SansEnvoi(): void
    {
        $client = $this->creerClient();
        $this->soumettre($client, '203.0.113.77', [
            'contact_form[firstName]' => '',
            'contact_form[lastName]' => '',
            'contact_form[email]' => '',
            'contact_form[message]' => '',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Veuillez saisir votre prénom.');
        self::assertCount(0, $this->transport()->getSent());
    }

    public function testUnEnvoiValideRedirigeAvecFlashEtDispatcheLeMessage(): void
    {
        $client = $this->creerClient();
        $this->soumettre($client, '10.1.0.1');

        self::assertResponseRedirects('/contact');
        // À lire avant la requête suivante : le transport en mémoire est réinitialisé à chaque requête.
        $envoyes = $this->transport()->getSent();
        self::assertCount(1, $envoyes);
        $message = $envoyes[0]->getMessage();
        self::assertInstanceOf(SendContactMessage::class, $message);
        self::assertSame('ada@example.test', $message->email);

        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'transmis');
    }

    public function testUnFormulaireInvalideRenvoieUne422SansEnvoi(): void
    {
        $client = $this->creerClient();
        $this->soumettre($client, '10.1.0.2', ['contact_form[message]' => 'court']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[aria-describedby$="_erreurs"]');
        self::assertCount(0, $this->transport()->getSent());
    }

    public function testLeConsentementEstObligatoire(): void
    {
        $client = $this->creerClient();
        $this->soumettre($client, '10.1.0.3', ['contact_form[consent]' => false]);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->transport()->getSent());
    }

    public function testLePiegeRempliSimuleLeSuccesSansEnvoi(): void
    {
        $client = $this->creerClient();
        $this->soumettre($client, '10.1.0.4', ['contact_form[website]' => 'http://spam.example']);

        self::assertResponseRedirects('/contact');
        self::assertCount(0, $this->transport()->getSent());
    }

    public function testUnJetonCsrfInvalideEstRefuse(): void
    {
        $client = $this->creerClient();
        $this->soumettre($client, '10.1.0.5', ['contact_form[_token]' => 'invalide']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->transport()->getSent());
    }

    public function testLeSixiemeMessageValideEstLimiteEn429(): void
    {
        $client = $this->creerClient();
        for ($i = 1; $i <= 5; ++$i) {
            $this->soumettre($client, '10.1.0.6');
            self::assertResponseRedirects('/contact', null, sprintf('Message n°%d.', $i));
            self::assertCount(1, $this->transport()->getSent(), sprintf('Message n°%d dispatché.', $i));
            $client->restart();
        }

        $this->soumettre($client, '10.1.0.6');

        self::assertResponseStatusCodeSame(429);
        self::assertCount(0, $this->transport()->getSent(), 'Le message limité n\'est pas dispatché.');
    }

    public function testLesFormulairesInvalidesNeConsommentPasLeQuota(): void
    {
        $client = $this->creerClient();
        for ($i = 1; $i <= 6; ++$i) {
            $this->soumettre($client, '10.1.0.7', ['contact_form[email]' => 'pas-un-email']);
            self::assertResponseStatusCodeSame(422);
            $client->restart();
        }

        $this->soumettre($client, '10.1.0.7');

        self::assertResponseRedirects('/contact');
        self::assertCount(1, $this->transport()->getSent(), 'Le quota est intact : le message valide passe.');
    }
}
