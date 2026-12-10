<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\ContactSubject;
use App\Message\SendContactMessage;
use App\Message\SendOrderConfirmation;
use App\MessageHandler\SendContactMessageHandler;
use App\MessageHandler\SendOrderConfirmationHandler;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Lot 7 (ADR 0004 D15) : emails habillés par le gabarit commun (logo inline, mention de démonstration). */
final class EmailsHabillesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportCommandeTrait;

    private const MENTION = 'Projet de démonstration — TP-WEB2026';

    private function assertHabille(Email $email): void
    {
        $html = (string) $email->getHtmlBody();
        self::assertStringContainsString('cid:', $html, 'Le HTML doit référencer le logo en image inline (cid:).');
        self::assertStringContainsString(self::MENTION, $html, 'La mention de démonstration doit figurer dans le pied de l\'email.');
        self::assertNotSame('', trim((string) $email->getTextBody()), 'La partie texte doit exister.');
        $logos = array_filter($email->getAttachments(), static fn ($p) => 'image' === $p->getMediaType() && 'png' === $p->getMediaSubtype());
        self::assertCount(1, $logos, 'Le logo doit être joint en tant qu\'image inline.');
    }

    public function testEmailDeContactHabille(): void
    {
        self::bootKernel();
        (self::getContainer()->get(SendContactMessageHandler::class))(
            new SendContactMessage('Ada', 'Lovelace', 'ada@example.test', null, ContactSubject::ConseilHarpe, 'Bonjour, une question sur les harpes.')
        );

        self::assertEmailCount(1);
        $email = self::getMailerMessage(0);
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('[Contact] Conseil : harpes', $email->getSubject(), 'L\'objet ne doit pas changer.');
        $this->assertHabille($email);
    }

    public function testEmailDeConfirmationDeCommandeHabille(): void
    {
        self::bootKernel();
        $order = $this->commandeEnAttente([[$this->produitDeTest(), 1]]);

        (self::getContainer()->get(SendOrderConfirmationHandler::class))(new SendOrderConfirmation($order->getId()->toRfc4122()));

        self::assertEmailCount(1);
        $email = self::getMailerMessage(0);
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('Confirmation de votre commande '.$order->getReference(), $email->getSubject(), 'L\'objet ne doit pas changer.');
        $this->assertHabille($email);
    }
}
