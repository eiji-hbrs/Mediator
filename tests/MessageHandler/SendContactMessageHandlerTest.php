<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Enum\ContactSubject;
use App\Message\SendContactMessage;
use App\MessageHandler\SendContactMessageHandler;
use Psr\Log\AbstractLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Mailer\Envelope;

/** Handler d'envoi du message de contact : en-têtes sûrs, corps échappé, pas d'accusé, retry. */
final class SendContactMessageHandlerTest extends KernelTestCase
{
    private function message(string $prenom = 'Ada', string $nom = 'Lovelace', string $texte = 'Bonjour, une question sur les harpes.', ?string $tel = '+32 2 123'): SendContactMessage
    {
        return new SendContactMessage($prenom, $nom, 'ada@example.test', $tel, ContactSubject::ConseilHarpe, $texte);
    }

    /** Envoie via le handler du conteneur (rendu Twig réel, transport null://) et retourne l'email. */
    private function envoyer(SendContactMessage $message): TemplatedEmail
    {
        self::bootKernel();
        (self::getContainer()->get(SendContactMessageHandler::class))($message);

        self::assertEmailCount(1, null, 'Un seul email doit être envoyé.');
        $email = self::getMailerMessage(0);
        self::assertInstanceOf(Email::class, $email);

        return $email; // @phpstan-ignore-line
    }

    public function testUnSeulEmailAvecFromToReplyToEtObjetCorrects(): void
    {
        $email = $this->envoyer($this->message());

        self::assertCount(1, $email->getFrom());
        self::assertSame('boutique@mediator.test', $email->getFrom()[0]->getAddress(), 'From = adresse de la boutique.');
        self::assertNotSame('ada@example.test', $email->getFrom()[0]->getAddress(), 'Jamais l\'adresse du visiteur en From.');
        self::assertSame(['boutique@mediator.test'], array_map(static fn ($a) => $a->getAddress(), $email->getTo()), 'To = destinataire de contact.');
        self::assertCount(1, $email->getReplyTo());
        self::assertSame('ada@example.test', $email->getReplyTo()[0]->getAddress());
        self::assertSame('[Contact] Conseil : harpes', $email->getSubject());
        self::assertSame([], $email->getCc());
        self::assertSame([], $email->getBcc());
    }

    public function testLObjetVientDuLibelleDeLEnumPourChaqueCas(): void
    {
        self::bootKernel();
        $handler = self::getContainer()->get(SendContactMessageHandler::class);
        foreach (ContactSubject::cases() as $sujet) {
            $handler(new SendContactMessage('Ada', 'L', 'ada@example.test', null, $sujet, 'Message assez long.'));
        }
        $emails = self::getMailerMessages();
        self::assertCount(count(ContactSubject::cases()), $emails);
        foreach (ContactSubject::cases() as $i => $sujet) {
            self::assertSame('[Contact] '.$sujet->label(), $emails[$i]->getSubject());
        }
    }

    public function testUnNomPieEstNeutralisePourEviterLInjectionDEnTete(): void
    {
        $email = $this->envoyer($this->message("Ada\r\nBcc: pirate@evil.test", "\"Love\"<lace>\n\x00"));

        $nom = $email->getReplyTo()[0]->getName();
        self::assertDoesNotMatchRegularExpression('/[\p{C}"<>]/u', $nom, 'Aucun caractère de contrôle, guillemet ou chevron dans le nom.');
        self::assertFalse($email->getHeaders()->has('Bcc'), 'Aucun en-tête Bcc injecté.');
        self::assertSame([], $email->getBcc());
        $entetes = $email->getHeaders()->toString();
        self::assertStringNotContainsString("\r\nBcc:", $entetes);
        self::assertSame('ada@example.test', $email->getReplyTo()[0]->getAddress());
    }

    public function testLeCorpsHtmlEstEchappeEtLaVersionTexteExiste(): void
    {
        $email = $this->envoyer($this->message('Ada', 'Lovelace', "<script>alert(1)</script> & <b>gras</b>\nsecond paragraphe"));

        $html = (string) $email->getHtmlBody();
        self::assertStringNotContainsString('<script>', $html, 'Le script ne doit pas apparaître brut.');
        self::assertStringNotContainsString('<b>gras</b>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('<br', $html, 'Les retours à la ligne sont conservés (nl2br).');

        $texte = (string) $email->getTextBody();
        self::assertNotSame('', $texte, 'La version texte doit être présente.');
        self::assertStringContainsString('<script>alert(1)</script>', $texte, 'Le texte brut n\'est pas du HTML : pas d\'échappement.');
    }

    public function testLeRenduDesGabaritsContientObjetExpediteurTelephoneEtMessage(): void
    {
        $email = $this->envoyer($this->message('Ada', 'Lovelace', 'Voici mon message complet.', '+32 2 123'));

        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $corps) {
            self::assertStringContainsString('Conseil : harpes', $corps);
            self::assertStringContainsString('Ada Lovelace', $corps);
            self::assertStringContainsString('ada@example.test', $corps);
            self::assertStringContainsString('+32 2 123', $corps);
            self::assertStringContainsString('Voici mon message complet.', $corps);
            self::assertStringContainsString('Reply-To', $corps);
        }
    }

    public function testSansTelephoneLaLigneTelephoneEstOmise(): void
    {
        $email = $this->envoyer($this->message(tel: null));

        self::assertStringNotContainsString('Téléphone', (string) $email->getHtmlBody());
        self::assertStringNotContainsString('Téléphone', (string) $email->getTextBody());
    }

    public function testAucunAccuseNEstEnvoyeAuVisiteur(): void
    {
        self::bootKernel();
        (self::getContainer()->get(SendContactMessageHandler::class))($this->message());

        self::assertEmailCount(1);
        foreach (self::getMailerMessages() as $email) {
            $destinataires = array_map(static fn ($a) => $a->getAddress(), [...$email->getTo(), ...$email->getCc(), ...$email->getBcc()]);
            self::assertNotContains('ada@example.test', $destinataires, 'Le visiteur ne reçoit aucun email.');
        }
    }

    public function testUneExceptionDEnvoiEstRelanceeEtLeLogNeContientPasLAdresse(): void
    {
        $journal = new class extends AbstractLogger {
            /** @var list<array{string, string, array<mixed>}> */
            public array $lignes = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lignes[] = [(string) $level, (string) $message, $context];
            }
        };
        $mailer = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new TransportException('SMTP indisponible pour ada@example.test');
            }
        };
        $handler = new SendContactMessageHandler($mailer, $journal, 'boutique@mediator.test', 'contact@mediator.test');

        try {
            $handler($this->message());
            self::fail('L\'exception d\'envoi doit être relancée pour le retry Messenger.');
        } catch (TransportException) {
            self::addToAssertionCount(1);
        }

        self::assertCount(1, $journal->lignes, 'Une ligne de log d\'erreur.');
        self::assertSame('error', $journal->lignes[0][0]);
        $tout = json_encode($journal->lignes, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        self::assertStringNotContainsString('ada@example.test', $tout, 'Le log ne doit pas contenir l\'adresse du visiteur.');
        self::assertStringNotContainsString('Lovelace', $tout);
    }
}
