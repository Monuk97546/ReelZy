<?php

declare(strict_types=1);

namespace ReelZy\Services;

use ReelZy\Helpers\Logger;
use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;
use ReelZy\Helpers\SystemCheck;
use ReelZy\Helpers\UrlValidator;
use ReelZy\Models\Setting;

final class AudioExtractor
{
    private readonly VideoDownloader $videoDownloader;

    public function __construct(?VideoDownloader $videoDownloader = null)
    {
        $this->videoDownloader = $videoDownloader ?? new VideoDownloader();
    }

    /**
     * Check whether the server can perform MP3 audio extraction right now.
     *
     * @return array{available: bool, version: string, reason: string, has_mp3: bool}
     */
    public static function status(): array
    {
        $ff = SystemCheck::detectFfmpeg(Setting::getSafe('ffmpeg_path', ''));
        return [
            'available' => $ff['available'] && $ff['has_mp3'],
            'version'   => $ff['version'],
            'has_mp3'   => $ff['has_mp3'],
            'reason'    => $ff['reason'],
        ];
    }

    /**
     * Validate URL, fetch authorized Reel video, extract MP3 audio using FFmpeg, and remove temp MP4.
     *
     * @return array{
     *   shortcode: string,
     *   canonical_url: string,
     *   title: string,
     *   author: string,
     *   duration: ?float,
     *   duration_formatted: string,
     *   bitrate_kbps: int,
     *   sample_rate: int,
     *   channels: int,
     *   size_bytes: int,
     *   size_formatted: string,
     *   audio_token: string,
     *   thumbnail_token: ?string,
     *   format: string
     * }
     */
    public function extractAudio(string $rawUrl, ?int $requestedBitrate = null): array
    {
        // Validate URL first so users get instant URL validation feedback
        $validation = UrlValidator::validateInstagramReelUrl($rawUrl);
        if (!$validation['valid']) {
            throw new DownloadException(
                (string) ($validation['error'] ?? 'Invalid Instagram Reel URL.'),
                'INVALID_URL',
                422
            );
        }

        $ff = SystemCheck::detectFfmpeg(Setting::getSafe('ffmpeg_path', ''));
        if (!$ff['available'] || !$ff['has_mp3']) {
            throw new DownloadException(
                $ff['reason'] !== ''
                    ? $ff['reason']
                    : 'Audio extraction is currently unavailable because FFmpeg (with libmp3lame) is not installed on this server.',
                'FFMPEG_UNAVAILABLE',
                503
            );
        }

        $allowedBitrates = [128, 192, 256, 320];
        $defaultBitrate = Setting::intSafe('default_audio_bitrate', 192);
        $bitrate = ($requestedBitrate !== null && in_array($requestedBitrate, $allowedBitrates, true))
            ? $requestedBitrate
            : (in_array($defaultBitrate, $allowedBitrates, true) ? $defaultBitrate : 192);

        // Fetch MP4 temporarily without exposing a video download token
        $video = $this->videoDownloader->fetchVideo($rawUrl, false);
        $inputMp4 = $video['video_path'];
        $thumbToken = $video['thumbnail_token'];

        $slot = RateLimiter::acquireJobSlot(Setting::intSafe('max_concurrent_jobs', 4));
        if ($slot === null) {
            @unlink($inputMp4);
            if ($thumbToken !== null) {
                TempFileManager::removeToken($thumbToken);
            }
            throw new DownloadException(
                'The server is currently busy extracting audio. Please try again in a few seconds.',
                'BUSY',
                429
            );
        }

        $mp3Alloc = TempFileManager::allocatePath('mp3');

        try {
            $cmd = [
                $ff['binary'],
                '-y',
                '-hide_banner',
                '-loglevel', 'error',
                '-i', $inputMp4,
                '-map', '0:a:0',
                '-vn',
                '-sn',
                '-dn',
                '-c:a', 'libmp3lame',
                '-b:a', $bitrate . 'k',
                '-ar', '44100',
                '-ac', '2',
                '-id3v2_version', '3',
                '-metadata', 'title=' . str_replace(["\0", "\r", "\n"], ' ', $video['title'] !== '' ? substr($video['title'], 0, 120) : ('Reel ' . $video['shortcode'])),
                '-metadata', 'artist=' . str_replace(["\0", "\r", "\n"], ' ', $video['author'] !== '' ? substr($video['author'], 0, 100) : 'Instagram Creator'),
                '-metadata', 'comment=Extracted with ReelZy',
                $mp3Alloc['path'],
            ];

            $run = self::runFfmpeg($cmd, 90);
            if (!$run['ok'] || !is_file($mp3Alloc['path']) || (int) filesize($mp3Alloc['path']) === 0) {
                if (str_contains(strtolower($run['stderr']), 'matches no streams') || str_contains(strtolower($run['stderr']), 'does not contain any stream')) {
                    throw new DownloadException(
                        'This Reel does not contain an audio track to extract.',
                        'UNSUPPORTED',
                        422
                    );
                }
                Logger::error('FFmpeg audio extraction failed', ['exit_code' => $run['exit_code'], 'stderr' => $run['stderr']]);
                throw new DownloadException(
                    $run['timed_out']
                        ? 'Audio extraction timed out. Please try a shorter Reel.'
                        : 'FFmpeg failed to convert the Reel audio into MP3.',
                    'EXTRACTION_FAILED',
                    500
                );
            }

            $probed = VideoDownloader::probeMedia($mp3Alloc['path']);
            $duration = $probed['duration'] ?? $video['duration'];
            $sizeBytes = (int) filesize($mp3Alloc['path']);
            $downloadName = 'reelzy-' . Security::sanitizeFilename($video['shortcode'], 'audio') . '.mp3';

            TempFileManager::register($mp3Alloc['token'], $mp3Alloc['filename'], 'audio/mpeg', $downloadName);

            return [
                'shortcode'          => $video['shortcode'],
                'canonical_url'      => $video['canonical_url'],
                'title'              => $video['title'],
                'author'             => $video['author'],
                'duration'           => $duration,
                'duration_formatted' => Response::formatDuration($duration),
                'bitrate_kbps'       => $bitrate,
                'sample_rate'        => $probed['sample_rate'] ?? 44100,
                'channels'           => $probed['channels'] ?? 2,
                'size_bytes'         => $sizeBytes,
                'size_formatted'     => Response::formatBytes($sizeBytes),
                'audio_token'        => $mp3Alloc['token'],
                'thumbnail_token'    => $thumbToken,
                'format'             => 'MP3',
            ];
        } catch (\Throwable $e) {
            if (is_file($mp3Alloc['path'])) {
                @unlink($mp3Alloc['path']);
            }
            if ($thumbToken !== null) {
                TempFileManager::removeToken($thumbToken);
            }
            if ($e instanceof DownloadException) {
                throw $e;
            }
            throw new DownloadException('Failed to extract audio from this Reel.', 'EXTRACTION_FAILED', 500, $e);
        } finally {
            // Always clean up intermediate MP4 immediately
            if (is_file($inputMp4)) {
                @unlink($inputMp4);
            }
            RateLimiter::releaseJobSlot($slot);
        }
    }

    /**
     * Execute FFmpeg without a shell using array syntax and enforce timeout.
     *
     * @param string[] $cmd
     * @return array{ok: bool, exit_code: int, stderr: string, timed_out: bool}
     */
    private static function runFfmpeg(array $cmd, int $timeoutSeconds): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open($cmd, $descriptors, $pipes, null, SystemCheck::buildProcessEnv((string) ($cmd[0] ?? '')));
        if (!is_resource($proc)) {
            return ['ok' => false, 'exit_code' => -1, 'stderr' => 'Could not spawn FFmpeg process.', 'timed_out' => false];
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stderr = '';
        $timedOut = false;
        $capturedExit = -1;
        $deadline = microtime(true) + $timeoutSeconds;

        while (true) {
            $errChunk = fread($pipes[2], 8192);
            if ($errChunk !== false && $errChunk !== '' && strlen($stderr) < 16384) {
                $stderr .= $errChunk;
            }
            fread($pipes[1], 8192);
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $capturedExit = (int) $status['exitcode'];
                $rest = stream_get_contents($pipes[2]);
                if (is_string($rest) && strlen($stderr) < 16384) {
                    $stderr .= $rest;
                }
                break;
            }
            if (microtime(true) >= $deadline) {
                $timedOut = true;
                @proc_terminate($proc, 15);
                usleep(200000);
                $st2 = proc_get_status($proc);
                if ($st2['running']) {
                    @proc_terminate($proc, 9);
                }
                break;
            }
            usleep(30000);
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        $closeCode = proc_close($proc);
        $exitCode = $capturedExit !== -1 ? $capturedExit : $closeCode;

        return [
            'ok'        => !$timedOut && $exitCode === 0,
            'exit_code' => $exitCode,
            'stderr'    => trim($stderr),
            'timed_out' => $timedOut,
        ];
    }
}
