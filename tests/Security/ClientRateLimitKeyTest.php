<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\ClientRateLimitKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ClientRateLimitKeyTest extends TestCase
{
    private ClientRateLimitKey $cle;

    protected function setUp(): void
    {
        $this->cle = new ClientRateLimitKey();
    }

    public function testUneIpv4EstConserveeTelleQuelle(): void
    {
        self::assertSame('203.0.113.7', $this->cle->fromIp('203.0.113.7'));
    }

    public function testDeuxIpv6DuMemeReseau64PartagentLaMemeCle(): void
    {
        $a = $this->cle->fromIp('2001:db8:1:2::1');
        $b = $this->cle->fromIp('2001:db8:1:2:ffff:ffff:ffff:ffff');

        self::assertSame($a, $b);
        self::assertSame('2001:db8:1:2::/64', $a);
    }

    public function testDeuxReseaux64DifferentsDonnentDesClesDifferentes(): void
    {
        self::assertNotSame($this->cle->fromIp('2001:db8:1:2::1'), $this->cle->fromIp('2001:db8:1:3::1'));
    }

    public function testUneIpv4TransporteeEnIpv6EstRamenee(): void
    {
        self::assertSame('203.0.113.7', $this->cle->fromIp('::ffff:203.0.113.7'));
        self::assertSame($this->cle->fromIp('203.0.113.7'), $this->cle->fromIp('::ffff:cb00:7107'));
    }

    /** @return iterable<string, array{0: ?string}> */
    public static function absentesOuInvalides(): iterable
    {
        yield 'absente' => [null];
        yield 'vide' => [''];
        yield 'invalide' => ['pas-une-ip'];
    }

    #[DataProvider('absentesOuInvalides')]
    public function testSansIpValideLaCleEstInconnue(?string $ip): void
    {
        self::assertSame(ClientRateLimitKey::INCONNUE, $this->cle->fromIp($ip));
    }

    public function testFromRequestUtiliseLIpDuClient(): void
    {
        $requete = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '2001:db8:9:9::5']);

        self::assertSame('2001:db8:9:9::/64', $this->cle->fromRequest($requete));
    }
}
