<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

final class Response
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function json(array $payload, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('X-Content-Type-Options: nosniff');
        }
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function redirect(string $location, int $status = 302): never
    {
        // Guard against open redirects by allowing only relative root paths
        if (!str_starts_with($location, '/') || str_starts_with($location, '//')) {
            $location = '/';
        }
        $location = str_replace(["\r", "\n"], '', $location);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (!headers_sent()) {
            http_response_code($status);
            header('Location: ' . $location);
        }
        exit;
    }

    public static function flash(string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
        }
    }

    /**
     * @return array{type: string, message: string}|null
     */
    public static function pullFlash(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
            return null;
        }
        $flash = $_SESSION['_flash'];
        unset($_SESSION['_flash']);
        return [
            'type'    => (string) ($flash['type'] ?? 'info'),
            'message' => (string) ($flash['message'] ?? ''),
        ];
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $val = (float) $bytes;
        while ($val >= 1024 && $i < count($units) - 1) {
            $val /= 1024;
            $i++;
        }
        return ($i === 0 ? (string) (int) $val : number_format($val, $val < 10 ? 2 : 1)) . ' ' . $units[$i];
    }

    public static function formatDuration(?float $seconds): string
    {
        if ($seconds === null || $seconds <= 0) {
            return '';
        }
        $total = (int) round($seconds);
        $hrs = intdiv($total, 3600);
        $mins = intdiv($total % 3600, 60);
        $secs = $total % 60;
        if ($hrs > 0) {
            return sprintf('%d:%02d:%02d', $hrs, $mins, $secs);
        }
        return sprintf('%d:%02d', $mins, $secs);
    }
}
