<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/** Contact : champs inconnus, objet hors liste, absence de persistance, rendu de la page. */
final class ContactSecuriteEtRenduTest extends WebTestCase
{
    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->get('cache.contact_limiter')->clear();

        return $client;
    }

    private function envoyes(): int
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return count($transport->getSent());
    }

    /** @return array<string, mixed> valeurs POST valides, jeton CSRF compris */
    private function valeurs(KernelBrowser $client, string $ip): array
    {
        $client->setServerParameter('REMOTE_ADDR', $ip);
        $crawler = $client->request('GET', '/contact');

        return ['contact_form' => [
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'email' => 'ada@example.test',
            'subject' => 'conseil_harpe',
            'message' => 'Bonjour, je cherche une harpe celtique.',
            'consent' => '1',
            'website' => '',
            '_token' => $crawler->filter('input[name="contact_form[_token]"]')->attr('value'),
        ]];
    }

    public function testUnObjetInconnuRenvoieUne422SansEnvoi(): void
    {
        $client = $this->creerClient();
        $valeurs = $this->valeurs($client, '10.2.0.1');
        $valeurs['contact_form']['subject'] = 'objet_invente';
        $client->request('POST', '/contact', $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->envoyes());
    }

    public function testLesValeursPostValidesFonctionnentSansModification(): void
    {
        $client = $this->creerClient();
        $valeurs = $this->valeurs($client, '10.2.0.2');
        $client->request('POST', '/contact', $valeurs);

        self::assertResponseRedirects('/contact');
        self::assertSame(1, $this->envoyes());
    }

    public function testUnChampNonMappeHorsPiegeEstRefuse(): void
    {
        $client = $this->creerClient();
        $valeurs = $this->valeurs($client, '10.2.0.3');
        $valeurs['contact_form']['to'] = 'victime@example.test';
        $client->request('POST', '/contact', $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->envoyes(), 'Un champ supplémentaire invalide le formulaire.');
    }

    public function testUnEnvoiNEcritRienEnBase(): void
    {
        $client = $this->creerClient();
        /** @var Connection $cnx */
        $cnx = self::getContainer()->get('doctrine')->getConnection();
        $compter = static function () use ($cnx): array {
            $comptes = [];
            foreach ($cnx->createSchemaManager()->listTableNames() as $table) {
                $comptes[$table] = (int) $cnx->fetchOne('SELECT COUNT(*) FROM `'.$table.'`');
            }

            return $comptes;
        };

        $avant = $compter();
        $client->request('POST', '/contact', $this->valeurs($client, '10.2.0.4'));
        self::assertResponseRedirects('/contact');
        self::assertSame(1, $this->envoyes());

        self::assertSame($avant, $compter(), 'Aucune table ne doit changer après un envoi de contact.');
        foreach (array_keys($avant) as $table) {
            self::assertStringNotContainsString('contact', $table, 'Aucune table de contact.');
        }
    }

    public function testEnTeteEtPiedDePageContiennentLeLienContact(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/contact');

        self::assertSelectorExists('header a[href="/contact"]');
        self::assertSelectorExists('footer a[href="/contact"]');
    }

    public function testLaPageNeContientAucuneCoordonneeInventeeEtMentionneLAbsenceDAccuse(): void
    {
        $client = $this->creerClient();
        $client->request('GET', '/contact');
        $texte = $client->getCrawler()->filter('body')->text();

        self::assertStringNotContainsString('+32', $texte);
        self::assertDoesNotMatchRegularExpression('/\b(rue|avenue|boulevard)\b/iu', $texte, 'Aucune adresse postale inventée.');
        self::assertStringNotContainsStringIgnoringCase('horaires', $texte);
        self::assertStringContainsString('Aucun accusé de réception', $texte);
        self::assertStringContainsString('démonstration', $texte);
    }
}
