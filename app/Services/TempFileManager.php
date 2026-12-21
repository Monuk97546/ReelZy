<?php

declare(strict_types=1);

namespace ReelZy\Services;

use ReelZy\Helpers\Security;
use ReelZy\Models\Setting;

final class TempFileManager
{
    private static ?string $resolvedTempDir = null;

    public static function tempDir(): string
    {
        if (self::$resolvedTempDir !== null && is_dir(self::$resolvedTempDir)) {
            return self::$resolvedTempDir;
        }
        $primary = REELZY_ROOT . '/storage/temp';
        if (RateLimiter::isDirWritable($primary)) {
            self::$resolvedTempDir = $primary;
            return $primary;
        }
        $fallback = RateLimiter::systemFallbackDir('temp');
        if ($fallback !== '') {
            self::$resolvedTempDir = $fallback;
            return $fallback;
        }
        self::$resolvedTempDir = $primary;
        return $primary;
    }

    /**
     * Allocate a unique random temp file path inside storage/temp.
     */
    public static function allocatePath(string $extension): array
    {
        $ext = preg_replace('/[^a-z0-9]/i', '', strtolower($extension)) ?: 'bin';
        $token = bin2hex(random_bytes(24)); // 48 hex chars
        $filename = $token . '.' . $ext;
        return [
            'token'    => $token,
            'filename' => $filename,
            'path'     => self::tempDir() . '/' . $filename,
        ];
    }

    /**
     * Register a downloaded or extracted temp file with a strict token, MIME, owner hash, and expiry.
     */
    public static function register(
        string $token,
        string $filename,
        string $mime,
        string $downloadName,
        ?int $ttlMinutes = null
    ): void {
        if (!self::isValidToken($token)) {
            throw new \InvalidArgumentException('Invalid media token.');
        }
        $ttl = $ttlMinutes ?? max(5, min(180, Setting::intSafe('temp_file_ttl_minutes', 20)));
        $meta = [
            'filename'      => basename($filename),
            'mime'          => $mime,
            'download_name' => $downloadName,
            'owner'         => Security::sessionOwnerHash(),
            'created_at'    => time(),
            'expires_at'    => time() + ($ttl * 60),
        ];
        $metaPath = self::tempDir() . '/' . $token . '.meta.json';
        $json = json_encode($meta, JSON_UNESCAPED_SLASHES) ?: '{}';
        if (!RateLimiter::writeFile($metaPath, $json)) {
            throw new DownloadException('Unable to save temporary media metadata.', 'PROVIDER_ERROR', 500);
        }
    }

    /**
     * Resolve a verified temp file strictly inside storage/temp.
     *
     * @return array{path: string, mime: string, download_name: string, size: int}|null
     */
    public static function resolve(string $token, bool $verifyOwner = true): ?array
    {
        if (!self::isValidToken($token)) {
            return null;
        }
        $baseDir = realpath(self::tempDir());
        if ($baseDir === false) {
            return null;
        }

        $metaPath = $baseDir . DIRECTORY_SEPARATOR . $token . '.meta.json';
        if (!is_file($metaPath)) {
            return null;
        }

        $raw = @file_get_contents($metaPath);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $meta = json_decode($raw, true);
        if (!is_array($meta)) {
            return null;
        }

        if (((int) ($meta['expires_at'] ?? 0)) < time()) {
            self::removeToken($token);
            return null;
        }

        if ($verifyOwner) {
            $expectedOwner = (string) ($meta['owner'] ?? '');
            if ($expectedOwner === '' || !hash_equals($expectedOwner, Security::sessionOwnerHash())) {
                return null;
            }
        }

        $filename = basename((string) ($meta['filename'] ?? ''));
        if (!preg_match('/^[a-f0-9]{48}\.(mp4|mp3|jpg|jpeg|png|webp)$/', $filename)) {
            return null;
        }

        $filePath = realpath($baseDir . DIRECTORY_SEPARATOR . $filename);
        if ($filePath === false || !str_starts_with($filePath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($filePath)) {
            return null;
        }

        return [
            'path'          => $filePath,
            'mime'          => (string) ($meta['mime'] ?? 'application/octet-stream'),
            'download_name' => (string) ($meta['download_name'] ?? 'reelzy-media'),
            'size'          => (int) filesize($filePath),
        ];
    }

    public static function removeToken(string $token): void
    {
        if (!self::isValidToken($token)) {
            return;
        }
        $dir = self::tempDir();
        $metaPath = $dir . '/' . $token . '.meta.json';
        if (is_file($metaPath)) {
            $meta = json_decode((string) @file_get_contents($metaPath), true);
            if (is_array($meta) && !empty($meta['filename'])) {
                $target = $dir . '/' . basename((string) $meta['filename']);
                if (is_file($target)) {
                    @unlink($target);
                }
            }
            @unlink($metaPath);
        }
    }

    /**
     * Stream a verified temp file safely with HTTP Range support for audio/video scrubbing.
     */
    public static function stream(array $item, bool $asAttachment = false): never
    {
        $path = $item['path'];
        $size = $item['size'];
        $mime = $item['mime'];
        $name = preg_replace('/[^A-Za-z0-9._-]/', '-', $item['download_name']) ?: 'reelzy-media';

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=600');
        header('Accept-Ranges: bytes');
        header('Content-Type: ' . $mime);

        if ($asAttachment) {
            header('Content-Disposition: attachment; filename="' . $name . '"');
        } else {
            header('Content-Disposition: inline; filename="' . $name . '"');
        }

        $start = 0;
        $end = $size - 1;
        $length = $size;

        if (!$asAttachment && isset($_SERVER['HTTP_RANGE']) && is_string($_SERVER['HTTP_RANGE']) && $size > 0) {
            if (preg_match('/bytes=(\d*)-(\d*)/i', $_SERVER['HTTP_RANGE'], $m)) {
                $rStart = $m[1] === '' ? 0 : (int) $m[1];
                $rEnd = $m[2] === '' ? ($size - 1) : (int) $m[2];
                if ($m[1] === '' && $m[2] !== '') {
                    $suffix = (int) $m[2];
                    $rStart = max(0, $size - $suffix);
                    $rEnd = $size - 1;
                }
                if ($rStart >= $size || $rStart > $rEnd) {
                    http_response_code(416);
                    header("Content-Range: bytes */{$size}");
                    exit;
                }
                $start = $rStart;
                $end = min($size - 1, $rEnd);
                $length = ($end - $start) + 1;
                http_response_code(206);
                header("Content-Range: bytes {$start}-{$end}/{$size}");
            }
        }

        header('Content-Length: ' . (string) $length);

        $fp = fopen($path, 'rb');
        if ($fp === false) {
            http_response_code(404);
            exit;
        }
        if ($start > 0) {
            fseek($fp, $start);
        }

        $remaining = $length;
        $chunkSize = 65536;
        while ($remaining > 0 && !feof($fp) && connection_status() === CONNECTION_NORMAL) {
            $read = (int) min($chunkSize, $remaining);
            $buf = fread($fp, $read);
            if ($buf === false || $buf === '') {
                break;
            }
            echo $buf;
            flush();
            $remaining -= strlen($buf);
        }
        fclose($fp);
        exit;
    }

    /**
     * Run opportunistic cleanup at most once every 5 minutes (no cron required on shared hosting).
     */
    public static function maybeCleanup(): void
    {
        $stamp = RateLimiter::lockDir() . '/last_cleanup.txt';
        $last = is_file($stamp) ? (int) @file_get_contents($stamp) : 0;
        if ((time() - $last) < 300) {
            return;
        }
        RateLimiter::writeFile($stamp, (string) time());
        self::cleanup(false);
        RateLimiter::cleanupStale();
    }

    /**
     * Delete expired temp files (or all temp files when $forceAll = true).
     *
     * @return array{deleted: int, bytes_freed: int}
     */
    public static function cleanup(bool $forceAll = false): array
    {
        $dir = self::tempDir();
        $deleted = 0;
        $freed = 0;
        $now = time();
        $orphanAge = max(600, Setting::intSafe('temp_file_ttl_minutes', 20) * 60 + 300);

        $entries = @scandir($dir);
        if (!is_array($entries)) {
            return ['deleted' => 0, 'bytes_freed' => 0];
        }

        $protected = ['.gitkeep', '.htaccess', '.', '..'];
        foreach ($entries as $entry) {
            if (in_array($entry, $protected, true)) {
                continue;
            }
            $full = $dir . '/' . $entry;
            if (is_dir($full) && !is_link($full) && str_starts_with($entry, 'yt_')) {
                $mtime = (int) @filemtime($full);
                if ($forceAll || ($now - $mtime) > $orphanAge) {
                    $subEntries = @scandir($full);
                    if (is_array($subEntries)) {
                        foreach ($subEntries as $sub) {
                            if ($sub === '.' || $sub === '..') {
                                continue;
                            }
                            $subFull = $full . '/' . $sub;
                            if (is_file($subFull) || is_link($subFull)) {
                                $sz = (int) @filesize($subFull);
                                if (@unlink($subFull)) {
                                    $deleted++;
                                    $freed += $sz;
                                }
                            }
                        }
                    }
                    @rmdir($full);
                }
                continue;
            }
            if (!is_file($full)) {
                continue;
            }

            if ($forceAll) {
                $sz = (int) @filesize($full);
                if (@unlink($full)) {
                    $deleted++;
                    $freed += $sz;
                }
                continue;
            }

            if (str_ends_with($entry, '.meta.json')) {
                $meta = json_decode((string) @file_get_contents($full), true);
                $exp = is_array($meta) ? (int) ($meta['expires_at'] ?? 0) : 0;
                if ($exp < $now) {
                    if (is_array($meta) && !empty($meta['filename'])) {
                        $media = $dir . '/' . basename((string) $meta['filename']);
                        if (is_file($media)) {
                            $sz = (int) @filesize($media);
                            if (@unlink($media)) {
                                $deleted++;
                                $freed += $sz;
                            }
                        }
                    }
                    $sz = (int) @filesize($full);
                    if (@unlink($full)) {
                        $deleted++;
                        $freed += $sz;
                    }
                }
                continue;
            }

            // Orphan media files with no meta file older than threshold
            $token = pathinfo($entry, PATHINFO_FILENAME);
            $hasMeta = is_file($dir . '/' . $token . '.meta.json');
            $mtime = (int) @filemtime($full);
            if (!$hasMeta && ($now - $mtime) > $orphanAge) {
                $sz = (int) @filesize($full);
                if (@unlink($full)) {
                    $deleted++;
                    $freed += $sz;
                }
            }
        }

        return ['deleted' => $deleted, 'bytes_freed' => $freed];
    }

    /**
     * @return array{files: int, bytes: int}
     */
    public static function stats(): array
    {
        $dir = self::tempDir();
        $files = 0;
        $bytes = 0;
        $entries = @scandir($dir);
        if (!is_array($entries)) {
            return ['files' => 0, 'bytes' => 0];
        }
        foreach ($entries as $entry) {
            if (in_array($entry, ['.', '..', '.gitkeep', '.htaccess'], true) || str_ends_with($entry, '.meta.json')) {
                continue;
            }
            $full = $dir . '/' . $entry;
            if (is_file($full)) {
                $files++;
                $bytes += (int) @filesize($full);
            }
        }
        return ['files' => $files, 'bytes' => $bytes];
    }

    public static function isValidToken(string $token): bool
    {
        return preg_match('/^[a-f0-9]{48}$/', $token) === 1;
    }
}
