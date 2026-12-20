<?php

declare(strict_types=1);

namespace ReelZy\Services\Contracts;

/**
 * Optional contract for providers (such as local CLI extractors like yt-dlp)
 * that resolve and download the validated media file directly in a single pass.
 */
interface DirectDownloadProviderInterface extends DownloaderProviderInterface
{
    /**
     * Download a validated public Reel directly into $destMp4Path and return metadata.
     *
     * @return array{
     *   video_url: string,
     *   thumbnail_url: string,
     *   title: string,
     *   author: string,
     *   duration: ?float,
     *   width: ?int,
     *   height: ?int,
     *   bytes: int
     * }
     */
    public function downloadReelToFile(
        string $canonicalUrl,
        string $shortcode,
        string $destMp4Path,
        int $maxBytes
    ): array;
}
