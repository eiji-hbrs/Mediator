<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\ContactData;
use App\Enum\ContactSubject;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Contraintes de ContactData : bornes, formats et caractères de contrôle. */
final class ContactDataTest extends KernelTestCase
{
    private function valide(): ContactData
    {
        $d = new ContactData();
        $d->firstName = 'Ada';
        $d->lastName = 'Lovelace';
        $d->email = 'ada@example.test';
        $d->phone = null;
        $d->subject = ContactSubject::Autre;
        $d->message = 'Un message suffisamment long.';
        $d->consent = true;

        return $d;
    }

    /** @return list<string> chemins des propriétés en erreur */
    private function champsEnErreur(ContactData $d): array
    {
        self::bootKernel();
        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($d);
        $champs = [];
        foreach ($violations as $v) {
            $champs[] = $v->getPropertyPath();
        }

        return array_values(array_unique($champs));
    }

    public function testDesDonneesValidesNeProduisentAucuneViolation(): void
    {
        self::assertSame([], $this->champsEnErreur($this->valide()), 'Un contact valide ne doit pas produire de violation.');
    }

    #[DataProvider('longueursMessage')]
    public function testBornesDuMessage(int $longueur, bool $accepte): void
    {
        $d = $this->valide();
        $d->message = str_repeat('a', $longueur);

        self::assertSame($accepte, [] === $this->champsEnErreur($d), sprintf('Message de %d caractères : %s attendu.', $longueur, $accepte ? 'accepté' : 'refusé'));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function longueursMessage(): iterable
    {
        yield '9 refusé' => [9, false];
        yield '10 accepté' => [10, true];
        yield '3000 accepté' => [3000, true];
        yield '3001 refusé' => [3001, false];
    }

    public function testUnEmailInvalideEstRefuse(): void
    {
        foreach (['pas-un-email', 'a@', '@b.test', ''] as $email) {
            $d = $this->valide();
            $d->email = $email;
            self::assertContains('email', $this->champsEnErreur($d), sprintf('« %s » doit être refusé.', $email));
        }
    }

    #[DataProvider('telephones')]
    public function testTelephone(?string $telephone, bool $accepte): void
    {
        $d = $this->valide();
        $d->phone = $telephone;

        self::assertSame($accepte, !in_array('phone', $this->champsEnErreur($d), true), sprintf('Téléphone « %s ».', (string) $telephone));
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function telephones(): iterable
    {
        yield 'null' => [null, true];
        yield 'vide' => ['', true];
        yield 'international' => ['+32 (0)2 123.45-67', true];
        yield 'lettres' => ['01 23 abc', false];
        yield 'slash' => ['01/23', false];
        yield 'trop long' => [str_repeat('1', 31), false];
    }

    #[DataProvider('champsNom')]
    public function testPrenomEtNomRefusentLesCaracteresDeControle(string $champ): void
    {
        foreach (["Ada\nBcc: x@y.test", "Ada\r", "Ada\x00", "Ada\t"] as $valeur) {
            $d = $this->valide();
            $d->{$champ} = $valeur;
            self::assertContains($champ, $this->champsEnErreur($d), sprintf('%s avec caractère de contrôle doit être refusé.', $champ));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function champsNom(): iterable
    {
        yield 'prénom' => ['firstName'];
        yield 'nom' => ['lastName'];
    }

    public function testPrenomEtNomVidesOuTropLongsSontRefuses(): void
    {
        $d = $this->valide();
        $d->firstName = '';
        $d->lastName = str_repeat('n', 101);

        $champs = $this->champsEnErreur($d);
        self::assertContains('firstName', $champs);
        self::assertContains('lastName', $champs);
    }

    public function testObjetAbsentEtConsentementManquantSontRefuses(): void
    {
        $d = $this->valide();
        $d->subject = null;
        $d->consent = false;

        $champs = $this->champsEnErreur($d);
        self::assertContains('subject', $champs);
        self::assertContains('consent', $champs);
    }

    /** Audit du lot 8, I1 : regex en `\z`, un saut de ligne final n'est plus toléré. */
    public function testUnSautDeLigneFinalEstRefuseDansNomPrenomEtTelephone(): void
    {
        foreach (['firstName' => "Ada\n", 'lastName' => "Lovelace\n", 'phone' => "0470 12 34 56\n"] as $champ => $valeur) {
            $d = $this->valide();
            $d->$champ = $valeur;

            self::assertContains($champ, $this->champsEnErreur($d), sprintf('« %s » terminé par \\n doit être refusé.', $champ));
        }
    }
}
