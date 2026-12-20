<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

final class Security
{
    public static function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static bool $partitionCallbackRegistered = false;
    private static string $partitionCookieName = '';
    private static ?string $cachedAdminPath = null;

    /**
     * Return the configured admin panel URL prefix (leading slash, lowercase, no trailing slash).
     * Defaults to '/rz-manage' and can be overridden via ADMIN_PATH in config/env.php.
     */
    public static function adminPath(): string
    {
        if (self::$cachedAdminPath !== null) {
            return self::$cachedAdminPath;
        }
        $raw = strtolower(trim(trim(Env::get('ADMIN_PATH', 'rz-manage')), '/'));
        $reserved = [
            'api', 'assets', 'uploads', 'public', 'media', 'reel-audio', 'audio',
            'about', 'contact', 'disclaimer', 'privacy-policy', 'terms-of-service',
            'sitemap.xml', 'robots.txt', 'ads.txt', 'app-ads.txt', 'index.php',
            'app', 'config', 'database', 'storage', 'bin', 'vendor',
        ];
        if (preg_match('/^[a-z0-9][a-z0-9_-]{1,48}$/', $raw) !== 1 || in_array($raw, $reserved, true)) {
            $raw = 'rz-manage';
        }
        self::$cachedAdminPath = '/' . $raw;
        return self::$cachedAdminPath;
    }

    /**
     * Build an absolute path under the configured admin panel URL (e.g. '/rz-manage/login.php').
     */
    public static function adminUrl(string $sub = ''): string
    {
        $base = self::adminPath();
        if ($sub === '' || $sub === '/') {
            return $base;
        }
        return $base . '/' . ltrim($sub, '/');
    }

    public static function isHttps(): bool
    {
        if (Env::bool('APP_FORCE_HTTPS', false)) {
            return true;
        }
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        if (Env::bool('TRUST_PROXY_HEADERS', false)) {
            $protoHeader = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
            if ($protoHeader !== '') {
                $firstProto = trim(explode(',', $protoHeader)[0]);
                if ($firstProto === 'https') {
                    return true;
                }
            }
            if (strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_SCHEME'] ?? ''))) === 'https') {
                return true;
            }
            if (strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? ''))) === 'on') {
                return true;
            }
            if (strtolower(trim((string) ($_SERVER['HTTP_FRONT_END_HTTPS'] ?? ''))) === 'on') {
                return true;
            }
            if (isset($_SERVER['HTTP_X_FORWARDED_PORT']) && (int) $_SERVER['HTTP_X_FORWARDED_PORT'] === 443) {
                return true;
            }
            $forwarded = (string) ($_SERVER['HTTP_FORWARDED'] ?? '');
            if ($forwarded !== '' && preg_match('/(?:^|[;,\s])proto="?https"?(?:$|[;,\s])/i', $forwarded) === 1) {
                return true;
            }
            $cfVisitor = (string) ($_SERVER['HTTP_CF_VISITOR'] ?? '');
            if ($cfVisitor !== '' && str_contains(strtolower($cfVisitor), '"https"')) {
                return true;
            }
        }
        return false;
    }

    public static function startSession(bool $isAdmin = false): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $name = preg_replace('/[^A-Za-z0-9_]/', '', Env::get('SESSION_NAME', 'reelzy_session')) ?: 'reelzy_session';
        if ($isAdmin) {
            $name .= '_adm';
        }
        $lifetime = max(300, Env::int('SESSION_LIFETIME', 7200));
        $secureSetting = strtolower(trim(Env::get('SESSION_SECURE', 'auto')));
        $secure = match ($secureSetting) {
            'true', '1', 'yes', 'on' => true,
            'false', '0', 'no', 'off' => false,
            default => self::isHttps(),
        };

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) $lifetime);

        $sameSiteRaw = ucfirst(strtolower(trim(Env::get('SESSION_SAMESITE', 'Lax'))));
        $sameSite = in_array($sameSiteRaw, ['Lax', 'Strict', 'None'], true) ? $sameSiteRaw : 'Lax';
        if ($sameSite === 'None' && !$secure) {
            $sameSite = 'Lax';
        }

        $partSetting = strtolower(trim(Env::get('SESSION_PARTITIONED', 'auto')));
        $partitioned = match ($partSetting) {
            'true', '1', 'yes', 'on' => $secure,
            'false', '0', 'no', 'off' => false,
            default => ($sameSite === 'None' && $secure),
        };

        if ($partitioned && function_exists('header_register_callback')) {
            self::$partitionCookieName = $name;
            if (!self::$partitionCallbackRegistered) {
                self::$partitionCallbackRegistered = true;
                header_register_callback(static function (): void {
                    $target = self::$partitionCookieName;
                    if ($target === '') {
                        return;
                    }
                    $cookies = [];
                    $modified = false;
                    foreach (headers_list() as $header) {
                        if (stripos($header, 'Set-Cookie:') === 0) {
                            $val = trim(substr($header, 11));
                            if (str_starts_with($val, $target . '=')
                                && stripos($val, '; secure') !== false
                                && stripos($val, '; partitioned') === false
                            ) {
                                $val .= '; Partitioned';
                                $modified = true;
                            }
                            $cookies[] = $val;
                        }
                    }
                    if ($modified) {
                        header_remove('Set-Cookie');
                        foreach ($cookies as $cookie) {
                            header('Set-Cookie: ' . $cookie, false);
                        }
                    }
                });
            }
        }

        session_name($name);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => $isAdmin ? self::adminPath() : '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);

        session_start();

        if (!isset($_SESSION['_init'])) {
            $_SESSION['_init'] = time();
            $_SESSION['_last_activity'] = time();
        }
    }

    public static function csrfToken(string $scope = 'default'): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            self::startSession(false);
        }
        if (!isset($_SESSION['_csrf']) || !is_array($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = [];
        }
        if (empty($_SESSION['_csrf'][$scope]) || !is_string($_SESSION['_csrf'][$scope])) {
            $_SESSION['_csrf'][$scope] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'][$scope];
    }

    public static function verifyCsrf(?string $token, string $scope = 'default'): bool
    {
        if ($token === null || $token === '' || session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        $expected = $_SESSION['_csrf'][$scope] ?? '';
        if (!is_string($expected) || $expected === '') {
            return false;
        }
        return hash_equals($expected, $token);
    }

    public static function csrfField(string $scope = 'default'): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e(self::csrfToken($scope)) . '">';
    }

    public static function sendSecurityHeaders(bool $isAdmin = false): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-XSS-Protection: 0');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

        if ($isAdmin) {
            header('Referrer-Policy: same-origin');
            header('X-Robots-Tag: noindex, nofollow, noarchive');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        } else {
            header('Referrer-Policy: strict-origin-when-cross-origin');
        }

        $frameOpt = strtoupper(trim(Env::get('X_FRAME_OPTIONS', 'SAMEORIGIN')));
        if (in_array($frameOpt, ['DENY', 'SAMEORIGIN'], true)) {
            header('X-Frame-Options: ' . $frameOpt);
        }

        if (self::isHttps()) {
            $host = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
            if ($host !== '' && !in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
                header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
            }
        }
    }

    public static function clientIp(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        if (Env::bool('TRUST_PROXY_HEADERS', false)) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $header) {
                $val = (string) ($_SERVER[$header] ?? '');
                if ($val === '') {
                    continue;
                }
                $first = trim(explode(',', $val)[0]);
                if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                    return $first;
                }
            }
        }
        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : '0.0.0.0';
    }

    public static function hashIdentifier(string $value, string $purpose = 'general'): string
    {
        $salt = Env::get('APP_KEY', '');
        if ($salt === '') {
            $salt = hash('sha256', REELZY_ROOT . '|reelzy-fallback-salt');
        }
        return hash_hmac('sha256', $purpose . ':' . $value, $salt);
    }

    public static function ipHash(string $purpose = 'ip'): string
    {
        return self::hashIdentifier(self::clientIp(), $purpose);
    }

    public static function sessionOwnerHash(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return self::ipHash('media-anon');
        }
        return self::hashIdentifier(session_id() . '|' . self::clientIp(), 'media-session');
    }

    public static function baseUrl(): string
    {
        $configured = rtrim(trim(Env::get('APP_URL', '')), '/');
        if (PHP_SAPI === 'cli' || empty($_SERVER['HTTP_HOST'])) {
            return $configured !== '' ? $configured : 'http://localhost:8080';
        }
        $scheme = self::isHttps() ? 'https' : 'http';
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) $_SERVER['HTTP_HOST']);
        if ($host === '') {
            return $configured !== '' ? $configured : 'http://localhost:8080';
        }
        return $scheme . '://' . $host;
    }

    public static function sanitizeFilename(string $name, string $fallback = 'reelzy-media'): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]+/', '-', $name) ?? '';
        $clean = trim($clean, '-');
        if ($clean === '') {
            return $fallback;
        }
        return substr($clean, 0, 80);
    }
}
