<?php

declare(strict_types=1);

namespace ReelZy\Services;

use ReelZy\Helpers\Env;
use ReelZy\Helpers\UrlValidator;

/**
 * SSRF-hardened HTTP client with DNS IP pinning, hop-by-hop redirect checks,
 * strict protocol restriction, timeouts, and streaming size caps.
 */
final class HttpClient
{
    public static function allowLocalTesting(): bool
    {
        return Env::get('APP_ENV', 'production') === 'testing'
            && Env::bool('ALLOW_LOCAL_TEST_API', false);
    }

    /**
     * Execute an HTTP JSON/text request safely.
     *
     * @param string[] $headers
     * @return array{status: int, body: string, content_type: string, latency_ms: int}
     */
    public static function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        int $timeout = 25,
        int $maxBytes = 5242880,
        int $maxRedirects = 3
    ): array {
        $allowLocal = self::allowLocalTesting();
        $currentUrl = $url;
        $started = microtime(true);

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $pinned = self::validateAndPin($currentUrl, $allowLocal);
            $ch = curl_init($currentUrl);
            if ($ch === false) {
                throw new DownloadException('Unable to initialize outbound HTTP client.', 'PROVIDER_ERROR', 500);
            }

            $respHeaders = [];
            $buffer = '';
            $overflow = false;

            $opts = [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => max(5, min(60, $timeout)),
                CURLOPT_HTTPHEADER     => array_merge(['User-Agent: ReelZy/1.0 (+MediaFetcher)'], $headers),
                CURLOPT_RESOLVE        => [$pinned['resolve']],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CUSTOMREQUEST  => strtoupper($method),
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders): int {
                    $len = strlen($line);
                    $colon = strpos($line, ':');
                    if ($colon !== false) {
                        $k = strtolower(trim(substr($line, 0, $colon)));
                        $v = trim(substr($line, $colon + 1));
                        $respHeaders[$k] = $v;
                    }
                    return $len;
                },
                CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$buffer, &$overflow, $maxBytes): int {
                    $len = strlen($chunk);
                    if (strlen($buffer) + $len > $maxBytes) {
                        $overflow = true;
                        return 0;
                    }
                    $buffer .= $chunk;
                    return $len;
                },
            ];

            if (defined('CURLOPT_PROTOCOLS_STR')) {
                $opts[CURLOPT_PROTOCOLS_STR] = $allowLocal ? 'https,http' : 'https';
            } elseif (defined('CURLPROTO_HTTPS')) {
                $opts[CURLOPT_PROTOCOLS] = $allowLocal ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS;
            }

            $caBundle = self::detectCaBundle();
            if ($caBundle !== null) {
                $opts[CURLOPT_CAINFO] = $caBundle;
            }

            if ($body !== null && in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
                $opts[CURLOPT_POSTFIELDS] = $body;
            }

            curl_setopt_array($ch, $opts);
            $ok = curl_exec($ch);
            $errno = curl_errno($ch);
            $err = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($overflow) {
                throw new DownloadException('The extraction provider response exceeded the maximum allowed size.', 'FILE_TOO_LARGE', 502);
            }

            if (!$ok && $errno !== 0) {
                if ($errno === 28 || (defined('CURLE_OPERATION_TIMEDOUT') && $errno === CURLE_OPERATION_TIMEDOUT)) {
                    throw new DownloadException('The extraction provider timed out. Please try again shortly.', 'TIMEOUT', 504);
                }
                throw new DownloadException('Could not reach the configured extraction provider (' . $err . ').', 'PROVIDER_ERROR', 502);
            }

            if (in_array($status, [301, 302, 303, 307, 308], true) && isset($respHeaders['location'])) {
                if ($hop === $maxRedirects) {
                    throw new DownloadException('The extraction provider returned too many redirects.', 'PROVIDER_ERROR', 502);
                }
                $currentUrl = self::resolveRedirect($currentUrl, $respHeaders['location']);
                if ($status === 303) {
                    $method = 'GET';
                    $body = null;
                }
                continue;
            }

            return [
                'status'       => $status,
                'body'         => $buffer,
                'content_type' => (string) ($respHeaders['content-type'] ?? ''),
                'latency_ms'   => (int) round((microtime(true) - $started) * 1000),
            ];
        }

        throw new DownloadException('The extraction provider returned too many redirects.', 'PROVIDER_ERROR', 502);
    }

    /**
     * Stream a remote media file safely to disk with domain allowlist, SSRF checks, and max byte cap.
     *
     * @param string[] $extraAllowedHosts
     * @return array{bytes: int, content_type: string, status: int}
     */
    public static function downloadToFile(
        string $url,
        string $destPath,
        array $extraAllowedHosts = [],
        int $maxBytes = 157286400,
        int $timeout = 120,
        int $maxRedirects = 3
    ): array {
        $allowLocal = self::allowLocalTesting();
        $currentUrl = $url;

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            if (!UrlValidator::isAllowedMediaUrl($currentUrl, $extraAllowedHosts, $allowLocal)) {
                throw new DownloadException('Media URL host is not on the allowlisted CDN domains.', 'UNSUPPORTED', 400);
            }

            $pinned = self::validateAndPin($currentUrl, $allowLocal);
            $fp = @fopen($destPath, 'wb');
            if ($fp === false) {
                throw new DownloadException('Unable to write temporary media file.', 'PROVIDER_ERROR', 500);
            }

            $respHeaders = [];
            $written = 0;
            $overflow = false;
            $ch = curl_init($currentUrl);
            if ($ch === false) {
                fclose($fp);
                @unlink($destPath);
                throw new DownloadException('Unable to initialize download client.', 'PROVIDER_ERROR', 500);
            }

            $opts = [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 12,
                CURLOPT_TIMEOUT        => max(15, min(300, $timeout)),
                CURLOPT_HTTPHEADER     => ['User-Agent: ReelZy/1.0 (+MediaFetcher)'],
                CURLOPT_RESOLVE        => [$pinned['resolve']],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders): int {
                    $len = strlen($line);
                    $colon = strpos($line, ':');
                    if ($colon !== false) {
                        $respHeaders[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
                    }
                    return $len;
                },
                CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use ($fp, &$written, &$overflow, $maxBytes): int {
                    $len = strlen($chunk);
                    if ($written + $len > $maxBytes) {
                        $overflow = true;
                        return 0;
                    }
                    $w = fwrite($fp, $chunk);
                    if ($w === false) {
                        return 0;
                    }
                    $written += $w;
                    return $w;
                },
            ];

            if (defined('CURLOPT_PROTOCOLS_STR')) {
                $opts[CURLOPT_PROTOCOLS_STR] = $allowLocal ? 'https,http' : 'https';
            } elseif (defined('CURLPROTO_HTTPS')) {
                $opts[CURLOPT_PROTOCOLS] = $allowLocal ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS;
            }

            $caBundle = self::detectCaBundle();
            if ($caBundle !== null) {
                $opts[CURLOPT_CAINFO] = $caBundle;
            }

            curl_setopt_array($ch, $opts);
            $ok = curl_exec($ch);
            $errno = curl_errno($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            fclose($fp);

            if ($overflow) {
                @unlink($destPath);
                throw new DownloadException(
                    'This Reel exceeds the maximum allowed file size (' . (int) round($maxBytes / 1048576) . ' MB).',
                    'FILE_TOO_LARGE',
                    413
                );
            }

            if (!$ok && $errno !== 0) {
                @unlink($destPath);
                if (in_array($errno, [CURLE_OPERATION_TIMEDOUT, 28], true)) {
                    throw new DownloadException('Downloading the media file timed out. Please try again.', 'TIMEOUT', 504);
                }
                throw new DownloadException('Failed to fetch the media stream from the source CDN.', 'PROVIDER_ERROR', 502);
            }

            if (in_array($status, [301, 302, 303, 307, 308], true) && isset($respHeaders['location'])) {
                @unlink($destPath);
                if ($hop === $maxRedirects) {
                    throw new DownloadException('Too many media redirects.', 'PROVIDER_ERROR', 502);
                }
                $currentUrl = self::resolveRedirect($currentUrl, $respHeaders['location']);
                continue;
            }

            if ($status === 403 || $status === 401) {
                @unlink($destPath);
                throw new DownloadException('The media link expired or is access-restricted by the source host.', 'RESTRICTED', 403);
            }
            if ($status === 404 || $status === 410) {
                @unlink($destPath);
                throw new DownloadException('The media file could not be found (it may have been deleted).', 'NOT_FOUND', 404);
            }
            if ($status < 200 || $status >= 300 || $written === 0) {
                @unlink($destPath);
                throw new DownloadException('Unable to retrieve media content (HTTP ' . $status . ').', 'PROVIDER_ERROR', 502);
            }

            return [
                'bytes'        => $written,
                'content_type' => (string) ($respHeaders['content-type'] ?? ''),
                'status'       => $status,
            ];
        }

        @unlink($destPath);
        throw new DownloadException('Too many media redirects.', 'PROVIDER_ERROR', 502);
    }

    /**
     * @return array{host: string, port: int, ip: string, resolve: string}
     */
    private static function validateAndPin(string $url, bool $allowLocal): array
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new DownloadException('Invalid outbound URL.', 'INVALID_URL', 400);
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new DownloadException('Invalid outbound host.', 'INVALID_URL', 400);
        }
        if ($scheme !== 'https' && !($allowLocal && $scheme === 'http' && UrlValidator::isLocalLoopbackHost($host))) {
            throw new DownloadException('Only HTTPS outbound requests are permitted.', 'INVALID_URL', 400);
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        if (!$allowLocal && !in_array($port, [443], true)) {
            throw new DownloadException('Outbound requests are restricted to standard HTTPS port 443.', 'INVALID_URL', 400);
        }

        $allowLoopback = $allowLocal && UrlValidator::isLocalLoopbackHost($host);
        $ips = UrlValidator::resolvePublicIps($host, $allowLoopback);
        if ($ips === []) {
            throw new DownloadException('Outbound request blocked: destination resolves to a private, reserved, or unresolvable address.', 'RESTRICTED', 403);
        }

        $ip = $ips[0];
        $formattedIp = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;

        return [
            'host'    => $host,
            'port'    => $port,
            'ip'      => $ip,
            'resolve' => $host . ':' . $port . ':' . $formattedIp,
        ];
    }

    private static function resolveRedirect(string $baseUrl, string $location): string
    {
        $location = trim($location);
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $base = parse_url($baseUrl);
        if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return $location;
        }
        $origin = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
        if (str_starts_with($location, '//')) {
            return $base['scheme'] . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $dir = dirname((string) ($base['path'] ?? '/'));
        return $origin . rtrim($dir, '/') . '/' . $location;
    }

    private static function detectCaBundle(): ?string
    {
        $configured = trim((string) ini_get('curl.cainfo'));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }
        foreach ([
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/cert.pem',
        ] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        return null;
    }
}
