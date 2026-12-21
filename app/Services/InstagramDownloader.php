<?php

declare(strict_types=1);

namespace ReelZy\Services;

use ReelZy\Helpers\Env;
use ReelZy\Helpers\UrlValidator;
use ReelZy\Models\Setting;
use ReelZy\Services\Providers\ProviderFactory;

/**
 * Facade coordinating URL validation, provider selection, and Reel metadata retrieval.
 * Uses only the administrator-configured authorized extraction provider.
 */
final class InstagramDownloader
{
    public function isConfigured(): bool
    {
        $provider = ProviderFactory::createFromSettings();
        return $provider !== null && $provider->isConfigured();
    }

    /**
     * Validate a Reel URL and retrieve authorized media metadata from the active provider.
     *
     * @return array{
     *   canonical_url: string,
     *   shortcode: string,
     *   domain: string,
     *   video_url: string,
     *   thumbnail_url: string,
     *   title: string,
     *   author: string,
     *   duration: ?float,
     *   width: ?int,
     *   height: ?int
     * }
     */
    public function resolveReel(string $rawUrl): array
    {
        $validation = UrlValidator::validateInstagramReelUrl($rawUrl);
        if (!$validation['valid']) {
            throw new DownloadException(
                (string) ($validation['error'] ?? 'Invalid Instagram Reel URL.'),
                'INVALID_URL',
                422
            );
        }

        $provider = ProviderFactory::createFromSettings();
        if ($provider === null || !$provider->isConfigured()) {
            throw new DownloadException(
                'Download engine is not ready yet. Please verify yt-dlp or configure an authorized API provider in Admin → Settings.',
                'API_NOT_CONFIGURED',
                503
            );
        }

        $media = $provider->fetchReel((string) $validation['canonical_url'], (string) $validation['shortcode']);

        return [
            'canonical_url' => (string) $validation['canonical_url'],
            'shortcode'     => (string) $validation['shortcode'],
            'domain'        => (string) $validation['domain'],
            'video_url'     => $media['video_url'],
            'thumbnail_url' => $media['thumbnail_url'],
            'title'         => $media['title'],
            'author'        => $media['author'],
            'duration'      => $media['duration'],
            'width'         => $media['width'],
            'height'        => $media['height'],
        ];
    }

    /**
     * Return extra admin/env-configured trusted CDN hostnames for media downloads.
     *
     * @return string[]
     */
    public static function allowedExtraMediaHosts(): array
    {
        $hosts = [];
        foreach ([Env::get('ALLOWED_MEDIA_HOSTS', ''), Setting::getSafe('api_allowed_media_hosts', '')] as $raw) {
            if (trim($raw) === '') {
                continue;
            }
            foreach (explode(',', $raw) as $h) {
                $clean = strtolower(trim($h));
                if ($clean !== '') {
                    $hosts[] = $clean;
                }
            }
        }
        return array_values(array_unique($hosts));
    }

    /**
     * @return array{ok: bool, status: string, message: string, http_code: int, latency_ms: int}
     */
    public function testProviderConnection(): array
    {
        $provider = ProviderFactory::createFromSettings();
        if ($provider === null) {
            return [
                'ok'         => false,
                'status'     => 'unconfigured',
                'message'    => 'No extraction provider is currently selected.',
                'http_code'  => 0,
                'latency_ms' => 0,
            ];
        }
        return $provider->testConnection();
    }
}
