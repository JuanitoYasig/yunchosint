<?php

declare(strict_types=1);

namespace App\Modules\Providers\Services;

use InvalidArgumentException;

/**
 * Prevents Server-Side Request Forgery (SSRF) when users configure custom URLs/APIs
 * or when OSINT connectors probe external targets.
 */
class UrlSafetyValidator
{
    public function isSafe(string $url, bool $allowLocalHost = false): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($trimmed);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $rawHost = strtolower((string) ($parts['host'] ?? ''));
        $host = trim($rawHost, '[]');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        // Always block cloud metadata endpoints
        if (in_array($host, ['169.254.169.254', 'metadata.google.internal', 'metadata.goog'], true)) {
            return false;
        }

        if ($allowLocalHost && in_array($host, ['localhost', '127.0.0.1', '::1', 'host.docker.internal'], true)) {
            return true;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return false;
        }

        // Normalize decimal/hex/octal IPv4 literals (e.g., 2130706433, 0x7f000001)
        if ($this->isNumericHostLiteral($host)) {
            $long = ip2long($host);
            if ($long === false) {
                return false;
            }

            return $this->isPublicIp(long2ip($long));
        }

        // If host is an IPv4 or IPv6 literal, reject private, loopback, CGNAT, link-local and reserved ranges
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicIp($host);
        }

        // Resolve DNS records and reject domains resolving to private/internal/metadata IPs
        $resolvedIps = $this->resolveHostIps($host);
        foreach ($resolvedIps as $ip) {
            if (! $this->isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    public function assertSafe(string $url, bool $allowLocalHost = false): void
    {
        if (! $this->isSafe($url, $allowLocalHost)) {
            throw new InvalidArgumentException(
                'La URL no es segura o apunta a una dirección privada/restringida. Solo se permiten URLs públicas HTTP/HTTPS (activa "Permitir host local" únicamente para servicios propios como SearXNG).'
            );
        }
    }

    public function isPublicIp(string $ip): bool
    {
        // Normalize IPv4-mapped IPv6 addresses (e.g. ::ffff:127.0.0.1)
        if (str_contains($ip, ':')) {
            $packed = @inet_pton($ip);
            if ($packed !== false && strlen($packed) === 16 && str_starts_with($packed, str_repeat("\x00", 10)."\xff\xff")) {
                $ipv4 = inet_ntop(substr($packed, 12, 4));
                if ($ipv4 !== false) {
                    return $this->isPublicIp($ipv4);
                }
            }
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Extra defense for CGNAT (100.64.0.0/10) and link-local / 0.0.0.0/8
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }

            if (($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255'))
                || ($long >= ip2long('0.0.0.0') && $long <= ip2long('0.255.255.255'))
                || ($long >= ip2long('127.0.0.0') && $long <= ip2long('127.255.255.255'))
                || ($long >= ip2long('169.254.0.0') && $long <= ip2long('169.254.255.255'))) {
                return false;
            }
        }

        return true;
    }

    private function isNumericHostLiteral(string $host): bool
    {
        return (bool) preg_match('/^(?:\d+|0x[0-9a-f]+|(?:\d+|0x[0-9a-f]+)(?:\.(?:\d+|0x[0-9a-f]+)){1,3})$/i', $host)
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false;
    }

    /**
     * @return list<string>
     */
    private function resolveHostIps(string $host): array
    {
        $ips = [];
        $ipv4 = @gethostbynamel($host);
        if (is_array($ipv4)) {
            foreach ($ipv4 as $ip) {
                $ips[] = $ip;
            }
        }

        $aaaa = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaa)) {
            foreach ($aaaa as $record) {
                if (! empty($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
