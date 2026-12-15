<?php

declare(strict_types=1);

namespace App\Tests\Log;

use App\Log\EmailMaskingProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

final class EmailMaskingProcessorTest extends TestCase
{
    private function enregistrement(string $message, array $contexte = [], array $extra = []): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable(), 'test', Level::Error, $message, $contexte, $extra);
    }

    public function testMasqueUneAdresseDansLeMessage(): void
    {
        $resultat = (new EmailMaskingProcessor())($this->enregistrement('Échec pour jean.dupont@exemple.be (SMTP)'));

        self::assertSame('Échec pour j***@e***.be (SMTP)', $resultat->message);
    }

    public function testMasquePlusieursAdresses(): void
    {
        $resultat = (new EmailMaskingProcessor())($this->enregistrement('De a@b.com vers marie+tag@sous.domaine.example.org'));

        self::assertSame('De a***@b***.com vers m***@s***.org', $resultat->message);
    }

    public function testMasqueLeContexteImbriqueEtLExtra(): void
    {
        $resultat = (new EmailMaskingProcessor())($this->enregistrement('x', [
            'to' => 'client@example.test',
            'liste' => ['un' => 'a.b@c.fr', 'nombre' => 42, 'booleen' => true],
        ], ['mail' => 'extra@example.test']));

        self::assertSame('c***@e***.test', $resultat->context['to']);
        self::assertSame('a***@c***.fr', $resultat->context['liste']['un']);
        self::assertSame(42, $resultat->context['liste']['nombre']);
        self::assertTrue($resultat->context['liste']['booleen']);
        self::assertSame('e***@e***.test', $resultat->extra['mail']);
    }

    public function testRemplaceUneExceptionParUnTableauMasque(): void
    {
        $precedente = new \RuntimeException('Boîte pleine pour prev@example.test');
        $exception = new \LogicException('Refus pour client@example.test', 550, $precedente);

        $resultat = (new EmailMaskingProcessor())($this->enregistrement('x', ['exception' => $exception]));

        $donnees = $resultat->context['exception'];
        self::assertIsArray($donnees);
        self::assertSame(\LogicException::class, $donnees['class']);
        self::assertSame(550, $donnees['code']);
        self::assertSame('Refus pour c***@e***.test', $donnees['message']);
        self::assertSame('Boîte pleine pour p***@e***.test', $donnees['previous']['message']);
        self::assertArrayNotHasKey('trace', $donnees);
        self::assertStringNotContainsString('client@example.test', json_encode($donnees, \JSON_THROW_ON_ERROR));
    }

    public function testNAltrePasLesTextesSansAdresse(): void
    {
        $contexte = ['reference' => 'CMD-20261210-ABC123', 'n' => 3, 'nul' => null];
        $resultat = (new EmailMaskingProcessor())($this->enregistrement('Commande payée, contact : @mention et a@b (pas une adresse), 10 @ 20', $contexte));

        self::assertSame('Commande payée, contact : @mention et a@b (pas une adresse), 10 @ 20', $resultat->message);
        self::assertSame($contexte, $resultat->context);
    }

    public function testObjetStringableEstMasque(): void
    {
        $objet = new class implements \Stringable {
            public function __toString(): string
            {
                return 'adresse x@y.zz';
            }
        };

        $resultat = (new EmailMaskingProcessor())($this->enregistrement('x', ['o' => $objet]));

        self::assertSame('adresse x***@y***.zz', $resultat->context['o']);
    }
}
