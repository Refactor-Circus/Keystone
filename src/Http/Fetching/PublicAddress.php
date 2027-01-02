<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Fetching;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Whether an address is one a server may be sent to on a caller's word.
 */
final class PublicAddress
{
    /**
     * Ranges PHP's global-range check lets through: multicast, a cloud
     * platform's host agent on a public address, and the IPv6 ranges that
     * carry an IPv4 address inside them.
     */
    private const array REFUSED = [
        '224.0.0.0/4',
        '168.63.129.16/32',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '2001::/32',
        '2002::/16',
    ];

    public static function allows(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        // Every global unicast IPv6 address is in 2000::/3; what is outside
        // it is mapped, translated, local or multicast.
        if (str_contains($address, ':') && ! IpUtils::checkIp($address, '2000::/3')) {
            return false;
        }

        return ! IpUtils::checkIp($address, self::REFUSED);
    }
}
