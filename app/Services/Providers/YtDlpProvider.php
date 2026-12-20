<?php

declare(strict_types=1);

namespace ReelZy\Services\Providers;

use ReelZy\Helpers\Logger;
use ReelZy\Helpers\SystemCheck;
use ReelZy\Helpers\UrlValidator;
use ReelZy\Services\Contracts\DirectDownloadProviderInterface;
use ReelZy\Services\DownloadException;
use ReelZy\Services\HttpClient;
use ReelZy\Services\InstagramDownloader;

/**
 * Direct local CLI provider powered by yt-dlp for public Instagram Reels.
 *
 * Security notes:
 * - Never invokes a shell (uses PHP proc_open() with an explicit argv array and `--`).
 * - Strictly re-validates the canonical Instagram Reel URL before spawning yt-dlp.
 * - Disables external configs, plugins, browser cookies, caches, batch files, and `--exec`.
 * - Isolates downloads inside a per-job temporary directory and cleans it up in `finally`.
 * - Works without an API key on localhost, Termux/Android, VPS, and Docker (requires proc_open()).
 */
final class YtDlpProvider implements DirectDownloadProviderInterface
{
    private readonly string $configuredPath;
    private readonly string $ffmpegPath;

    public function __construct(string $configuredPath = '', string $ffmpegPath = '')
    {
        $this->configuredPath = trim($configuredPath);
        $this->ffmpegPath = trim($ffmpegPath);
    }

    public function getName(): string
    {
        return 'yt-dlp (Local CLI)';
    }

    public function isConfigured(): bool
    {
        $status = SystemCheck::detectYtDlp($this->configuredPath);
        return (bool) ($status['available'] ?? false);
    }

    public function fetchReel(string $canonicalUrl, string $shortcode): array
    {
        $this->assertSafeReelArgs($canonicalUrl, $shortcode);
        $yt = $this->requireBinary();
        $ff = SystemCheck::detectFfmpeg($this->ffmpegPath);

        $cmd = array_merge(
            $yt['command'],
            $this->baseHardenedArgs(0),
            [
                '-f', $this->formatSelector($ff['available']),
                '--simulate',
                '--dump-single-json',
                '--',
                $canonicalUrl,
            ]
        );

        $run = self::runProcess($cmd, $yt['command'][0], 45);
        if ($run['timed_out'] || !$run['ok']) {
            throw $this->classifyFailure($run, $shortcode);
        }

        $info = $this->decodeJsonOutput($run['stdout']);
        if ($info === null) {
            throw new DownloadException('yt-dlp returned invalid metadata for this Reel.', 'PROVIDER_ERROR', 502);
        }

        $extraHosts = InstagramDownloader::allowedExtraMediaHosts();
        $allowLocal = HttpClient::allowLocalTesting();
        $videoUrl = $this->extractDirectVideoUrl($info, $extraHosts, $allowLocal);
        if ($videoUrl === '') {
            throw new DownloadException(
                'yt-dlp did not return a downloadable public MP4 stream for this Reel.',
                'UNSUPPORTED',
                422
            );
        }

        $meta = $this->extractMetadata($info, $shortcode, $extraHosts, $allowLocal);
        $meta['video_url'] = $videoUrl;
        return $meta;
    }

    public function downloadReelToFile(
        string $canonicalUrl,
        string $shortcode,
        string $destMp4Path,
        int $maxBytes
    ): array {
        $this->assertSafeReelArgs($canonicalUrl, $shortcode);
        $yt = $this->requireBinary();
        $ff = SystemCheck::detectFfmpeg($this->ffmpegPath);

        $parentDir = dirname($destMp4Path);
        if (!is_dir($parentDir)) {
            @mkdir($parentDir, 0750, true);
        }
        $jobDir = $parentDir . DIRECTORY_SEPARATOR . 'yt_' . bin2hex(random_bytes(12));
        if (!@mkdir($jobDir, 0750, true)) {
            throw new DownloadException('Unable to create temporary workspace for download.', 'PROVIDER_ERROR', 500);
        }

        $maxMb = max(1, (int) ceil($maxBytes / 1048576));
        if (function_exists('set_time_limit')) {
            @set_time_limit(150);
        }

        try {
            $cmd = array_merge(
                $yt['command'],
                $this->baseHardenedArgs($maxMb),
                [
                    '-f', $this->formatSelector($ff['available']),
                    '--write-info-json',
                    '--paths', 'home:' . $jobDir,
                    '--paths', 'temp:' . $jobDir,
                    '-o', 'reel.%(ext)s',
                ]
            );

            if ($ff['available'] && $ff['binary'] !== '') {
                $cmd[] = '--ffmpeg-location';
                $cmd[] = dirname($ff['binary']);
                $cmd[] = '--merge-output-format';
                $cmd[] = 'mp4';
                $cmd[] = '--remux-video';
                $cmd[] = 'mp4';
            }

            $cmd[] = '--';
            $cmd[] = $canonicalUrl;

            $run = self::runProcess($cmd, $yt['command'][0], 120);
            $combinedLower = strtolower($run['stderr'] . "\n" . $run['stdout']);

            if (str_contains($combinedLower, 'larger than max-filesize')) {
                throw new DownloadException(
                    "This Reel exceeds the maximum allowed size ({$maxMb} MB).",
                    'FILE_TOO_LARGE',
                    413
                );
            }

            if ($run['timed_out'] || !$run['ok']) {
                throw $this->classifyFailure($run, $shortcode);
            }

            $mediaFile = self::findDownloadedVideo($jobDir);
            if ($mediaFile === null || !is_file($mediaFile)) {
                Logger::warning('yt-dlp exited 0 without producing a video file', [
                    'shortcode' => $shortcode,
                    'stderr'    => substr($run['stderr'], 0, 400),
                ]);
                throw new DownloadException(
                    'This link does not contain a downloadable video Reel.',
                    'UNSUPPORTED',
                    422
                );
            }

            $size = (int) @filesize($mediaFile);
            if ($size <= 0) {
                throw new DownloadException('Downloaded video file was empty.', 'PROVIDER_ERROR', 502);
            }
            if ($size > $maxBytes) {
                throw new DownloadException(
                    "This Reel exceeds the maximum allowed size ({$maxMb} MB).",
                    'FILE_TOO_LARGE',
                    413
                );
            }

            if (!@rename($mediaFile, $destMp4Path)) {
                if (!@copy($mediaFile, $destMp4Path)) {
                    throw new DownloadException('Failed to move downloaded video into temporary storage.', 'PROVIDER_ERROR', 500);
                }
                @unlink($mediaFile);
            }

            $info = [];
            $infoPath = $jobDir . DIRECTORY_SEPARATOR . 'reel.info.json';
            if (is_file($infoPath)) {
                $infoSize = (int) @filesize($infoPath);
                if ($infoSize > 0 && $infoSize <= 5242880) {
                    $decoded = json_decode((string) @file_get_contents($infoPath), true);
                    if (is_array($decoded)) {
                        $info = $decoded;
                    }
                }
            }

            $extraHosts = InstagramDownloader::allowedExtraMediaHosts();
            $allowLocal = HttpClient::allowLocalTesting();
            $meta = $this->extractMetadata($info, $shortcode, $extraHosts, $allowLocal);
            $meta['bytes'] = $size;
            return $meta;
        } finally {
            self::removeDirectory($jobDir);
        }
    }

    public function testConnection(): array
    {
        $start = microtime(true);
        $yt = SystemCheck::detectYtDlp($this->configuredPath, true);
        $latency = (int) round((microtime(true) - $start) * 1000);

        if (!$yt['available']) {
            return [
                'ok'         => false,
                'status'     => 'error',
                'message'    => $yt['reason'] !== '' ? $yt['reason'] : 'yt-dlp binary is not available on this server.',
                'http_code'  => 0,
                'latency_ms' => $latency,
            ];
        }

        $ff = SystemCheck::detectFfmpeg($this->ffmpegPath, false);
        $ffNote = $ff['available']
            ? ('FFmpeg v' . $ff['version'] . ' ready for HD video+audio merge & MP3 extraction.')
            : 'FFmpeg not detected — only single-stream progressive MP4 Reels with built-in audio can be saved.';

        $source = !empty($yt['bundled']) ? 'built-in bin/yt-dlp' : $yt['binary'];

        return [
            'ok'         => true,
            'status'     => 'connected',
            'message'    => 'yt-dlp ' . $yt['version'] . ' is ready (' . $source . '). ' . $ffNote,
            'http_code'  => 0,
            'latency_ms' => $latency,
        ];
    }

    /**
     * @return array{available: bool, binary: string, command: string[], python: string, bundled: bool, version: string, reason: string}
     */
    private function requireBinary(): array
    {
        $yt = SystemCheck::detectYtDlp($this->configuredPath);
        if (!$yt['available'] || $yt['command'] === []) {
            throw new DownloadException(
                $yt['reason'] !== ''
                    ? $yt['reason']
                    : 'yt-dlp is not installed or proc_open() is disabled on this server.',
                'API_NOT_CONFIGURED',
                503
            );
        }
        return $yt;
    }

    private function assertSafeReelArgs(string $canonicalUrl, string $shortcode): void
    {
        if (preg_match('#^https://www\.instagram\.com/reel/[A-Za-z0-9_-]{5,32}/$#', $canonicalUrl) !== 1
            || preg_match('/^[A-Za-z0-9_-]{5,32}$/', $shortcode) !== 1
        ) {
            throw new DownloadException('Please enter a valid public Instagram Reel URL.', 'INVALID_URL', 422);
        }
    }

    /**
     * @return string[]
     */
    private function baseHardenedArgs(int $maxMb): array
    {
        $args = [
            '--ignore-config',
            '--no-plugin-dirs',
            '--no-update',
            '--no-cache-dir',
            '--no-cookies',
            '--no-cookies-from-browser',
            '--no-exec',
            '--no-batch-file',
            '--no-mark-watched',
            '--no-playlist',
            '--playlist-items', '1',
            '--no-warnings',
            '--no-progress',
            '--color', 'never',
            '--no-part',
            '--no-mtime',
            '--force-overwrites',
            '--restrict-filenames',
            '--socket-timeout', '20',
            '--retries', '2',
            '--fragment-retries', '2',
            '--extractor-retries', '1',
        ];
        if ($maxMb > 0) {
            $args[] = '--max-filesize';
            $args[] = $maxMb . 'M';
        }
        return $args;
    }

    private function formatSelector(bool $hasFfmpeg): string
    {
        if ($hasFfmpeg) {
            // Prefer H.264/AAC MP4 for best mobile/Safari playback compatibility; fall back cleanly.
            return 'bv*[ext=mp4][vcodec^=avc]+ba[ext=m4a]/bv*[ext=mp4]+ba[ext=m4a]/b[ext=mp4]/bv*+ba/b';
        }
        return 'b[ext=mp4][vcodec!=none][acodec!=none]/b[ext=mp4]/b[vcodec!=none][acodec!=none]/b';
    }

    /**
     * @param array{ok: bool, exit_code: int, stdout: string, stderr: string, timed_out: bool} $run
     */
    private function classifyFailure(array $run, string $shortcode): DownloadException
    {
        if ($run['timed_out']) {
            Logger::warning('yt-dlp timed out', ['shortcode' => $shortcode]);
            return new DownloadException('yt-dlp timed out while downloading the Reel.', 'TIMEOUT', 504);
        }

        $rawErr = trim($run['stderr'] !== '' ? $run['stderr'] : $run['stdout']);
        // Strip verbose GitHub FAQ/issue boilerplate so admin logs stay concise
        $cleanErr = preg_replace('/\s*See\s+https:\/\/github\.com\/yt-dlp\/.*$/is', '', $rawErr) ?? $rawErr;
        $cleanErr = trim(preg_replace('/\s+/', ' ', $cleanErr) ?? $cleanErr);
        $cleanErr = substr($cleanErr, 0, 500);
        $lower = strtolower($rawErr);

        Logger::warning('yt-dlp download failed', [
            'shortcode' => $shortcode,
            'exit_code' => $run['exit_code'],
            'error'     => $cleanErr,
        ]);

        if (str_contains($lower, 'larger than max-filesize')) {
            return new DownloadException('Reel exceeds the maximum allowed file size.', 'FILE_TOO_LARGE', 413);
        }
        if (str_contains($lower, 'rate-limit')
            || str_contains($lower, 'rate limit')
            || str_contains($lower, '429')
            || str_contains($lower, 'too many requests')
            || str_contains($lower, 'please wait a few minutes')
        ) {
            return new DownloadException(
                $cleanErr !== '' ? $cleanErr : 'Instagram rate-limit reached.',
                'PROVIDER_RATE_LIMIT',
                429
            );
        }
        if (str_contains($lower, 'account is private')
            || str_contains($lower, 'is private')
            || str_contains($lower, 'private account')
            || str_contains($lower, 'follow this account')
        ) {
            return new DownloadException('This Reel belongs to a private account.', 'PRIVATE_CONTENT', 403);
        }
        if (str_contains($lower, 'empty media response')
            || str_contains($lower, 'http error 404')
            || str_contains($lower, 'not found')
            || str_contains($lower, 'does not exist')
            || str_contains($lower, "page isn't available")
            || str_contains($lower, 'has been removed')
            || str_contains($lower, 'has been deleted')
        ) {
            return new DownloadException(
                $cleanErr !== '' ? $cleanErr : 'Reel not found or unavailable without login.',
                'NOT_FOUND',
                404
            );
        }
        if (str_contains($lower, 'login required')
            || str_contains($lower, 'age-restricted')
            || str_contains($lower, 'inappropriate')
            || str_contains($lower, 'not available in your country')
            || str_contains($lower, 'copyright')
            || str_contains($lower, 'restricted')
            || str_contains($lower, 'http error 403')
            || str_contains($lower, 'http error 401')
        ) {
            return new DownloadException(
                $cleanErr !== '' ? $cleanErr : 'This Reel is restricted or requires login.',
                'RESTRICTED',
                403
            );
        }
        if (str_contains($lower, 'no video')
            || str_contains($lower, 'unsupported url')
            || str_contains($lower, 'requested format is not available')
        ) {
            return new DownloadException(
                $cleanErr !== '' ? $cleanErr : 'No supported video format found for this URL.',
                'UNSUPPORTED',
                422
            );
        }
        if (str_contains($lower, 'timed out') || str_contains($lower, 'timeout')) {
            return new DownloadException('Connection timed out while contacting Instagram.', 'TIMEOUT', 504);
        }

        return new DownloadException(
            $cleanErr !== '' ? ('yt-dlp error: ' . $cleanErr) : 'yt-dlp could not download this Reel.',
            'PROVIDER_ERROR',
            502
        );
    }

    /**
     * @param array<string, mixed> $info
     * @param string[] $extraHosts
     * @return array{video_url: string, thumbnail_url: string, title: string, author: string, duration: ?float, width: ?int, height: ?int}
     */
    private function extractMetadata(array $info, string $shortcode, array $extraHosts, bool $allowLocal): array
    {
        $title = '';
        foreach (['title', 'fulltitle', 'description'] as $k) {
            if (!empty($info[$k]) && is_string($info[$k])) {
                $candidate = trim(preg_replace('/\s+/', ' ', $info[$k]) ?? '');
                if ($candidate !== '') {
                    $title = $candidate;
                    break;
                }
            }
        }
        if ($title === '') {
            $title = 'Instagram Reel ' . $shortcode;
        }
        if (function_exists('mb_substr')) {
            $title = mb_substr($title, 0, 200);
        } else {
            $title = substr($title, 0, 200);
        }

        $author = '';
        foreach (['uploader', 'channel', 'creator', 'uploader_id'] as $k) {
            if (!empty($info[$k]) && is_string($info[$k])) {
                $candidate = trim($info[$k]);
                if ($candidate !== '') {
                    $author = substr($candidate, 0, 100);
                    break;
                }
            }
        }

        $duration = (isset($info['duration']) && is_numeric($info['duration']) && (float) $info['duration'] > 0)
            ? (float) $info['duration']
            : null;
        $width = (isset($info['width']) && is_numeric($info['width']) && (int) $info['width'] > 0)
            ? (int) $info['width']
            : null;
        $height = (isset($info['height']) && is_numeric($info['height']) && (int) $info['height'] > 0)
            ? (int) $info['height']
            : null;

        $thumbUrl = '';
        $thumbCandidate = isset($info['thumbnail']) && is_string($info['thumbnail']) ? trim($info['thumbnail']) : '';
        if ($thumbCandidate !== '' && UrlValidator::isAllowedMediaUrl($thumbCandidate, $extraHosts, $allowLocal)) {
            $thumbUrl = $thumbCandidate;
        }

        return [
            'video_url'     => '',
            'thumbnail_url' => $thumbUrl,
            'title'         => $title,
            'author'        => $author,
            'duration'      => $duration,
            'width'         => $width,
            'height'        => $height,
        ];
    }

    /**
     * @param array<string, mixed> $info
     * @param string[] $extraHosts
     */
    private function extractDirectVideoUrl(array $info, array $extraHosts, bool $allowLocal): string
    {
        if (!empty($info['url']) && is_string($info['url'])) {
            $u = trim($info['url']);
            if (UrlValidator::isAllowedMediaUrl($u, $extraHosts, $allowLocal)) {
                return $u;
            }
        }
        $formats = $info['formats'] ?? null;
        if (is_array($formats)) {
            for ($i = count($formats) - 1; $i >= 0; $i--) {
                $fmt = $formats[$i];
                if (!is_array($fmt) || empty($fmt['url']) || !is_string($fmt['url'])) {
                    continue;
                }
                $ext = strtolower((string) ($fmt['ext'] ?? ''));
                $vcodec = strtolower((string) ($fmt['vcodec'] ?? ''));
                $acodec = strtolower((string) ($fmt['acodec'] ?? ''));
                if ($ext === 'mp4' && $vcodec !== 'none' && $acodec !== 'none') {
                    $u = trim($fmt['url']);
                    if (UrlValidator::isAllowedMediaUrl($u, $extraHosts, $allowLocal)) {
                        return $u;
                    }
                }
            }
        }
        return '';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonOutput(string $stdout): ?array
    {
        $trimmed = trim($stdout);
        if ($trimmed === '') {
            return null;
        }
        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        // Fallback: check last JSON line if any informational line preceded it
        $lines = array_reverse(explode("\n", $trimmed));
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '' && str_starts_with($line, '{')) {
                $d = json_decode($line, true);
                if (is_array($d)) {
                    return $d;
                }
            }
        }
        return null;
    }

    private static function findDownloadedVideo(string $jobDir): ?string
    {
        $preferred = $jobDir . DIRECTORY_SEPARATOR . 'reel.mp4';
        if (is_file($preferred) && (int) @filesize($preferred) > 0) {
            return $preferred;
        }

        $entries = @scandir($jobDir);
        if (!is_array($entries)) {
            return null;
        }
        $videoExts = ['mp4', 'm4v', 'mov', 'webm', 'mkv'];
        foreach ($entries as $entry) {
            if (!str_starts_with($entry, 'reel.')) {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (!in_array($ext, $videoExts, true)) {
                continue;
            }
            $full = $jobDir . DIRECTORY_SEPARATOR . $entry;
            if (is_file($full) && (int) @filesize($full) > 0) {
                return $full;
            }
        }
        return null;
    }

    private static function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $entries = @scandir($dir);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $full = $dir . DIRECTORY_SEPARATOR . $entry;
                if (is_dir($full) && !is_link($full)) {
                    self::removeDirectory($full);
                } else {
                    @unlink($full);
                }
            }
        }
        @rmdir($dir);
    }

    /**
     * Execute yt-dlp without a shell using array syntax and enforce timeout & output caps.
     *
     * @param string[] $cmd
     * @return array{ok: bool, exit_code: int, stdout: string, stderr: string, timed_out: bool}
     */
    private static function runProcess(array $cmd, string $binaryPath, int $timeoutSeconds): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $env = SystemCheck::buildProcessEnv($binaryPath);
        $proc = @proc_open($cmd, $descriptors, $pipes, null, $env);
        if (!is_resource($proc)) {
            return [
                'ok'        => false,
                'exit_code' => -1,
                'stdout'    => '',
                'stderr'    => 'Could not spawn yt-dlp process.',
                'timed_out' => false,
            ];
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $maxOut = 2097152; // 2 MB cap for --dump-single-json
        $maxErr = 65536;
        $timedOut = false;
        $capturedExit = -1;
        $deadline = microtime(true) + $timeoutSeconds;

        while (true) {
            $read = [];
            if (!feof($pipes[1])) {
                $read[] = $pipes[1];
            }
            if (!feof($pipes[2])) {
                $read[] = $pipes[2];
            }
            if ($read !== []) {
                $write = null;
                $except = null;
                $remaining = max(0.0, $deadline - microtime(true));
                $sec = (int) min(1, floor($remaining));
                $usec = (int) (($remaining - floor($remaining)) * 1000000);
                if ($sec === 0 && $usec > 100000) {
                    $usec = 100000;
                }
                @stream_select($read, $write, $except, $sec, max(10000, $usec));

                foreach ($read as $stream) {
                    $chunk = fread($stream, 16384);
                    if ($chunk === false || $chunk === '') {
                        continue;
                    }
                    if ($stream === $pipes[1]) {
                        if (strlen($stdout) < $maxOut) {
                            $stdout .= substr($chunk, 0, $maxOut - strlen($stdout));
                        }
                    } elseif (strlen($stderr) < $maxErr) {
                        $stderr .= substr($chunk, 0, $maxErr - strlen($stderr));
                    }
                }
            } else {
                usleep(20000);
            }

            $status = proc_get_status($proc);
            if (!$status['running']) {
                $capturedExit = (int) $status['exitcode'];
                $restOut = stream_get_contents($pipes[1]);
                if (is_string($restOut) && strlen($stdout) < $maxOut) {
                    $stdout .= substr($restOut, 0, $maxOut - strlen($stdout));
                }
                $restErr = stream_get_contents($pipes[2]);
                if (is_string($restErr) && strlen($stderr) < $maxErr) {
                    $stderr .= substr($restErr, 0, $maxErr - strlen($stderr));
                }
                break;
            }

            if (microtime(true) >= $deadline) {
                $timedOut = true;
                @proc_terminate($proc, 15);
                usleep(250000);
                $st2 = proc_get_status($proc);
                if ($st2['running']) {
                    @proc_terminate($proc, 9);
                }
                break;
            }
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        $closeCode = proc_close($proc);
        $exitCode = $capturedExit !== -1 ? $capturedExit : $closeCode;

        return [
            'ok'        => !$timedOut && $exitCode === 0,
            'exit_code' => $exitCode,
            'stdout'    => $stdout,
            'stderr'    => trim($stderr),
            'timed_out' => $timedOut,
        ];
    }
}
