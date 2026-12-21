<?php

declare(strict_types=1);

namespace ReelZy\Services\Providers;

use ReelZy\Helpers\UrlValidator;
use ReelZy\Services\Contracts\DownloaderProviderInterface;
use ReelZy\Services\DownloadException;
use ReelZy\Services\HttpClient;

final class RapidApiProvider implements DownloaderProviderInterface
{
    private readonly GenericJsonApiProvider $delegate;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config)
    {
        $host = trim((string) ($config['host'] ?? ''));
        $endpoint = trim((string) ($config['endpoint'] ?? ''));
        if ($host === '' && $endpoint !== '') {
            $parsed = parse_url($endpoint, PHP_URL_HOST);
            if (is_string($parsed)) {
                $host = $parsed;
            }
        }

        $extra = trim((string) ($config['extra_headers'] ?? ''));
        if ($host !== '') {
            $extra = 'X-RapidAPI-Host: ' . $host . ($extra !== '' ? "\n" . $extra : '');
        }

        $this->delegate = new GenericJsonApiProvider([
            'endpoint'      => $endpoint,
            'method'        => $config['method'] ?? 'GET',
            'url_param'     => $config['url_param'] ?? 'url',
            'api_key'       => $config['api_key'] ?? '',
            'auth_header'   => 'X-RapidAPI-Key',
            'auth_prefix'   => '',
            'extra_headers' => $extra,
            'paths'         => $config['paths'] ?? [],
        ], 'RapidAPI Provider');
    }

    public function getName(): string
    {
        return 'RapidAPI Provider';
    }

    public function isConfigured(): bool
    {
        $endpoint = trim((string) ($this->config['endpoint'] ?? ''));
        $apiKey = trim((string) ($this->config['api_key'] ?? ''));
        return $apiKey !== '' && UrlValidator::validateEndpointUrl($endpoint, HttpClient::allowLocalTesting()) !== null;
    }

    public function fetchReel(string $canonicalUrl, string $shortcode): array
    {
        if (!$this->isConfigured()) {
            throw new DownloadException(
                'RapidAPI credentials are incomplete. Please add your Endpoint URL, RapidAPI Host, and API Key in Admin → Settings.',
                'API_NOT_CONFIGURED',
                503
            );
        }
        return $this->delegate->fetchReel($canonicalUrl, $shortcode);
    }

    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok'         => false,
                'status'     => 'unconfigured',
                'message'    => 'Please provide both a valid HTTPS RapidAPI Endpoint URL and your RapidAPI Key.',
                'http_code'  => 0,
                'latency_ms' => 0,
            ];
        }
        return $this->delegate->testConnection();
    }
}
