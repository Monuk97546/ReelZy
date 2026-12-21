<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

final class Logger
{
    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function write(string $level, string $message, array $context): void
    {
        $logDir = REELZY_ROOT . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        if (!is_writable($logDir)) {
            error_log('[ReelZy][' . $level . '] ' . $message);
            return;
        }

        // Redact sensitive keys automatically
        $sanitized = self::redact($context);
        $line = sprintf(
            "[%s] [%s] %s%s\n",
            gmdate('Y-m-d H:i:s'),
            $level,
            str_replace(["\r", "\n"], ' ', $message),
            $sanitized !== [] ? ' ' . json_encode($sanitized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : ''
        );

        $file = $logDir . '/app-' . gmdate('Y-m-d') . '.log';
        if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
            if (@file_put_contents($file, $line, FILE_APPEND) === false) {
                error_log('[ReelZy][' . $level . '] ' . $message);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function redact(array $data): array
    {
        $sensitive = ['password', 'pass', 'secret', 'token', 'api_key', 'apikey', 'authorization', 'key', 'cookie'];
        $out = [];
        foreach ($data as $k => $v) {
            $lk = strtolower((string) $k);
            $isSecret = false;
            foreach ($sensitive as $needle) {
                if (str_contains($lk, $needle)) {
                    $isSecret = true;
                    break;
                }
            }
            if ($isSecret) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v);
            } elseif (is_string($v) && strlen($v) > 500) {
                $out[$k] = substr($v, 0, 500) . '…';
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }
}
