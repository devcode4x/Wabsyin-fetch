<?php

declare(strict_types=1);

namespace Wabsyin\Services;

use Wabsyin\Core\ApiException;
use Wabsyin\Core\Config;

final class SecurityValidator
{
    private const ALLOWED_SCHEMES = ['http', 'https'];

    public function __construct(private readonly Config $config)
    {
    }

    public function validateUrl(?string $url): string
    {
        $url = trim((string) $url);

        if ($url === '') {
            throw new ApiException('Missing required query parameter: url', 422, 'missing_url');
        }

        if (strlen($url) > 2048) {
            throw new ApiException('URL is too long', 422, 'url_too_long');
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new ApiException('Invalid URL', 422, 'invalid_url');
        }

        $parts = parse_url($url);

        if (!isset($parts['scheme'], $parts['host'])) {
            throw new ApiException('Invalid URL structure', 422, 'invalid_url');
        }

        if (!in_array(strtolower($parts['scheme']), self::ALLOWED_SCHEMES, true)) {
            throw new ApiException('Only HTTP and HTTPS URLs are allowed', 422, 'invalid_scheme');
        }

        $host = strtolower($parts['host']);

        if ($this->isBlockedHost($host)) {
            throw new ApiException('URL host is not allowed', 422, 'blocked_host');
        }

        if ($this->resolvesToPrivateAddress($host)) {
            throw new ApiException('URL resolves to a private or reserved network address', 422, 'ssrf_blocked');
        }

        return $url;
    }

    private function isBlockedHost(string $host): bool
    {
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $this->isPrivateIp($host);
        }

        return false;
    }

    private function resolvesToPrivateAddress(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $this->isPrivateIp($host);
        }

        $records = @dns_get_record($host, DNS_A + DNS_AAAA);

        if ($records === false || $records === []) {
            throw new ApiException('Unable to resolve URL host', 422, 'dns_resolution_failed');
        }

        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;

            if ($ip !== null && $this->isPrivateIp($ip)) {
                return true;
            }
        }

        return false;
    }

    private function isPrivateIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }

        return false;
    }
}
