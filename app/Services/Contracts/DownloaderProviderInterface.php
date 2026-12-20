<?php

declare(strict_types=1);

namespace ReelZy\Services\Contracts;

interface DownloaderProviderInterface
{
    public function getName(): string;

    public function isConfigured(): bool;

    /**
     * Fetch authorized Reel metadata & media URLs.
     *
     * @return array{
     *   video_url: string,
     *   thumbnail_url: string,
     *   title: string,
     *   author: string,
     *   duration: ?float,
     *   width: ?int,
     *   height: ?int
     * }
     */
    public function fetchReel(string $canonicalUrl, string $shortcode): array;

    /**
     * Perform a real lightweight connectivity check against the configured endpoint.
     *
     * @return array{ok: bool, status: string, message: string, http_code: int, latency_ms: int}
     */
    public function testConnection(): array;
}
