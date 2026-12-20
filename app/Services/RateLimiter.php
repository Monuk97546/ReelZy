<?php

declare(strict_types=1);

namespace ReelZy\Services;

use ReelZy\Helpers\Logger;

final class RateLimiter
{
    private static ?string $resolvedLockDir = null;
    private static ?bool $flockAllowed = null;

    public static function canFlock(): bool
    {
        if (self::$flockAllowed !== null) {
            return self::$flockAllowed;
        }
        if (!function_exists('flock')) {
            self::$flockAllowed = false;
            return false;
        }
        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        self::$flockAllowed = !in_array('flock', $disabled, true);
        return self::$flockAllowed;
    }

    /**
     * Test real file creation inside a directory (some Android FUSE / SELinux mounts
     * report is_writable() === true even when creating or opening files fails).
     */
    public static function isDirWritable(string $dir): bool
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (!is_dir($dir) || !@is_writable($dir)) {
            return false;
        }
        $probe = rtrim($dir, "/\\") . DIRECTORY_SEPARATOR . '.rz_wr_' . getmypid() . '_' . mt_rand(1000, 9999);
        $fp = @fopen($probe, 'wb');
        if ($fp === false) {
            return false;
        }
        @fclose($fp);
        @unlink($probe);
        return true;
    }

    public static function supportsFlock(string $dir): bool
    {
        if (!self::canFlock()) {
            return false;
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (!is_dir($dir)) {
            return false;
        }
        $probe = rtrim($dir, "/\\") . DIRECTORY_SEPARATOR . '.rz_fl_' . getmypid() . '_' . mt_rand(1000, 9999);
        $fp = @fopen($probe, 'c+');
        if ($fp === false) {
            return false;
        }
        $wouldBlock = 0;
        $ok = @flock($fp, LOCK_EX | LOCK_NB, $wouldBlock);
        if ($ok) {
            @flock($fp, LOCK_UN);
        }
        @fclose($fp);
        @unlink($probe);
        return $ok || (bool) $wouldBlock;
    }

    /**
     * Return a deterministic, owner-only (0700) fallback directory inside system temp storage
     * (e.g. /data/data/com.termux/files/usr/tmp on Termux, which supports POSIX flock even when
     * the project lives on Android /sdcard/ FUSE storage or an unwritable folder).
     */
    public static function systemFallbackDir(string $sub): string
    {
        $candidates = [];
        $tmpEnv = trim((string) (getenv('TMPDIR') ?: ''));
        if ($tmpEnv !== '') {
            $candidates[] = $tmpEnv;
        }
        $sys = @sys_get_temp_dir();
        if (is_string($sys) && $sys !== '') {
            $candidates[] = $sys;
        }
        $prefix = trim((string) (getenv('PREFIX') ?: ''));
        if ($prefix !== '') {
            $candidates[] = rtrim($prefix, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'tmp';
        }
        if (PHP_OS_FAMILY !== 'Windows' && is_dir('/data/data/com.termux/files/usr/tmp')) {
            $candidates[] = '/data/data/com.termux/files/usr/tmp';
        }

        $rootHash = substr(sha1(defined('REELZY_ROOT') ? REELZY_ROOT : __DIR__), 0, 12);
        $safeSub = preg_replace('/[^a-z0-9_-]/i', '', $sub) ?: 'data';

        foreach (array_values(array_unique($candidates)) as $base) {
            $base = rtrim($base, "/\\");
            if ($base === '' || !is_dir($base)) {
                continue;
            }
            $root = $base . DIRECTORY_SEPARATOR . 'reelzy_' . $rootHash;
            if (!is_dir($root)) {
                @mkdir($root, 0700, true);
            }
            $dir = $root . DIRECTORY_SEPARATOR . $safeSub;
            if (!is_dir($dir)) {
                @mkdir($dir, 0700, true);
            }
            if (is_dir($dir) && self::isDirWritable($dir)) {
                return $dir;
            }
        }
        return '';
    }

    /**
     * Write a file using LOCK_EX when supported, retrying without LOCK_EX on filesystems
     * (such as Android /sdcard/ FUSE, sdcardfs, or NFS) where advisory locking fails.
     */
    public static function writeFile(string $path, string $data, int $flags = 0): bool
    {
        if (@file_put_contents($path, $data, $flags | LOCK_EX) !== false) {
            return true;
        }
        return @file_put_contents($path, $data, $flags) !== false;
    }

    public static function lockDir(): string
    {
        if (self::$resolvedLockDir !== null && is_dir(self::$resolvedLockDir)) {
            return self::$resolvedLockDir;
        }

        $primary = REELZY_ROOT . '/storage/locks';
        if (self::supportsFlock($primary)) {
            self::$resolvedLockDir = $primary;
            return $primary;
        }

        $primaryWritable = self::isDirWritable($primary);
        $fallback = self::systemFallbackDir('locks');
        if ($fallback !== '' && $fallback !== $primary && self::supportsFlock($fallback)) {
            self::$resolvedLockDir = $fallback;
            return $fallback;
        }

        if ($primaryWritable) {
            self::$resolvedLockDir = $primary;
        } elseif ($fallback !== '') {
            self::$resolvedLockDir = $fallback;
        } else {
            self::$resolvedLockDir = $primary;
        }
        return self::$resolvedLockDir;
    }

    /**
     * Check whether an identifier is currently rate-limited without recording a new hit.
     *
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public static function check(string $bucket, string $keyHash, int $maxAttempts, int $windowSeconds): array
    {
        return self::mutate($bucket, $keyHash, $maxAttempts, $windowSeconds, false);
    }

    /**
     * Check and consume one attempt atomically.
     *
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public static function hit(string $bucket, string $keyHash, int $maxAttempts, int $windowSeconds): array
    {
        return self::mutate($bucket, $keyHash, $maxAttempts, $windowSeconds, true);
    }

    public static function clear(string $bucket, string $keyHash): void
    {
        $file = self::bucketFile($bucket, $keyHash);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * Acquire one of N concurrent download/FFmpeg job slots using non-blocking flock.
     * Distinguishes real contention ($wouldBlock) from unsupported/unwritable lock storage
     * (e.g. Android /sdcard/ FUSE or read-only storage/locks), falling back to system temp
     * storage and failing open (like mutate()) only when file locking itself is unavailable.
     *
     * @return resource|true|null Lock handle (or `true` when locking is unavailable), or null if all slots are genuinely busy.
     */
    public static function acquireJobSlot(int $maxConcurrent): mixed
    {
        if (!self::canFlock()) {
            return true;
        }

        $maxConcurrent = max(1, min(32, $maxConcurrent));
        $staleSeconds = 300; // Exceeds max yt-dlp/FFmpeg timeout (120s) to recover from killed-process orphan FDs
        $primaryDir = self::lockDir();
        $triedDirs = [$primaryDir];
        $fallbackAdded = false;

        $anyWouldBlock = false;
        $lastError = '';

        for ($dIdx = 0; $dIdx < count($triedDirs); $dIdx++) {
            $dir = $triedDirs[$dIdx];
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            if (!is_dir($dir)) {
                $lastError = 'Lock directory missing: ' . $dir;
                continue;
            }

            $dirWouldBlock = false;
            for ($i = 0; $i < $maxConcurrent; $i++) {
                $path = rtrim($dir, "/\\") . DIRECTORY_SEPARATOR . 'job_slot_' . $i . '.lock';
                $fp = @fopen($path, 'c+');
                if ($fp === false) {
                    $lastError = 'Unable to open lock file: ' . $path;
                    continue;
                }

                $wouldBlock = 0;
                if (@flock($fp, LOCK_EX | LOCK_NB, $wouldBlock)) {
                    @ftruncate($fp, 0);
                    @rewind($fp);
                    @fwrite($fp, time() . ':' . getmypid());
                    @fflush($fp);
                    return $fp;
                }

                if ($wouldBlock) {
                    // Check for stale lock left behind if a prior worker crashed while a child kept the FD open
                    @rewind($fp);
                    $raw = @fread($fp, 32);
                    $lockTs = is_string($raw) ? (int) strtok($raw, ':') : 0;
                    if ($lockTs > 0 && (time() - $lockTs) > $staleSeconds) {
                        @fclose($fp);
                        @unlink($path);
                        $fp2 = @fopen($path, 'c+');
                        $wb2 = 0;
                        if ($fp2 !== false && @flock($fp2, LOCK_EX | LOCK_NB, $wb2)) {
                            @ftruncate($fp2, 0);
                            @rewind($fp2);
                            @fwrite($fp2, time() . ':' . getmypid());
                            @fflush($fp2);
                            return $fp2;
                        }
                        if ($fp2 !== false) {
                            @fclose($fp2);
                        }
                    } else {
                        @fclose($fp);
                    }
                    $dirWouldBlock = true;
                    $anyWouldBlock = true;
                    continue;
                }

                // flock() returned false with $wouldBlock === 0: unsupported on this filesystem
                $lastError = 'flock() unsupported on ' . $dir;
                @fclose($fp);
                break;
            }

            if ($dirWouldBlock) {
                // At least one slot in this lock directory is genuinely held by an active job
                return null;
            }

            if (!$fallbackAdded) {
                $fallbackAdded = true;
                $fallback = self::systemFallbackDir('locks');
                if ($fallback !== '' && !in_array($fallback, $triedDirs, true)) {
                    $triedDirs[] = $fallback;
                }
            }
        }

        if ($anyWouldBlock) {
            return null;
        }

        Logger::warning('Job slot locking unavailable; proceeding without file lock', [
            'reason' => $lastError !== '' ? $lastError : 'unknown',
        ]);
        return true;
    }

    public static function releaseJobSlot(mixed $handle): void
    {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    public static function cleanupStale(int $maxAgeSeconds = 86400): void
    {
        $files = @glob(self::lockDir() . '/rl_*.json');
        if (!is_array($files)) {
            return;
        }
        $cutoff = time() - $maxAgeSeconds;
        foreach ($files as $file) {
            if (@filemtime($file) !== false && @filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }

    /**
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    private static function mutate(string $bucket, string $keyHash, int $maxAttempts, int $windowSeconds, bool $record): array
    {
        if (!self::canFlock()) {
            return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
        }

        $file = self::bucketFile($bucket, $keyHash);
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
        }

        $now = time();
        $cutoff = $now - $windowSeconds;
        $timestamps = [];

        if (@flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $ts) {
                        if (is_int($ts) && $ts > $cutoff) {
                            $timestamps[] = $ts;
                        }
                    }
                }
            }

            if (count($timestamps) >= $maxAttempts) {
                $oldest = min($timestamps);
                $retryAfter = max(1, ($oldest + $windowSeconds) - $now);
                flock($fp, LOCK_UN);
                fclose($fp);
                return ['allowed' => false, 'remaining' => 0, 'retry_after' => $retryAfter];
            }

            if ($record) {
                $timestamps[] = $now;
                rewind($fp);
                ftruncate($fp, 0);
                fwrite($fp, json_encode(array_values($timestamps)) ?: '[]');
                fflush($fp);
            }

            $remaining = max(0, $maxAttempts - count($timestamps));
            flock($fp, LOCK_UN);
            fclose($fp);
            return ['allowed' => true, 'remaining' => $remaining, 'retry_after' => 0];
        }

        fclose($fp);
        return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    private static function bucketFile(string $bucket, string $keyHash): string
    {
        $safeBucket = preg_replace('/[^a-z0-9_-]/i', '', $bucket) ?: 'default';
        $safeKey = hash('sha256', $keyHash);
        return self::lockDir() . '/rl_' . $safeBucket . '_' . $safeKey . '.json';
    }
}
