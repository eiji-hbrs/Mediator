<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit B1 : 5 inscriptions par heure et par IP ; au-delà, 429 et aucun compte créé. */
final class InscriptionLimiteTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'un-mot-de-passe-solide';

    private function creerClient(): KernelBrowser
    {
        $client = self::createClient();
        self::getContainer()->get('cache.login_throttling')->clear();
        self::getContainer()->get('cache.registration_limiter')->clear();

        return $client;
    }

    /** Un navigateur neuf par tentative (session vierge), depuis l'adresse IP donnée. */
    private function inscrire(KernelBrowser $client, string $email, string $ip): void
    {
        $client->setServerParameter('REMOTE_ADDR', $ip);
        $client->request('GET', '/inscription');
        $client->submitForm("S'inscrire", [
            'registration_form[firstName]' => 'Ada',
            'registration_form[lastName]' => 'Lovelace',
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration_form[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);
    }

    private function compteExiste(string $email): bool
    {
        return null !== self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
    }

    public function testLeSixiemePostDepuisLaMemeIpEstRefuseEn429SansCreerDeCompte(): void
    {
        $client = $this->creerClient();

        for ($i = 1; $i <= 5; ++$i) {
            $this->inscrire($client, sprintf('ada%d@example.test', $i), '10.0.0.1');
            self::assertResponseRedirects('/', null, sprintf('L\'inscription n°%d doit passer.', $i));
            $client->restart();
        }

        $this->inscrire($client, 'ada6@example.test', '10.0.0.1');

        self::assertResponseStatusCodeSame(429);
        self::assertStringContainsString('Trop de tentatives', (string) $client->getResponse()->getContent());
        self::assertFalse($this->compteExiste('ada6@example.test'), 'Aucun compte ne doit être créé au-delà de la limite.');
        self::assertTrue($this->compteExiste('ada5@example.test'));
    }

    public function testUnGetNEstPasCompte(): void
    {
        $client = $this->creerClient();
        $client->setServerParameter('REMOTE_ADDR', '10.0.0.2');

        for ($i = 0; $i < 10; ++$i) {
            $client->request('GET', '/inscription');
            self::assertResponseIsSuccessful();
        }

        $this->inscrire($client, 'ada@example.test', '10.0.0.2');
        self::assertResponseRedirects('/', null, 'Les GET ne consomment pas le quota.');
    }

    public function testUneAutreIpNEstPasLimitee(): void
    {
        $client = $this->creerClient();

        for ($i = 1; $i <= 6; ++$i) {
            $this->inscrire($client, sprintf('spam%d@example.test', $i), '10.0.0.3');
            $client->restart();
        }
        self::assertFalse($this->compteExiste('spam6@example.test'), 'Précondition : la première IP est bloquée.');

        $this->inscrire($client, 'autre@example.test', '10.0.0.4');

        self::assertResponseRedirects('/');
        self::assertTrue($this->compteExiste('autre@example.test'));
    }

    /** @param array<string, string> $remplacements champs du formulaire à surcharger */
    private function soumettreInvalide(KernelBrowser $client, string $ip, array $remplacements): void
    {
        $client->setServerParameter('REMOTE_ADDR', $ip);
        $client->request('GET', '/inscription');
        $client->submitForm("S'inscrire", $remplacements + [
            'registration_form[firstName]' => 'Ada',
            'registration_form[lastName]' => 'Lovelace',
            'registration_form[email]' => 'invalide@example.test',
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration_form[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);
    }

    public function testLesFormulairesInvalidesNeConsommentPasLeQuota(): void
    {
        $client = $this->creerClient();
        $ip = '10.0.0.5';

        for ($i = 1; $i <= 2; ++$i) {
            $this->soumettreInvalide($client, $ip, ['registration_form[plainPassword][first]' => 'abc', 'registration_form[plainPassword][second]' => 'abc']);
            self::assertResponseStatusCodeSame(422, 'Mot de passe trop court : formulaire invalide.');
            $client->restart();
            $this->soumettreInvalide($client, $ip, ['registration_form[email]' => 'pas-un-email']);
            self::assertResponseStatusCodeSame(422, 'Email invalide : formulaire invalide.');
            $client->restart();
            $this->soumettreInvalide($client, $ip, ['registration_form[_token]' => 'jeton-csrf-invalide']);
            self::assertResponseStatusCodeSame(422, 'Jeton CSRF invalide : formulaire invalide.');
            $client->restart();
        }

        $this->inscrire($client, 'valide@example.test', $ip);

        self::assertResponseRedirects('/', null, 'Six formulaires invalides ne doivent pas avoir épuisé le quota.');
        self::assertTrue($this->compteExiste('valide@example.test'));
    }

    public function testUnFormulaireInvalideApresEpuisementDuQuotaResteUne422(): void
    {
        $client = $this->creerClient();
        $ip = '10.0.0.6';
        for ($i = 1; $i <= 5; ++$i) {
            $this->inscrire($client, sprintf('ada%d@example.test', $i), $ip);
            $client->restart();
        }

        $this->soumettreInvalide($client, $ip, ['registration_form[email]' => 'pas-un-email']);

        self::assertResponseStatusCodeSame(422, 'Un formulaire invalide est signalé comme tel, sans consommer ni invoquer le limiteur.');
    }
}
