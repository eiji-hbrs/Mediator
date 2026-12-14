<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Message\SendOrderConfirmation;
use App\MessageHandler\SendOrderConfirmationHandler;
use App\Repository\OrderRepository;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Email de confirmation de commande : contenu, échappement, tolérance aux pannes du transport. */
final class ConfirmationCommandeTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    public function testContenuDeLEmail(): void
    {
        self::bootKernel();
        $ukulele = $this->produitDeTest(5, ['name' => 'Ukulélé Aurore', 'brand' => 'Kala', 'priceInCents' => 20000]);
        $harpe = $this->produitDeTest(5, ['name' => 'Harpe Mélusine', 'brand' => 'Camac', 'priceInCents' => 12345]);
        $order = $this->commandeEnAttente([[$ukulele, 2], [$harpe, 1]]);

        self::getContainer()->get(SendOrderConfirmationHandler::class)(new SendOrderConfirmation($order->getId()->toRfc4122()));

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'from', 'Mediator <boutique@mediator.test>');
        self::assertEmailHeaderSame($email, 'to', $order->getCustomerEmail());
        self::assertEmailHeaderSame($email, 'subject', 'Confirmation de votre commande '.$order->getReference());
        self::assertStringStartsWith('CMD-', $order->getReference());

        $html = (string) $email->getHtmlBody();
        $nbsp = "\u{00A0}";
        foreach (['Ukulélé Aurore (Kala)', 'Harpe Mélusine (Camac)', '200,00'.$nbsp.'€', '123,45'.$nbsp.'€', 'Livraison : 9,90'.$nbsp.'€', 'Sous-total : 523,45'.$nbsp.'€', 'Total payé : 533,35'.$nbsp.'€ TTC',
            'Ada Lovelace', '1 rue des Luths', 'Bâtiment B', '75001 Paris', 'France'] as $attendu) {
            self::assertStringContainsString($attendu, $html, 'L\'email doit contenir « '.$attendu.' ».');
        }
    }

    public function testLeNomDuProduitEstEchappeDansLEmail(): void
    {
        self::bootKernel();
        $produit = $this->produitDeTest(5, ['name' => 'Luth <script>alert(1)</script>', 'brand' => 'A&B']);
        $order = $this->commandeEnAttente([[$produit, 1]]);

        self::getContainer()->get(SendOrderConfirmationHandler::class)(new SendOrderConfirmation($order->getId()->toRfc4122()));

        $html = (string) self::getMailerMessage()->getHtmlBody();
        self::assertStringNotContainsString('<script>', $html, 'Le HTML du produit ne doit pas être interprété.');
        self::assertStringContainsString('Luth &lt;script&gt;alert(1)&lt;/script&gt; (A&amp;B)', $html);
    }

    /** @return array{0: SendOrderConfirmationHandler, 1: MockObject&MailerInterface, 2: MockObject&LoggerInterface} */
    private function gestionnaireIsole(): array
    {
        $mailer = $this->createMock(MailerInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $handler = new SendOrderConfirmationHandler(
            self::getContainer()->get(OrderRepository::class),
            $mailer,
            $logger,
            self::getContainer()->get(TranslatorInterface::class),
            'boutique@mediator.test',
        );

        return [$handler, $mailer, $logger];
    }

    public function testUneErreurDeTransportEstJournaliseeSansDonneePersonnelleEtRemonteePourLeRetry(): void
    {
        self::bootKernel();
        $order = $this->commandeEnAttente([[$this->produitDeTest(5, ['name' => 'Luth secret']), 1]]);
        [$handler, $mailer, $logger] = $this->gestionnaireIsole();
        $mailer->expects(self::once())->method('send')->willThrowException(new TransportException('SMTP indisponible'));

        $contextes = [];
        $logger->expects(self::once())->method('error')->willReturnCallback(function (string $message, array $contexte) use (&$contextes): void {
            $contextes = ['message' => $message] + $contexte;
        });

        try {
            $handler(new SendOrderConfirmation($order->getId()->toRfc4122()));
            self::fail('L\'erreur de transport doit remonter pour que Messenger réessaie.');
        } catch (TransportException $e) {
            self::assertSame('SMTP indisponible', $e->getMessage());
        }

        self::assertSame($order->getReference(), $contextes['reference']);
        self::assertInstanceOf(TransportException::class, $contextes['exception']);
        $journal = json_encode(array_diff_key($contextes, ['exception' => 1]), \JSON_THROW_ON_ERROR);
        foreach (['Luth secret', 'Ada Lovelace', '1 rue des Luths', $order->getCustomerEmail()] as $interdit) {
            self::assertStringNotContainsString($interdit, $journal, 'Le journal ne doit contenir ni le corps de l\'email ni de donnée personnelle.');
        }
        self::assertArrayNotHasKey('email', $contextes);
        self::assertNotInstanceOf(Email::class, $contextes['exception']);
    }

    public function testCommandeIntrouvableNEstPasReessayee(): void
    {
        self::bootKernel();
        [$handler, $mailer, $logger] = $this->gestionnaireIsole();
        $mailer->expects(self::never())->method('send');
        // Échec définitif : pas de journal d'erreur d'envoi (Messenger trace lui-même le message en échec).
        $logger->expects(self::never())->method('error');

        $this->expectException(UnrecoverableMessageHandlingException::class);

        $handler(new SendOrderConfirmation(Uuid::v7()->toRfc4122()));
    }

    public function testIdentifiantInvalideNEstPasReessaye(): void
    {
        self::bootKernel();
        [$handler, $mailer, $logger] = $this->gestionnaireIsole();
        $mailer->expects(self::never())->method('send');
        $logger->expects(self::never())->method('error');

        $this->expectException(UnrecoverableMessageHandlingException::class);

        $handler(new SendOrderConfirmation('pas-un-uuid'));
    }
}
