<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Audit 14 I3 : clé de limitation IPv6 au /64 et plafond global du formulaire de contact (50 par heure). */
final class ContactLimiteurTest extends WebTestCase
{
    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->get('cache.contact_limiter')->clear();

        return $client;
    }

    private function soumettre(KernelBrowser $client, string $ip): void
    {
        $client->setServerParameter('REMOTE_ADDR', $ip);
        $client->request('GET', '/contact');
        $client->submitForm('Envoyer le message', [
            'contact_form[firstName]' => 'Ada',
            'contact_form[lastName]' => 'Lovelace',
            'contact_form[email]' => 'ada@example.test',
            'contact_form[subject]' => 'conseil_harpe',
            'contact_form[message]' => 'Bonjour, je cherche une harpe celtique.',
            'contact_form[consent]' => true,
        ]);
    }

    private function envoyes(): int
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return \count($transport->getSent());
    }

    public function testDesAdressesIpv6DuMemeReseau64PartagentLeQuota(): void
    {
        $client = $this->creerClient();

        // Cinq adresses différentes du même /64 : chacune est acceptée mais compte pour le même client.
        for ($i = 1; $i <= 5; ++$i) {
            $this->soumettre($client, sprintf('2001:db8:aa:bb::%x', $i));
            self::assertResponseRedirects('/contact', null, sprintf('Message n°%d.', $i));
            $client->restart();
        }

        $this->soumettre($client, '2001:db8:aa:bb:1234:5678:9abc:def0');
        self::assertResponseStatusCodeSame(429);
        self::assertSame(0, $this->envoyes());
    }

    public function testUnAutreReseau64NEstPasAffecte(): void
    {
        $client = $this->creerClient();
        for ($i = 1; $i <= 5; ++$i) {
            $this->soumettre($client, sprintf('2001:db8:aa:bb::%x', $i));
            $client->restart();
        }

        $this->soumettre($client, '2001:db8:aa:cc::1');

        self::assertResponseRedirects('/contact');
        self::assertSame(1, $this->envoyes());
    }

    public function testLePlafondGlobalBloqueMemeUneAdresseNeuve(): void
    {
        $client = $this->creerClient();
        // Le quota global (50 par heure) est consommé par d'autres visiteurs.
        $global = self::getContainer()->get('limiter.contact_global');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $global);
        self::assertTrue($global->create('global')->consume(50)->isAccepted());

        $this->soumettre($client, '10.9.9.9');

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('body', 'Trop de messages envoyés');
        self::assertSame(0, $this->envoyes());
    }

    public function testSousLePlafondGlobalLeMessagePasse(): void
    {
        $client = $this->creerClient();
        $global = self::getContainer()->get('limiter.contact_global');
        self::assertTrue($global->create('global')->consume(49)->isAccepted());

        $this->soumettre($client, '10.9.9.10');

        self::assertResponseRedirects('/contact');
        self::assertSame(1, $this->envoyes());
    }
}
