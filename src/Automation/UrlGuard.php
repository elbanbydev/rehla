<?php

declare(strict_types=1);

namespace Stepwise\Automation;

use Stepwise\Exceptions\AutomationException;

/**
 * Keeps the generic HTTP provider from being pointed at internal services.
 * The URL comes from config only, but a misconfigured or compromised config
 * should still not reach loopback, private or reserved addresses.
 * Limit: it checks the addresses the name resolves to at call time; it does
 * not pin the connection against DNS rebinding.
 */
final class UrlGuard
{
    public static function assertSafe(string $url, bool $allowInsecure, bool $blockPrivateHosts): void
    {
        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';

        if ($host === '') {
            throw AutomationException::unsafeUrl('no host');
        }

        if ($scheme !== 'https' && ! ($allowInsecure && $scheme === 'http')) {
            throw AutomationException::unsafeUrl('HTTPS is required');
        }

        if (! $blockPrivateHosts) {
            return;
        }

        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false
            ? [$host]
            : (gethostbynamel($host) ?: []);

        if ($addresses === []) {
            throw AutomationException::unsafeUrl('the host does not resolve');
        }

        foreach ($addresses as $address) {
            $public = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);

            if ($public === false) {
                throw AutomationException::unsafeUrl('the host resolves to a private or reserved address');
            }
        }
    }
}
