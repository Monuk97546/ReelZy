<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

final class UrlValidator
{
    /** @var string[] */
    private const INSTAGRAM_HOSTS = [
        'instagram.com',
        'www.instagram.com',
        'm.instagram.com',
    ];

    /** @var string[] */
    private const DEFAULT_MEDIA_HOST_SUFFIXES = [
        'cdninstagram.com',
        'fbcdn.net',
        'instagram.com',
        'fbsbx.com',
    ];

    /**
     * Validate and normalize a public Instagram Reel URL.
     *
     * @return array{valid: bool, canonical_url?: string, shortcode?: string, domain?: string, error?: string}
     */
    public static function validateInstagramReelUrl(string $raw): array
    {
        $url = trim($raw);
        if ($url === '') {
            return ['valid' => false, 'error' => 'Please paste an Instagram Reel URL first.'];
        }
        if (strlen($url) > 2048 || preg_match('/[\x00-\x1F\x7F\s]/', $url)) {
            return ['valid' => false, 'error' => 'The URL contains invalid characters or is too long.'];
        }

        // Allow pasting without scheme if it starts directly with instagram.com/ or www.instagram.com/
        if (preg_match('/^(?:www\.|m\.)?instagram\.com\//i', $url)) {
            $url = 'https://' . $url;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return ['valid' => false, 'error' => 'Please enter a valid URL starting with https://www.instagram.com/reel/.'];
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return ['valid' => false, 'error' => 'Unable to parse the provided URL.'];
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['valid' => false, 'error' => 'Only HTTPS Instagram URLs are supported.'];
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['valid' => false, 'error' => 'URLs with embedded credentials are not allowed.'];
        }

        if (isset($parts['port']) && !in_array((int) $parts['port'], [80, 443], true)) {
            return ['valid' => false, 'error' => 'Custom URL ports are not allowed.'];
        }

        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if (!in_array($host, self::INSTAGRAM_HOSTS, true)) {
            return ['valid' => false, 'error' => 'Only official instagram.com Reel links are supported.'];
        }

        $path = (string) ($parts['path'] ?? '');
        if (!preg_match('#^/(?:[A-Za-z0-9._]{1,64}/)?(?:reel|reels)/([A-Za-z0-9_-]{5,32})(?:/.*)?$#i', $path, $matches)) {
            if (preg_match('#^/stories/#i', $path)) {
                return ['valid' => false, 'error' => 'Instagram Stories are not supported. Please paste a public Reel link (/reel/...).'];
            }
            if (preg_match('#^/share/#i', $path)) {
                return ['valid' => false, 'error' => 'Short /share/ links cannot be verified directly. Please copy the full Reel link (https://www.instagram.com/reel/...).'];
            }
            return ['valid' => false, 'error' => 'Please enter a valid public Instagram Reel URL (for example, https://www.instagram.com/reel/SHORTCODE/).'];
        }

        $shortcode = $matches[1];
        $canonical = 'https://www.instagram.com/reel/' . $shortcode . '/';

        return [
            'valid'         => true,
            'canonical_url' => $canonical,
            'shortcode'     => $shortcode,
            'domain'        => 'instagram.com',
        ];
    }

    /**
     * Validate an external API endpoint URL configured by an administrator.
     */
    public static function validateEndpointUrl(string $raw, bool $allowLocalHttp = false): ?string
    {
        $url = trim($raw);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x1F\x7F\s]/', $url)) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));

        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if ($scheme === 'https') {
            return $url;
        }

        if ($allowLocalHttp && $scheme === 'http' && self::isLocalLoopbackHost($host)) {
            return $url;
        }

        return null;
    }

    /**
     * Check whether a media URL belongs to an allowlisted CDN host.
     *
     * @param string[] $extraSuffixes
     */
    public static function isAllowedMediaUrl(string $url, array $extraSuffixes = [], bool $allowLocalHttp = false): bool
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if ($scheme !== 'https') {
            if (!($allowLocalHttp && $scheme === 'http' && self::isLocalLoopbackHost($host))) {
                return false;
            }
        }

        if (isset($parts['port']) && !$allowLocalHttp && !in_array((int) $parts['port'], [443], true)) {
            return false;
        }

        $suffixes = self::DEFAULT_MEDIA_HOST_SUFFIXES;
        foreach ($extraSuffixes as $extra) {
            $clean = strtolower(ltrim(trim($extra), '*.'));
            if ($clean !== '' && preg_match('/^[a-z0-9.-]+$/', $clean)) {
                $suffixes[] = $clean;
            }
        }

        foreach ($suffixes as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve hostname and ensure every returned IP is a public, routable address (SSRF defense).
     *
     * @return string[] Public IP addresses (empty if blocked or unresolved)
     */
    public static function resolvePublicIps(string $host, bool $allowLoopback = false): array
    {
        $host = trim($host, "[] \t\n\r\0\x0B");
        if ($host === '') {
            return [];
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isIpAllowed($host, $allowLoopback) ? [$host] : [];
        }

        $ips = [];
        $recordsA = @dns_get_record($host, DNS_A);
        if (is_array($recordsA)) {
            foreach ($recordsA as $rec) {
                if (!empty($rec['ip']) && is_string($rec['ip'])) {
                    $ips[] = $rec['ip'];
                }
            }
        }
        $recordsAAAA = @dns_get_record($host, DNS_AAAA);
        if (is_array($recordsAAAA)) {
            foreach ($recordsAAAA as $rec) {
                if (!empty($rec['ipv6']) && is_string($rec['ipv6'])) {
                    $ips[] = $rec['ipv6'];
                }
            }
        }
        if ($ips === []) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = $v4;
            }
        }

        $ips = array_values(array_unique($ips));
        if ($ips === []) {
            return [];
        }

        foreach ($ips as $ip) {
            if (!self::isIpAllowed($ip, $allowLoopback)) {
                return [];
            }
        }

        return $ips;
    }

    public static function isIpAllowed(string $ip, bool $allowLoopback = false): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if ($allowLoopback && ($ip === '127.0.0.1' || $ip === '::1')) {
            return true;
        }

        // Reject IPv4-mapped IPv6 addresses pointing to non-public IPs
        if (str_contains($ip, ':') && stripos($ip, '::ffff:') === 0) {
            $mapped = substr($ip, 7);
            if (filter_var($mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return self::isIpAllowed($mapped, $allowLoopback);
            }
        }

        // Reject private, loopback, link-local, multicast, and reserved ranges
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Also block CGNAT 100.64.0.0/10
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long !== false) {
                $u = $long & 0xFFFFFFFF;
                if ($u >= 0x64400000 && $u <= 0x647FFFFF) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function isLocalLoopbackHost(string $host): bool
    {
        $h = strtolower(trim($host, '[]'));
        return in_array($h, ['127.0.0.1', 'localhost', '::1'], true);
    }

    public static function extractDomain(string $url): string
    {
        $host = parse_url(trim($url), PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return 'unknown';
        }
        return substr(strtolower(ltrim($host, 'www.')), 0, 191);
    }
}
