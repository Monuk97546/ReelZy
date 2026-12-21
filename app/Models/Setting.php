<?php

declare(strict_types=1);

namespace ReelZy\Models;

use ReelZy\Config\Database;
use ReelZy\Helpers\Crypto;

final class Setting
{
    /** @var array<string, string>|null */
    private static ?array $cache = null;
    /** @var array<string, string>|null */
    private static ?array $safeCache = null;

    /**
     * Built-in defaults used on public pages if the database is not configured yet
     * so visitors see the website instead of a maintenance/error wall.
     *
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return [
            'site_name'                     => 'ReelZy',
            'site_tagline'                  => 'Download Reels. Save Your Vibes.',
            'site_description'              => 'ReelZy is a fast, modern Instagram Reels Downloader and Reel Audio Downloader for saving public MP4 videos and MP3 audio tracks you own or have permission to download.',
            'site_logo'                     => '',
            'site_favicon'                  => '',
            'contact_email'                 => 'support@example.com',
            'contact_info'                  => 'For support, licensing, or copyright inquiries, please reach out to our team by email. We respond to valid takedown and permission requests promptly.',
            'maintenance_mode'              => '0',
            'maintenance_message'           => 'ReelZy is currently undergoing scheduled maintenance to improve performance. Please check back shortly.',
            'seo_title'                     => 'Instagram Reels Downloader – ReelZy',
            'seo_description'               => 'Download public Instagram Reels in original MP4 quality with ReelZy. Fast, secure, mobile-friendly Instagram Reels Downloader with no account required.',
            'seo_keywords'                  => 'Instagram Reels Downloader, download Instagram Reels, save Reels MP4, ReelZy',
            'seo_audio_title'               => 'Instagram Reel Audio Downloader – ReelZy',
            'seo_audio_description'         => 'Extract clean MP3 audio from supported public Instagram Reels using ReelZy. Preview tracks online and download high-quality MP3 files in seconds.',
            'seo_audio_keywords'            => 'Instagram Reel Audio Downloader, Reel to MP3, extract Instagram Reel audio, ReelZy',
            'api_provider'                  => 'ytdlp',
            'ytdlp_path'                    => '',
            'api_endpoint'                  => '',
            'api_host'                      => '',
            'api_key'                       => '',
            'api_method'                    => 'GET',
            'api_url_param'                 => 'url',
            'api_auth_header'               => 'Authorization',
            'api_auth_prefix'               => 'Bearer',
            'api_extra_headers'             => '',
            'api_path_video'                => '',
            'api_path_thumbnail'            => '',
            'api_path_title'                => '',
            'api_path_author'               => '',
            'api_path_duration'             => '',
            'api_allowed_media_hosts'       => '',
            'ffmpeg_path'                   => '',
            'default_audio_bitrate'         => '192',
            'max_file_size_mb'              => '150',
            'temp_file_ttl_minutes'         => '20',
            'max_concurrent_jobs'           => '4',
            'ads_enabled'                   => '0',
            'ads_show_label'                => '1',
        ];
    }

    /**
     * Load all settings in a single query and memoize for the current request.
     *
     * @return array<string, string>
     */
    public static function all(bool $fresh = false): array
    {
        if (!$fresh && self::$cache !== null) {
            return self::$cache;
        }
        $pdo = Database::connection();
        $stmt = $pdo->query('SELECT setting_key, setting_value FROM website_settings');
        $rows = $stmt->fetchAll();
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
        self::$cache = $map;
        self::$safeCache = $map;
        return $map;
    }

    /**
     * Load settings with automatic fallback to built-in defaults if DB is unreachable or not imported yet.
     *
     * @return array<string, string>
     */
    public static function allSafe(): array
    {
        if (self::$safeCache !== null) {
            return self::$safeCache;
        }
        try {
            $loaded = self::all();
            self::$safeCache = array_merge(self::defaults(), $loaded);
            return self::$safeCache;
        } catch (\Throwable) {
            self::$safeCache = self::defaults();
            return self::$safeCache;
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function getSafe(string $key, string $default = ''): string
    {
        $all = self::allSafe();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $val = self::get($key, $default ? '1' : '0');
        return in_array(strtolower(trim($val)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function boolSafe(string $key, bool $default = false): bool
    {
        $val = self::getSafe($key, $default ? '1' : '0');
        return in_array(strtolower(trim($val)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $val = trim(self::get($key, (string) $default));
        return is_numeric($val) ? (int) $val : $default;
    }

    public static function intSafe(string $key, int $default = 0): int
    {
        $val = trim(self::getSafe($key, (string) $default));
        return is_numeric($val) ? (int) $val : $default;
    }

    public static function set(string $key, string $value): void
    {
        self::setMany([$key => $value]);
    }

    /**
     * @param array<string, string> $pairs
     */
    public static function setMany(array $pairs): void
    {
        if ($pairs === []) {
            return;
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO website_settings (setting_key, setting_value, updated_at)
             VALUES (:k, :v, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = UTC_TIMESTAMP()'
        );
        $pdo->beginTransaction();
        try {
            foreach ($pairs as $k => $v) {
                $stmt->execute([':k' => substr((string) $k, 0, 100), ':v' => $v]);
                if (self::$cache !== null) {
                    self::$cache[(string) $k] = $v;
                }
                if (self::$safeCache !== null) {
                    self::$safeCache[(string) $k] = $v;
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function getDecryptedApiKey(): string
    {
        return Crypto::decrypt(self::get('api_key', ''));
    }

    public static function hasApiKey(): bool
    {
        return self::getDecryptedApiKey() !== '';
    }

    public static function isPlacementEnabled(string $placement): bool
    {
        if (!self::bool('ads_enabled', true)) {
            return false;
        }
        return self::bool('ad_placement_' . $placement, true);
    }

    public static function isPlacementEnabledSafe(string $placement): bool
    {
        if (!self::boolSafe('ads_enabled', false)) {
            return false;
        }
        return self::boolSafe('ad_placement_' . $placement, true);
    }

    public static function clearCache(): void
    {
        self::$cache = null;
        self::$safeCache = null;
    }
}
