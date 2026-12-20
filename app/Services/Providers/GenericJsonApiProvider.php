<?php

declare(strict_types=1);

namespace ReelZy\Services\Providers;

use ReelZy\Helpers\UrlValidator;
use ReelZy\Services\Contracts\DownloaderProviderInterface;
use ReelZy\Services\DownloadException;
use ReelZy\Services\HttpClient;

final class GenericJsonApiProvider implements DownloaderProviderInterface
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly string $label = 'Custom JSON API'
    ) {
    }

    public function getName(): string
    {
        return $this->label;
    }

    public function isConfigured(): bool
    {
        $endpoint = trim((string) ($this->config['endpoint'] ?? ''));
        return UrlValidator::validateEndpointUrl($endpoint, HttpClient::allowLocalTesting()) !== null;
    }

    public function fetchReel(string $canonicalUrl, string $shortcode): array
    {
        if (!$this->isConfigured()) {
            throw new DownloadException(
                'The download API endpoint is missing or invalid. Please configure an authorized provider in Admin → Settings.',
                'API_NOT_CONFIGURED',
                503
            );
        }

        $endpoint = trim((string) $this->config['endpoint']);
        $method = strtoupper(trim((string) ($this->config['method'] ?? 'GET')));
        if (!in_array($method, ['GET', 'POST'], true)) {
            $method = 'GET';
        }
        $param = trim((string) ($this->config['url_param'] ?? 'url')) ?: 'url';

        $headers = $this->buildHeaders();
        $body = null;
        $requestUrl = $endpoint;

        if ($method === 'GET') {
            $sep = str_contains($requestUrl, '?') ? '&' : '?';
            $requestUrl .= $sep . rawurlencode($param) . '=' . rawurlencode($canonicalUrl);
        } else {
            $headers[] = 'Content-Type: application/json';
            $body = json_encode([$param => $canonicalUrl, 'shortcode' => $shortcode], JSON_UNESCAPED_SLASHES) ?: '{}';
        }

        $resp = HttpClient::request($method, $requestUrl, $headers, $body, 25);
        return $this->handleResponse($resp);
    }

    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok'         => false,
                'status'     => 'unconfigured',
                'message'    => 'Endpoint URL is missing or must use HTTPS.',
                'http_code'  => 0,
                'latency_ms' => 0,
            ];
        }

        $endpoint = trim((string) $this->config['endpoint']);
        try {
            $resp = HttpClient::request('HEAD', $endpoint, $this->buildHeaders(), null, 12);
            if ($resp['status'] === 405 || $resp['status'] === 501) {
                $resp = HttpClient::request('GET', $endpoint, $this->buildHeaders(), null, 12);
            }
            $code = $resp['status'];
            $ms = $resp['latency_ms'];

            if ($code === 401 || $code === 403) {
                return [
                    'ok'         => false,
                    'status'     => 'error',
                    'message'    => "Endpoint reachable, but rejected credentials (HTTP {$code}). Verify your API key/header.",
                    'http_code'  => $code,
                    'latency_ms' => $ms,
                ];
            }
            if ($code === 404) {
                return [
                    'ok'         => false,
                    'status'     => 'error',
                    'message'    => "Endpoint returned HTTP 404 Not Found. Double-check the full API URL.",
                    'http_code'  => $code,
                    'latency_ms' => $ms,
                ];
            }
            if ($code >= 200 && $code < 500) {
                // 400/422 without a URL parameter indicates the API is reachable and authenticated
                return [
                    'ok'         => true,
                    'status'     => 'connected',
                    'message'    => "Connected to {$this->label} (HTTP {$code}, {$ms} ms).",
                    'http_code'  => $code,
                    'latency_ms' => $ms,
                ];
            }
            return [
                'ok'         => false,
                'status'     => 'error',
                'message'    => "Provider returned server error HTTP {$code}.",
                'http_code'  => $code,
                'latency_ms' => $ms,
            ];
        } catch (DownloadException $e) {
            return [
                'ok'         => false,
                'status'     => 'error',
                'message'    => $e->getMessage(),
                'http_code'  => $e->httpStatus,
                'latency_ms' => 0,
            ];
        }
    }

    /**
     * @return string[]
     */
    protected function buildHeaders(): array
    {
        $headers = ['Accept: application/json'];
        $apiKey = trim((string) ($this->config['api_key'] ?? ''));
        $authHeader = preg_replace('/[^A-Za-z0-9-]/', '', trim((string) ($this->config['auth_header'] ?? 'Authorization'))) ?: 'Authorization';
        $authPrefix = trim((string) ($this->config['auth_prefix'] ?? ''));

        if ($apiKey !== '') {
            $val = $authPrefix !== '' ? ($authPrefix . ' ' . $apiKey) : $apiKey;
            $headers[] = $authHeader . ': ' . $val;
        }

        $extraRaw = trim((string) ($this->config['extra_headers'] ?? ''));
        if ($extraRaw !== '') {
            foreach (preg_split('/\r?\n/', $extraRaw) ?: [] as $line) {
                $colon = strpos($line, ':');
                if ($colon === false) {
                    continue;
                }
                $k = preg_replace('/[^A-Za-z0-9-]/', '', trim(substr($line, 0, $colon)));
                $v = str_replace(["\r", "\n"], '', trim(substr($line, $colon + 1)));
                if ($k !== '' && $v !== '') {
                    $headers[] = $k . ': ' . $v;
                }
            }
        }

        return $headers;
    }

    /**
     * @param array{status: int, body: string, content_type: string, latency_ms: int} $resp
     * @return array{video_url: string, thumbnail_url: string, title: string, author: string, duration: ?float, width: ?int, height: ?int}
     */
    protected function handleResponse(array $resp): array
    {
        $status = $resp['status'];
        $json = json_decode($resp['body'], true);
        $providerMsg = is_array($json) ? JsonPathExtractor::extractErrorMessage($json) : '';
        $lowerMsg = strtolower($providerMsg);

        if ($status === 401 || $status === 403) {
            if (str_contains($lowerMsg, 'private')) {
                throw new DownloadException('This Reel belongs to a private account. ReelZy only supports public Reels.', 'PRIVATE_CONTENT', 403);
            }
            if (str_contains($lowerMsg, 'restrict') || str_contains($lowerMsg, 'age') || str_contains($lowerMsg, 'region')) {
                throw new DownloadException('This Reel is restricted by age, region, or privacy settings.', 'RESTRICTED', 403);
            }
            throw new DownloadException('The extraction provider rejected authentication. Please verify API credentials in Admin → Settings.', 'PROVIDER_AUTH_ERROR', 502);
        }

        if ($status === 404 || $status === 410) {
            throw new DownloadException('This Reel could not be found. It may have been deleted, expired, or made private.', 'NOT_FOUND', 404);
        }

        if ($status === 429) {
            throw new DownloadException('The extraction provider rate limit was reached. Please wait a moment and try again.', 'PROVIDER_RATE_LIMIT', 429);
        }

        if (!is_array($json)) {
            throw new DownloadException('The extraction provider returned an invalid (non-JSON) response (HTTP ' . $status . ').', 'PROVIDER_ERROR', 502);
        }

        if ($status >= 400 || (isset($json['error']) && $json['error'] && $json['error'] !== false) || (isset($json['ok']) && $json['ok'] === false) || (isset($json['status']) && $json['status'] === 'error')) {
            if (str_contains($lowerMsg, 'private')) {
                throw new DownloadException('This Reel is from a private account. Only public Reels you have permission to save are supported.', 'PRIVATE_CONTENT', 403);
            }
            if (str_contains($lowerMsg, 'not found') || str_contains($lowerMsg, 'deleted') || str_contains($lowerMsg, 'removed') || str_contains($lowerMsg, 'does not exist')) {
                throw new DownloadException('This Reel appears to have been deleted or does not exist.', 'NOT_FOUND', 404);
            }
            if (str_contains($lowerMsg, 'restrict') || str_contains($lowerMsg, 'copyright') || str_contains($lowerMsg, 'age') || str_contains($lowerMsg, 'blocked')) {
                throw new DownloadException('This Reel is restricted and cannot be retrieved.', 'RESTRICTED', 403);
            }
            if (str_contains($lowerMsg, 'unsupported') || str_contains($lowerMsg, 'not a video') || str_contains($lowerMsg, 'no video')) {
                throw new DownloadException('This link does not contain a supported public Reel video.', 'UNSUPPORTED', 422);
            }
            $safeMsg = $providerMsg !== '' ? substr($providerMsg, 0, 220) : ('Provider returned HTTP ' . $status);
            throw new DownloadException('Unable to fetch Reel: ' . $safeMsg, 'PROVIDER_ERROR', 422);
        }

        $customPaths = is_array($this->config['paths'] ?? null) ? $this->config['paths'] : [];
        $media = JsonPathExtractor::normalizeMedia($json, $customPaths);

        if ($media['video_url'] === '') {
            throw new DownloadException(
                'No downloadable video stream was returned for this Reel. It may be private, deleted, unsupported, or require updated JSON field mappings in Admin → Settings.',
                'UNSUPPORTED',
                422
            );
        }

        return $media;
    }
}
