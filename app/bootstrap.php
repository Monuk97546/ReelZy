<?php

declare(strict_types=1);

if (!defined('REELZY_ROOT')) {
    define('REELZY_ROOT', dirname(__DIR__));
}

if (!defined('REELZY_BOOTSTRAPPED')) {
    define('REELZY_BOOTSTRAPPED', true);

    // Lightweight PSR-4 style autoloader (zero Composer dependency required)
    spl_autoload_register(static function (string $class): void {
        $prefix = 'ReelZy\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $path = REELZY_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    });

    // Explicit lowercase config/database.php mapping
    require_once REELZY_ROOT . '/app/Config/database.php';

    // Preferred PHP-based config (InfinityFree-friendly; no hidden dotfile needed).
    // Legacy .env files remain a fallback so existing installations keep working.
    $envFile = REELZY_ROOT . '/config/env.php';
    if (is_file($envFile)) {
        \ReelZy\Helpers\Env::loadPhp($envFile);
    } elseif (is_file(REELZY_ROOT . '/config/.env')) {
        \ReelZy\Helpers\Env::load(REELZY_ROOT . '/config/.env');
    } elseif (is_file(REELZY_ROOT . '/.env')) {
        \ReelZy\Helpers\Env::load(REELZY_ROOT . '/.env');
    }

    $tz = \ReelZy\Helpers\Env::get('APP_TIMEZONE', 'UTC');
    if (@date_default_timezone_set($tz) === false) {
        date_default_timezone_set('UTC');
    }

    $debug = \ReelZy\Helpers\Env::bool('APP_DEBUG', false);
    error_reporting(E_ALL);
    ini_set('display_errors', $debug ? '1' : '0');
    ini_set('log_errors', '1');
    $logDir = REELZY_ROOT . '/storage/logs';
    if (is_dir($logDir) && is_writable($logDir)) {
        ini_set('error_log', $logDir . '/php-errors.log');
    }

    // Global config helper
    $GLOBALS['reelzy_config'] = require REELZY_ROOT . '/app/Config/app.php';

    // Block direct HTTP access to /admin/*.php when a custom ADMIN_PATH (default /rz-manage) is active
    if (PHP_SAPI !== 'cli' && !defined('REELZY_ADMIN_REQUEST')) {
        $scriptReal = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $adminDirReal = realpath(REELZY_ROOT . '/admin');
        if ($scriptReal !== false && $adminDirReal !== false && str_starts_with($scriptReal, $adminDirReal . DIRECTORY_SEPARATOR)) {
            $adminSlug = ltrim(\ReelZy\Helpers\Security::adminPath(), '/');
            $reqPath = strtolower((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
            if ($adminSlug !== 'admin' && preg_match('#(?:^|/)' . preg_quote($adminSlug, '#') . '(?:/|$)#', $reqPath) !== 1) {
                (new \ReelZy\Controllers\PublicController())->notFound();
                exit;
            }
            define('REELZY_ADMIN_REQUEST', true);
        }
    }

    // Clean HTTP exception handler (never leaks stack traces or technical details publicly)
    if (PHP_SAPI !== 'cli') {
        set_exception_handler(static function (\Throwable $e) use ($debug): void {
            try {
                \ReelZy\Helpers\Logger::error('Unhandled exception', [
                    'type'    => $e::class,
                    'message' => $e->getMessage(),
                    'file'    => basename($e->getFile()),
                    'line'    => $e->getLine(),
                ]);
            } catch (\Throwable) {
                error_log('[ReelZy] Unhandled ' . $e::class . ': ' . $e->getMessage());
            }

            while (ob_get_level() > 0) {
                @ob_end_clean();
            }

            $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
            $uriLower = strtolower($uri);
            $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
            $isApi = str_starts_with($uriLower, '/api/') || str_starts_with($uriLower, '/public/api/') || str_contains($accept, 'application/json');
            $adminPath = \ReelZy\Helpers\Security::adminPath();
            $isAdmin = defined('REELZY_ADMIN_REQUEST')
                || $uriLower === $adminPath
                || str_starts_with($uriLower, $adminPath . '/')
                || $uriLower === $adminPath . '.php'
                || $uriLower === '/public' . $adminPath
                || str_starts_with($uriLower, '/public' . $adminPath . '/');

            $isDbError = $e instanceof \PDOException
                || str_contains(strtolower($e->getMessage()), 'database connection error');
            $status = $isDbError ? 503 : 500;

            if (!headers_sent()) {
                http_response_code($status);
                header('X-Content-Type-Options: nosniff');
                header('X-Robots-Tag: noindex, nofollow');
                if ($isDbError) {
                    header('Retry-After: 300');
                }
            }

            if ($isApi) {
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-store');
                }
                echo json_encode([
                    'ok'    => false,
                    'code'  => $isDbError ? 'SERVICE_UNAVAILABLE' : 'INTERNAL_ERROR',
                    'error' => $isDbError
                        ? 'Service is temporarily unavailable. Please try again shortly.'
                        : 'Something went wrong. Please try again later.',
                ], JSON_UNESCAPED_SLASHES);
                exit;
            }

            if (!headers_sent()) {
                header('Content-Type: text/html; charset=utf-8');
            }

            $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $siteName = $esc(\ReelZy\Helpers\Env::get('APP_NAME', 'ReelZy') ?: 'ReelZy');
            $badge = $isDbError ? 'Temporary Issue' : 'Something Went Wrong';
            $heading = $isDbError ? 'Service temporarily unavailable' : 'Unable to load this page';
            $body = 'Please reload or try again in a few moments.';
            $actions = '<div class="actions"><a href="/" class="primary">Back to Home</a></div>';

            if ($isAdmin && $isDbError) {
                $badge = 'Admin Setup Required';
                $heading = 'Database connection is not ready';
                $body = \ReelZy\Config\Database::diagnosis($e);
                $actions = '<div class="actions"><a href="" class="primary">Retry Connection</a><a href="/" class="secondary">Open Website</a></div>';
            } elseif ($debug) {
                $body = $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
            }

            echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
                . '<meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<meta name="robots" content="noindex, nofollow">'
                . '<title>' . $esc($badge) . ' – ' . $siteName . '</title>'
                . '<style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#09090f;color:#f8fafc}.card{max-width:520px;width:100%;text-align:center;padding:40px 28px;border-radius:20px;background:#12121d;border:1px solid rgba(255,255,255,.08);box-shadow:0 24px 60px rgba(0,0,0,.45)}.pill{display:inline-block;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#c084fc;background:rgba(124,58,237,.16);padding:6px 14px;border-radius:999px;margin-bottom:16px}h1{margin:0 0 12px;font-size:26px;line-height:1.25}p{margin:0 0 24px;color:#94a3b8;line-height:1.65;font-size:15px}.actions{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}a{display:inline-flex;align-items:center;justify-content:center;padding:11px 20px;border-radius:12px;font-size:14px;font-weight:600;text-decoration:none}.primary{background:linear-gradient(135deg,#7c3aed,#ec4899);color:#fff}.secondary{background:rgba(255,255,255,.06);color:#e2e8f0;border:1px solid rgba(255,255,255,.1)}</style>'
                . '</head><body><main class="card"><span class="pill">' . $esc($badge) . '</span>'
                . '<h1>' . $esc($heading) . '</h1><p>' . $esc($body) . '</p>' . $actions . '</main></body></html>';
            exit;
        });
    }
}
