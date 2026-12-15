<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Clé de limitation de débit d'un client : IPv4 telle quelle, IPv6 tronquée à son réseau /64
 * (un client IPv6 dispose couramment d'un /64 entier : la clé brute serait contournable à volonté).
 * Une IPv4 transportée en IPv6 (::ffff:a.b.c.d) est ramenée à son IPv4.
 */
final class ClientRateLimitKey
{
    public const INCONNUE = 'inconnue';

    public function fromRequest(Request $request): string
    {
        return $this->fromIp($request->getClientIp());
    }

    public function fromIp(?string $ip): string
    {
        if (null === $ip || false === filter_var($ip, \FILTER_VALIDATE_IP)) {
            return self::INCONNUE;
        }

        if (false === filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)) {
            return $ip;
        }

        $packed = inet_pton($ip);
        if (false === $packed) {
            return self::INCONNUE;
        }
        if (str_starts_with($packed, "\0\0\0\0\0\0\0\0\0\0\xFF\xFF")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
