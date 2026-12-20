<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

final class Env
{
    /** @var array<string, string> */
    private static array $values = [];
    private static bool $loaded = false;
    private static ?string $loadedPath = null;

    public static function loadedPath(): ?string
    {
        return self::$loadedPath;
    }

    public static function load(string $path): void
    {
        if (self::$loaded || !is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $idx => $line) {
            if ($idx === 0 && str_starts_with($line, "\xEF\xBB\xBF")) {
                $line = substr($line, 3);
            }
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (str_starts_with($trimmed, 'export ')) {
                $trimmed = ltrim(substr($trimmed, 7));
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));

            if ($key === '' || !preg_match('/^[A-Z0-9_]+$/i', $key)) {
                continue;
            }

            if (strlen($val) >= 2) {
                $first = $val[0];
                $last = $val[strlen($val) - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $val = substr($val, 1, -1);
                }
            }

            self::$values[$key] = $val;
            if (getenv($key) === false) {
                $_ENV[$key] = $val;
            }
        }

        self::$loaded = true;
        self::$loadedPath = $path;
    }

    /**
     * Load configuration from a PHP file that returns an associative array.
     * This is the preferred format for hosts whose file manager hides dotfiles.
     */
    public static function loadPhp(string $path): void
    {
        if (self::$loaded || !is_file($path) || !is_readable($path)) {
            return;
        }

        // env.php has its own direct-access guard; allow only trusted loaders.
        if (!defined('REELZY_CONFIG_LOAD')) {
            define('REELZY_CONFIG_LOAD', true);
        }

        try {
            $values = require $path;
        } catch (\Throwable) {
            return;
        }

        if (!is_array($values)) {
            return;
        }

        foreach ($values as $key => $value) {
            if (!is_string($key) || preg_match('/^[A-Z0-9_]+$/i', $key) !== 1) {
                continue;
            }
            if ($value === null) {
                $value = '';
            }
            if (!is_scalar($value)) {
                continue;
            }

            $value = (string) $value;
            self::$values[$key] = $value;
            if (getenv($key) === false) {
                $_ENV[$key] = $value;
            }
        }

        self::$loaded = true;
        self::$loadedPath = $path;
    }

    public static function get(string $key, string $default = ''): string
    {
        $sys = getenv($key);
        if ($sys !== false && $sys !== '') {
            return (string) $sys;
        }
        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }
        if (isset($_ENV[$key]) && is_string($_ENV[$key])) {
            return $_ENV[$key];
        }
        return $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $raw = strtolower(trim(self::get($key, $default ? 'true' : 'false')));
        if (in_array($raw, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($raw, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        $raw = trim(self::get($key, (string) $default));
        return is_numeric($raw) ? (int) $raw : $default;
    }
}
