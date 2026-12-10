<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\RegistrationData;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Audit 7 B2 : mots de passe compromis refusés (service HIBP), sans appel réseau en test. */
final class RegistrationDataTest extends KernelTestCase
{
    public function testLaContrainteNotCompromisedPasswordEstPresenteSurLeMotDePasse(): void
    {
        self::bootKernel();
        $metadonnees = self::getContainer()->get(ValidatorInterface::class)->getMetadataFor(RegistrationData::class);

        $contraintes = $metadonnees->getPropertyMetadata('plainPassword')[0]->getConstraints();
        $compromis = array_values(array_filter($contraintes, static fn ($c) => $c instanceof NotCompromisedPassword));

        self::assertCount(1, $compromis, 'plainPassword doit porter la contrainte NotCompromisedPassword.');
        self::assertTrue($compromis[0]->skipOnError, 'Une panne du service HIBP ne doit pas bloquer les inscriptions (skipOnError).');
    }

    public function testEnTestLaVerificationEstDesactiveeSansAppelReseau(): void
    {
        self::bootKernel();
        $donnees = new RegistrationData();
        $donnees->firstName = 'Ada';
        $donnees->lastName = 'Lovelace';
        $donnees->email = 'ada@example.test';
        // Mot de passe notoirement compromis : accepté en test car la vérification est désactivée (pas de réseau).
        $donnees->plainPassword = 'password1234';

        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($donnees);

        self::assertCount(0, $violations, 'Aucune violation attendue en test (not_compromised_password: false).');
    }
}
