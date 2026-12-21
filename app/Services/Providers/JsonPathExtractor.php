<?php

declare(strict_types=1);

namespace ReelZy\Services\Providers;

final class JsonPathExtractor
{
    /**
     * Extract a scalar or array value using dot-notation (supports numeric array indices, e.g. "data.0.url").
     */
    public static function get(array $data, string $path): mixed
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        $segments = explode('.', $path);
        $current = $data;
        foreach ($segments as $seg) {
            if (!is_array($current)) {
                return null;
            }
            if (array_key_exists($seg, $current)) {
                $current = $current[$seg];
            } elseif (ctype_digit($seg) && array_key_exists((int) $seg, $current)) {
                $current = $current[(int) $seg];
            } else {
                return null;
            }
        }
        return $current;
    }

    /**
     * @param string[] $candidates
     */
    public static function firstString(array $data, array $candidates, string $customPath = ''): string
    {
        if ($customPath !== '') {
            $val = self::get($data, $customPath);
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }
        foreach ($candidates as $path) {
            $val = self::get($data, $path);
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }
        return '';
    }

    /**
     * @param string[] $candidates
     */
    public static function firstFloat(array $data, array $candidates, string $customPath = ''): ?float
    {
        if ($customPath !== '') {
            $val = self::get($data, $customPath);
            if (is_numeric($val)) {
                return (float) $val;
            }
        }
        foreach ($candidates as $path) {
            $val = self::get($data, $path);
            if (is_numeric($val)) {
                return (float) $val;
            }
        }
        return null;
    }

    /**
     * @param string[] $candidates
     */
    public static function firstInt(array $data, array $candidates): ?int
    {
        foreach ($candidates as $path) {
            $val = self::get($data, $path);
            if (is_numeric($val) && (int) $val > 0) {
                return (int) $val;
            }
        }
        return null;
    }

    /**
     * Map common API payload response structures into normalized Reel metadata.
     *
     * @param array<string, string> $customPaths
     * @return array{video_url: string, thumbnail_url: string, title: string, author: string, duration: ?float, width: ?int, height: ?int}
     */
    public static function normalizeMedia(array $json, array $customPaths = []): array
    {
        $videoUrl = self::firstString($json, [
            'video_url',
            'videoUrl',
            'media_url',
            'mediaUrl',
            'download_url',
            'downloadUrl',
            'url',
            'media',
            'data.video_url',
            'data.videoUrl',
            'data.media_url',
            'data.download_url',
            'data.url',
            'data.media',
            'data.video',
            'data.0.video_url',
            'data.0.url',
            'data.0.download_url',
            'data.medias.0.url',
            'data.video_versions.0.url',
            'data.items.0.video_versions.0.url',
            'result.video_url',
            'result.url',
            'result.0.url',
            'medias.0.url',
            'media.0.url',
            'links.0.link',
            '0.video_url',
            '0.url',
        ], $customPaths['video'] ?? '');

        $thumbnailUrl = self::firstString($json, [
            'thumbnail_url',
            'thumbnailUrl',
            'thumbnail',
            'thumb',
            'cover',
            'poster',
            'image',
            'data.thumbnail_url',
            'data.thumbnail',
            'data.thumb',
            'data.cover',
            'data.0.thumbnail',
            'data.0.thumbnail_url',
            'data.image_versions2.candidates.0.url',
            'data.items.0.image_versions2.candidates.0.url',
            'result.thumbnail',
            'result.thumb',
            'result.0.thumbnail',
            '0.thumbnail',
        ], $customPaths['thumbnail'] ?? '');

        $title = self::firstString($json, [
            'title',
            'caption',
            'caption.text',
            'description',
            'data.title',
            'data.caption',
            'data.caption.text',
            'data.items.0.caption.text',
            'result.title',
            'result.caption',
            '0.title',
        ], $customPaths['title'] ?? '');

        $author = self::firstString($json, [
            'author',
            'username',
            'owner.username',
            'user.username',
            'data.author',
            'data.username',
            'data.owner.username',
            'data.user.username',
            'data.items.0.user.username',
            'result.author',
            'result.username',
        ], $customPaths['author'] ?? '');

        $duration = self::firstFloat($json, [
            'duration',
            'video_duration',
            'data.duration',
            'data.video_duration',
            'data.items.0.video_duration',
            'result.duration',
        ], $customPaths['duration'] ?? '');

        $width = self::firstInt($json, [
            'width',
            'data.width',
            'data.original_width',
            'data.video_versions.0.width',
            'data.items.0.original_width',
        ]);

        $height = self::firstInt($json, [
            'height',
            'data.height',
            'data.original_height',
            'data.video_versions.0.height',
            'data.items.0.original_height',
        ]);

        return [
            'video_url'     => $videoUrl,
            'thumbnail_url' => $thumbnailUrl,
            'title'         => $title,
            'author'        => ltrim($author, '@'),
            'duration'      => $duration,
            'width'         => $width,
            'height'        => $height,
        ];
    }

    /**
     * Detect meaningful error messages inside an API JSON response.
     */
    public static function extractErrorMessage(array $json): string
    {
        return self::firstString($json, [
            'error.message',
            'error',
            'message',
            'detail',
            'msg',
            'data.message',
            'data.error',
            'status_message',
        ]);
    }
}
