<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

final class Upload
{
    /**
     * Safely handle an uploaded logo or favicon image.
     *
     * @param array<string, mixed> $file $_FILES entry
     * @param string[] $allowedExts
     * @return array{ok: bool, path?: string, error?: string}
     */
    public static function saveImage(array $file, string $prefix, array $allowedExts, int $maxBytes): array
    {
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'No file uploaded.'];
        }
        if ($err !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File upload failed (error code ' . $err . ').'];
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Invalid upload source.'];
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            return ['ok' => false, 'error' => 'File must be smaller than ' . Response::formatBytes($maxBytes) . '.'];
        }

        $origName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            return ['ok' => false, 'error' => 'Allowed file types: ' . strtoupper(implode(', ', $allowedExts)) . '.'];
        }

        $mime = '';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi !== false) {
                $detected = finfo_file($fi, $tmp);
                $mime = is_string($detected) ? strtolower($detected) : '';
                unset($fi);
            }
        }

        $mimeMap = [
            'png'  => ['image/png'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'webp' => ['image/webp'],
            'ico'  => ['image/x-icon', 'image/vnd.microsoft.icon', 'application/octet-stream'],
            'svg'  => ['image/svg+xml', 'text/plain', 'text/xml', 'application/xml'],
        ];

        if ($mime !== '' && isset($mimeMap[$ext]) && !in_array($mime, $mimeMap[$ext], true)) {
            return ['ok' => false, 'error' => 'Uploaded file contents do not match its extension.'];
        }

        $uploadDir = REELZY_ROOT . '/public/uploads';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }
        if (!is_writable($uploadDir)) {
            return ['ok' => false, 'error' => 'The public/uploads directory is not writable.'];
        }

        $filename = $prefix . '-' . bin2hex(random_bytes(10)) . '.' . $ext;
        $dest = $uploadDir . '/' . $filename;

        if ($ext === 'svg') {
            $raw = file_get_contents($tmp);
            if ($raw === false || !str_contains(strtolower($raw), '<svg')) {
                return ['ok' => false, 'error' => 'Invalid SVG file.'];
            }
            $sanitized = self::sanitizeSvg($raw);
            if (@file_put_contents($dest, $sanitized, LOCK_EX) === false && @file_put_contents($dest, $sanitized) === false) {
                return ['ok' => false, 'error' => 'Could not save uploaded SVG.'];
            }
        } else {
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                $info = @getimagesize($tmp);
                if ($info === false) {
                    return ['ok' => false, 'error' => 'Uploaded file is not a valid raster image.'];
                }
            }
            if (!move_uploaded_file($tmp, $dest)) {
                return ['ok' => false, 'error' => 'Could not move uploaded file to destination.'];
            }
        }

        @chmod($dest, 0644);
        return ['ok' => true, 'path' => '/uploads/' . $filename];
    }

    public static function deleteOld(?string $publicPath): void
    {
        if ($publicPath === null || !str_starts_with($publicPath, '/uploads/')) {
            return;
        }
        $basename = basename($publicPath);
        if (!preg_match('/^[a-z0-9_-]+\.(png|jpe?g|webp|ico|svg)$/i', $basename)) {
            return;
        }
        $full = REELZY_ROOT . '/public/uploads/' . $basename;
        if (is_file($full)) {
            @unlink($full);
        }
    }

    private static function sanitizeSvg(string $svg): string
    {
        // Strip XML/DOCTYPE/ENTITY, script, foreignObject, iframe, event handlers, and javascript: URIs
        $svg = preg_replace('/<!DOCTYPE[^>]*>/i', '', $svg) ?? $svg;
        $svg = preg_replace('/<!ENTITY[^>]*>/i', '', $svg) ?? $svg;
        $svg = preg_replace('#<(script|foreignObject|iframe|object|embed|meta|link)\b[^>]*>.*?</\1>#is', '', $svg) ?? $svg;
        $svg = preg_replace('#<(script|foreignObject|iframe|object|embed|meta|link)\b[^>]*/>#is', '', $svg) ?? $svg;
        $svg = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $svg) ?? $svg;
        $svg = preg_replace('/(?:href|xlink:href)\s*=\s*(?:"\s*(?:javascript|data:text\/html)[^"]*"|\'\s*(?:javascript|data:text\/html)[^\']*\')/i', '', $svg) ?? $svg;
        return trim($svg);
    }
}
