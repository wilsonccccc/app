<?php

namespace App\Services\LinkPreview;

use InvalidArgumentException;

/**
 * Guards outbound fetches of user-supplied URLs against SSRF.
 *
 * Every URL the composer asks us to preview is chosen by whoever is typing, so
 * the server must refuse to connect anywhere that is not publicly routable —
 * loopback, the private ranges, and link-local (which is where cloud instance
 * metadata lives). A redirect is just as attacker-controlled as the URL
 * itself, so callers re-run this on every hop rather than only up front.
 */
class UrlGuard
{
    /**
     * @throws InvalidArgumentException when the URL must not be fetched
     */
    public function assertFetchable(string $url): void
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('The URL is malformed.');
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new InvalidArgumentException('Only http and https URLs can be previewed.');
        }

        foreach ($this->resolve($parts['host']) as $ip) {
            if (! $this->isPubliclyRoutable($ip)) {
                throw new InvalidArgumentException('That host is not publicly reachable.');
            }
        }
    }

    /**
     * Every address the host answers with, so a name resolving to both a public
     * and a private address is refused rather than raced.
     *
     * @return list<string>
     */
    private function resolve(string $host): array
    {
        $host = trim($host, '[]');

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $ips = array_merge(
            gethostbynamel($host) ?: [],
            array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'),
        );

        if ($ips === []) {
            throw new InvalidArgumentException('That host could not be resolved.');
        }

        return array_values($ips);
    }

    private function isPubliclyRoutable(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }
}
