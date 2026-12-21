<?php

declare(strict_types=1);

namespace ReelZy\Services\Providers;

use ReelZy\Helpers\UrlValidator;
use ReelZy\Services\Contracts\DownloaderProviderInterface;
use ReelZy\Services\DownloadException;
use ReelZy\Services\HttpClient;

/**
 * Official Meta / Instagram Graph API provider for retrieving Reels owned by
 * an authorized Business/Creator account using a valid OAuth access token.
 * Does NOT access private third-party accounts or bypass authentication.
 */
final class MetaGraphProvider implements DownloaderProviderInterface
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config)
    {
    }

    public function getName(): string
    {
        return 'Meta / Instagram Graph API';
    }

    public function isConfigured(): bool
    {
        $endpoint = $this->endpoint();
        $token = trim((string) ($this->config['api_key'] ?? ''));
        return $token !== '' && UrlValidator::validateEndpointUrl($endpoint, HttpClient::allowLocalTesting()) !== null;
    }

    public function fetchReel(string $canonicalUrl, string $shortcode): array
    {
        if (!$this->isConfigured()) {
            throw new DownloadException(
                'Meta Graph API is not fully configured. Please provide your Graph API media edge URL (e.g. https://graph.instagram.com/v21.0/me/media) and authorized access token in Admin → Settings.',
                'API_NOT_CONFIGURED',
                503
            );
        }

        $fields = 'id,caption,media_type,media_product_type,media_url,permalink,thumbnail_url,username,timestamp';
        $sep = str_contains($this->endpoint(), '?') ? '&' : '?';
        $url = $this->endpoint() . $sep . 'fields=' . rawurlencode($fields) . '&limit=50';

        $resp = HttpClient::request('GET', $url, [
            'Accept: application/json',
            'Authorization: Bearer ' . trim((string) $this->config['api_key']),
        ], null, 25);

        $json = json_decode($resp['body'], true);
        if ($resp['status'] === 401 || $resp['status'] === 403 || !is_array($json)) {
            throw new DownloadException(
                'Meta Graph API authorization failed. Please refresh your access token in Admin → Settings.',
                'PROVIDER_AUTH_ERROR',
                502
            );
        }

        if (isset($json['error']['message'])) {
            throw new DownloadException(
                'Meta Graph API error: ' . substr((string) $json['error']['message'], 0, 220),
                'PROVIDER_ERROR',
                422
            );
        }

        $items = isset($json['data']) && is_array($json['data']) ? $json['data'] : (isset($json['id']) ? [$json] : []);
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $permalink = (string) ($item['permalink'] ?? '');
            if ($permalink !== '' && str_contains($permalink, '/' . $shortcode)) {
                $mediaUrl = (string) ($item['media_url'] ?? '');
                $mediaType = strtoupper((string) ($item['media_type'] ?? ''));
                if ($mediaType !== 'VIDEO' || $mediaUrl === '') {
                    throw new DownloadException('The matching Instagram item is not a downloadable video Reel.', 'UNSUPPORTED', 422);
                }
                return [
                    'video_url'     => $mediaUrl,
                    'thumbnail_url' => (string) ($item['thumbnail_url'] ?? ''),
                    'title'         => (string) ($item['caption'] ?? ''),
                    'author'        => (string) ($item['username'] ?? ''),
                    'duration'      => null,
                    'width'         => null,
                    'height'        => null,
                ];
            }
        }

        throw new DownloadException(
            'This Reel was not found in the authorized Meta Graph API account. The Graph API only returns Reels owned by the connected account.',
            'NOT_FOUND',
            404
        );
    }

    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok'         => false,
                'status'     => 'unconfigured',
                'message'    => 'Provide a Meta Graph API endpoint and access token.',
                'http_code'  => 0,
                'latency_ms' => 0,
            ];
        }
        $sep = str_contains($this->endpoint(), '?') ? '&' : '?';
        $url = $this->endpoint() . $sep . 'fields=id&limit=1';
        try {
            $resp = HttpClient::request('GET', $url, [
                'Accept: application/json',
                'Authorization: Bearer ' . trim((string) $this->config['api_key']),
            ], null, 12);
            if ($resp['status'] >= 200 && $resp['status'] < 300) {
                return [
                    'ok'         => true,
                    'status'     => 'connected',
                    'message'    => "Connected to Meta Graph API (HTTP {$resp['status']}, {$resp['latency_ms']} ms).",
                    'http_code'  => $resp['status'],
                    'latency_ms' => $resp['latency_ms'],
                ];
            }
            return [
                'ok'         => false,
                'status'     => 'error',
                'message'    => "Meta Graph API returned HTTP {$resp['status']}. Check your access token and permissions.",
                'http_code'  => $resp['status'],
                'latency_ms' => $resp['latency_ms'],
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

    private function endpoint(): string
    {
        $configured = trim((string) ($this->config['endpoint'] ?? ''));
        return $configured !== '' ? $configured : 'https://graph.instagram.com/v21.0/me/media';
    }
}
