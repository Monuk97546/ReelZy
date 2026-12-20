<?php

declare(strict_types=1);

namespace ReelZy\Services;

use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;
use ReelZy\Helpers\SystemCheck;
use ReelZy\Helpers\UrlValidator;
use ReelZy\Models\Setting;
use ReelZy\Services\Contracts\DirectDownloadProviderInterface;
use ReelZy\Services\Providers\ProviderFactory;

final class VideoDownloader
{
    private readonly InstagramDownloader $instagram;

    public function __construct(?InstagramDownloader $instagram = null)
    {
        $this->instagram = $instagram ?? new InstagramDownloader();
    }

    /**
     * Resolve and fetch a verified MP4 Reel and optional thumbnail into temporary storage.
     *
     * @return array{
     *   shortcode: string,
     *   canonical_url: string,
     *   title: string,
     *   author: string,
     *   duration: ?float,
     *   duration_formatted: string,
     *   width: ?int,
     *   height: ?int,
     *   resolution: string,
     *   size_bytes: int,
     *   size_formatted: string,
     *   video_token: string,
     *   video_path: string,
     *   thumbnail_token: ?string,
     *   format: string
     * }
     */
    public function fetchVideo(string $rawUrl, bool $registerVideoToken = true): array
    {
        TempFileManager::maybeCleanup();

        $validation = UrlValidator::validateInstagramReelUrl($rawUrl);
        if (!$validation['valid']) {
            throw new DownloadException(
                (string) ($validation['error'] ?? 'Invalid Instagram Reel URL.'),
                'INVALID_URL',
                422
            );
        }
        $canonicalUrl = (string) $validation['canonical_url'];
        $shortcode = (string) $validation['shortcode'];

        $provider = ProviderFactory::createFromSettings();
        if ($provider === null || !$provider->isConfigured()) {
            throw new DownloadException(
                'Download engine is not ready yet. Please verify yt-dlp or configure an authorized API provider in Admin → Settings.',
                'API_NOT_CONFIGURED',
                503
            );
        }

        $maxBytes = max(10, min(500, Setting::intSafe('max_file_size_mb', 150))) * 1048576;
        $extraHosts = InstagramDownloader::allowedExtraMediaHosts();
        $isDirect = $provider instanceof DirectDownloadProviderInterface;

        $meta = $isDirect ? null : $this->instagram->resolveReel($rawUrl);

        $slot = RateLimiter::acquireJobSlot(Setting::intSafe('max_concurrent_jobs', 4));
        if ($slot === null) {
            throw new DownloadException(
                'The server is currently busy processing other requests. Please try again in a few seconds.',
                'BUSY',
                429
            );
        }

        $videoAlloc = TempFileManager::allocatePath('mp4');
        $thumbToken = null;

        try {
            if ($isDirect) {
                $direct = $provider->downloadReelToFile($canonicalUrl, $shortcode, $videoAlloc['path'], $maxBytes);
                $dlBytes = (int) $direct['bytes'];
                $meta = [
                    'canonical_url' => $canonicalUrl,
                    'shortcode'     => $shortcode,
                    'domain'        => 'instagram.com',
                    'video_url'     => $direct['video_url'],
                    'thumbnail_url' => $direct['thumbnail_url'],
                    'title'         => $direct['title'],
                    'author'        => $direct['author'],
                    'duration'      => $direct['duration'],
                    'width'         => $direct['width'],
                    'height'        => $direct['height'],
                ];
            } else {
                $dl = HttpClient::downloadToFile((string) $meta['video_url'], $videoAlloc['path'], $extraHosts, $maxBytes, 120);
                $dlBytes = (int) $dl['bytes'];
            }

            // Verify the fetched file is genuinely a video (MP4/MOV) via magic bytes / MIME
            $mime = self::detectMime($videoAlloc['path']);
            $allowedVideoMimes = ['video/mp4', 'video/quicktime', 'video/x-m4v', 'application/octet-stream'];
            if ($mime !== '' && !in_array($mime, $allowedVideoMimes, true) && !self::hasMp4Signature($videoAlloc['path'])) {
                @unlink($videoAlloc['path']);
                throw new DownloadException(
                    'The downloaded stream was not a valid MP4 video file.',
                    'UNSUPPORTED',
                    422
                );
            }
            if ($mime === 'application/octet-stream' && !self::hasMp4Signature($videoAlloc['path'])) {
                @unlink($videoAlloc['path']);
                throw new DownloadException(
                    'The downloaded stream was not recognized as a valid MP4 video.',
                    'UNSUPPORTED',
                    422
                );
            }

            // Probe actual duration & resolution using ffprobe if available
            $duration = $meta['duration'];
            $width = $meta['width'];
            $height = $meta['height'];
            $probed = self::probeMedia($videoAlloc['path']);
            if ($duration === null && $probed['duration'] !== null) {
                $duration = $probed['duration'];
            }
            if ($width === null && $probed['width'] !== null) {
                $width = $probed['width'];
            }
            if ($height === null && $probed['height'] !== null) {
                $height = $probed['height'];
            }

            // Optionally fetch & cache thumbnail safely so external CDN URLs/IPs never leak to the browser
            if ($meta['thumbnail_url'] !== '') {
                $thumbToken = $this->fetchThumbnail($meta['thumbnail_url'], $extraHosts);
            }

            $downloadName = 'reelzy-' . Security::sanitizeFilename($meta['shortcode'], 'reel') . '.mp4';
            if ($registerVideoToken) {
                TempFileManager::register($videoAlloc['token'], $videoAlloc['filename'], 'video/mp4', $downloadName);
            }

            return [
                'shortcode'          => $meta['shortcode'],
                'canonical_url'      => $meta['canonical_url'],
                'title'              => $meta['title'],
                'author'             => $meta['author'],
                'duration'           => $duration,
                'duration_formatted' => Response::formatDuration($duration),
                'width'              => $width,
                'height'             => $height,
                'resolution'         => ($width !== null && $height !== null) ? ($width . '×' . $height) : '',
                'size_bytes'         => $dlBytes,
                'size_formatted'     => Response::formatBytes($dlBytes),
                'video_token'        => $videoAlloc['token'],
                'video_path'         => $videoAlloc['path'],
                'thumbnail_token'    => $thumbToken,
                'format'             => 'MP4',
            ];
        } catch (\Throwable $e) {
            if (is_file($videoAlloc['path'])) {
                @unlink($videoAlloc['path']);
            }
            if ($thumbToken !== null) {
                TempFileManager::removeToken($thumbToken);
            }
            if ($e instanceof DownloadException) {
                throw $e;
            }
            throw new DownloadException('Failed to prepare video file for download.', 'PROVIDER_ERROR', 500, $e);
        } finally {
            RateLimiter::releaseJobSlot($slot);
        }
    }

    /**
     * @param string[] $extraHosts
     */
    private function fetchThumbnail(string $url, array $extraHosts): ?string
    {
        $alloc = TempFileManager::allocatePath('jpg');
        try {
            HttpClient::downloadToFile($url, $alloc['path'], $extraHosts, 10485760, 15);
            $mime = self::detectMime($alloc['path']);
            $extMap = [
                'image/jpeg' => ['jpg', 'image/jpeg'],
                'image/png'  => ['png', 'image/png'],
                'image/webp' => ['webp', 'image/webp'],
            ];
            if (!isset($extMap[$mime])) {
                @unlink($alloc['path']);
                return null;
            }
            [$ext, $cleanMime] = $extMap[$mime];
            $finalFilename = $alloc['token'] . '.' . $ext;
            $finalPath = TempFileManager::tempDir() . '/' . $finalFilename;
            if ($finalPath !== $alloc['path']) {
                @rename($alloc['path'], $finalPath);
            }
            TempFileManager::register($alloc['token'], $finalFilename, $cleanMime, 'thumb.' . $ext);
            return $alloc['token'];
        } catch (\Throwable) {
            if (is_file($alloc['path'])) {
                @unlink($alloc['path']);
            }
            return null;
        }
    }

    public static function detectMime(string $path): string
    {
        if (!function_exists('finfo_open') || !is_file($path)) {
            return '';
        }
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi === false) {
            return '';
        }
        $mime = finfo_file($fi, $path);
        unset($fi);
        return is_string($mime) ? strtolower($mime) : '';
    }

    private static function hasMp4Signature(string $path): bool
    {
        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return false;
        }
        $head = fread($fp, 16);
        fclose($fp);
        return is_string($head) && strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp';
    }

    /**
     * @return array{duration: ?float, width: ?int, height: ?int, sample_rate: ?int, channels: ?int, bitrate: ?int}
     */
    public static function probeMedia(string $path): array
    {
        $empty = ['duration' => null, 'width' => null, 'height' => null, 'sample_rate' => null, 'channels' => null, 'bitrate' => null];
        $ff = SystemCheck::detectFfmpeg(Setting::getSafe('ffmpeg_path', ''));
        if (!$ff['available'] || $ff['ffprobe'] === '' || !SystemCheck::canRunProcesses()) {
            return $empty;
        }

        $cmd = [
            $ff['ffprobe'],
            '-v', 'error',
            '-show_entries', 'format=duration,bit_rate:stream=codec_type,width,height,sample_rate,channels',
            '-of', 'json',
            $path,
        ];
        $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, SystemCheck::buildProcessEnv($ff['ffprobe']));
        if (!is_resource($proc)) {
            return $empty;
        }
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0 || !is_string($out) || $out === '') {
            return $empty;
        }
        $json = json_decode($out, true);
        if (!is_array($json)) {
            return $empty;
        }

        if (isset($json['format']['duration']) && is_numeric($json['format']['duration'])) {
            $empty['duration'] = (float) $json['format']['duration'];
        }
        if (isset($json['format']['bit_rate']) && is_numeric($json['format']['bit_rate'])) {
            $empty['bitrate'] = (int) round(((float) $json['format']['bit_rate']) / 1000);
        }
        foreach ($json['streams'] ?? [] as $stream) {
            if (!is_array($stream)) {
                continue;
            }
            if (($stream['codec_type'] ?? '') === 'video') {
                if (isset($stream['width']) && is_numeric($stream['width'])) {
                    $empty['width'] = (int) $stream['width'];
                }
                if (isset($stream['height']) && is_numeric($stream['height'])) {
                    $empty['height'] = (int) $stream['height'];
                }
            } elseif (($stream['codec_type'] ?? '') === 'audio') {
                if (isset($stream['sample_rate']) && is_numeric($stream['sample_rate'])) {
                    $empty['sample_rate'] = (int) $stream['sample_rate'];
                }
                if (isset($stream['channels']) && is_numeric($stream['channels'])) {
                    $empty['channels'] = (int) $stream['channels'];
                }
            }
        }
        return $empty;
    }
}
