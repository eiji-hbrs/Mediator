<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testLaSerialisationNeContientPasLeHashComplet(): void
    {
        $hash = '$2y$13$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012345';
        $user = (new User('Ada@Example.test', 'Ada', 'Lovelace'))->setPassword($hash);

        $serialise = serialize($user);

        self::assertStringNotContainsString($hash, $serialise);
        self::assertStringContainsString(hash('crc32c', $hash), $serialise);
        self::assertSame('ada@example.test', unserialize($serialise)->getEmail());
    }
}
