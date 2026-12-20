<?php

declare(strict_types=1);

namespace ReelZy\Middleware;

use ReelZy\Helpers\Env;
use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;
use ReelZy\Models\Admin;

final class AdminAuthMiddleware
{
    /**
     * Require a valid authenticated administrator session.
     *
     * @return array<string, mixed> Authenticated admin row
     */
    public static function requireAuth(): array
    {
        Security::sendSecurityHeaders(true);
        Security::startSession(true);

        if (Admin::count() === 0) {
            Response::redirect(Security::adminUrl('setup.php'));
        }

        $adminId = $_SESSION['admin_id'] ?? null;
        if (!is_int($adminId) || $adminId <= 0) {
            self::redirectToLogin();
        }

        // Enforce idle session timeout
        $lifetime = max(300, Env::int('SESSION_LIFETIME', 7200));
        $lastActivity = (int) ($_SESSION['_last_activity'] ?? 0);
        if ($lastActivity > 0 && (time() - $lastActivity) > $lifetime) {
            self::destroySession();
            Response::flash('warning', 'Your session expired due to inactivity. Please sign in again.');
            self::redirectToLogin();
        }

        // Lightweight User-Agent fingerprint binding to deter session hijacking
        $uaHash = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if (!isset($_SESSION['admin_ua']) || !hash_equals((string) $_SESSION['admin_ua'], $uaHash)) {
            self::destroySession();
            self::redirectToLogin();
        }

        $admin = Admin::findById($adminId);
        if ($admin === null) {
            self::destroySession();
            self::redirectToLogin();
        }

        $_SESSION['_last_activity'] = time();

        // Periodically rotate session ID every 20 minutes
        $rotatedAt = (int) ($_SESSION['_rotated_at'] ?? 0);
        if ($rotatedAt === 0 || (time() - $rotatedAt) > 1200) {
            session_regenerate_id(true);
            $_SESSION['_rotated_at'] = time();
        }

        return $admin;
    }

    public static function isLoggedIn(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        return isset($_SESSION['admin_id']) && is_int($_SESSION['admin_id']) && $_SESSION['admin_id'] > 0;
    }

    public static function login(array $admin): void
    {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['admin_username'] = (string) $admin['username'];
        $_SESSION['admin_ua'] = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $_SESSION['_last_activity'] = time();
        $_SESSION['_rotated_at'] = time();
        // Rotate CSRF tokens on privilege escalation
        $_SESSION['_csrf'] = [];
    }

    public static function destroySession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $params = session_get_cookie_params();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: Security::adminPath(),
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
        }
        session_destroy();
        Security::startSession(true);
    }

    private static function redirectToLogin(): never
    {
        Response::redirect(Security::adminUrl('login.php'));
    }
}
