<?php

declare(strict_types=1);

/**
 * ReelZy public front controller.
 *
 * Works both when:
 *  1. Apache/Nginx/local PHP server DocumentRoot points directly to ReelZy/public/
 *     (e.g. `php -S 127.0.0.1:8080 -t public`, KSWEB, or an Apache VirtualHost —
 *     no separate `Alias` for the admin panel is required), and
 *  2. Shared hosting (e.g. htdocs/ or public_html/) points to ReelZy/ and the root
 *     .htaccess rewrites public traffic into public/.
 */

require_once dirname(__DIR__) . '/app/bootstrap.php';

use ReelZy\Controllers\DownloadApiController;
use ReelZy\Controllers\PublicController;
use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;

$rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$parsedPath = parse_url($rawUri, PHP_URL_PATH);
$originalPath = is_string($parsedPath) ? $parsedPath : '/';
$uriPath = is_string($parsedPath) ? rawurldecode($parsedPath) : '/';

// Reject null bytes or traversal attempts early
if (str_contains($uriPath, "\0") || str_contains($uriPath, '..')) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo '400 Bad Request';
    exit;
}

// Strip script directory prefix when accessed via /public/... or a subdirectory
$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$scriptDir = rtrim(dirname($scriptName), '/');

if ($scriptDir !== '' && $scriptDir !== '.') {
    if ($uriPath === $scriptDir || str_starts_with($uriPath, $scriptDir . '/')) {
        $uriPath = substr($uriPath, strlen($scriptDir)) ?: '/';
    } elseif (str_ends_with($scriptDir, '/public')) {
        $baseDir = substr($scriptDir, 0, -7);
        if ($baseDir !== '' && ($uriPath === $baseDir || str_starts_with($uriPath, $baseDir . '/'))) {
            $uriPath = substr($uriPath, strlen($baseDir)) ?: '/';
        }
    }
}

// Collapse duplicate slashes and normalize optional /public or /index.php prefixes
$adminPath = Security::adminPath();
$uriPath = preg_replace('#/+#', '/', $uriPath) ?? $uriPath;
$uriLower = strtolower($uriPath);
if ($uriLower === '/public' . $adminPath
    || str_starts_with($uriLower, '/public' . $adminPath . '/')
    || $uriLower === '/public' . $adminPath . '.php'
    || str_starts_with($uriLower, '/public/index.php/')
) {
    $uriPath = substr($uriPath, 7) ?: '/';
    $uriLower = strtolower($uriPath);
}
if ($uriLower === '/index.php' || str_starts_with($uriLower, '/index.php/')) {
    $uriPath = substr($uriPath, 10) ?: '/';
}

$route = '/' . trim($uriPath, '/');
if ($route === '') {
    $route = '/';
}

// Block hidden dotfiles if forwarded here directly
if (preg_match('#(^|/)\.#', $route) === 1) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo '403 Forbidden';
    exit;
}

// Dispatch allowlisted admin panel routes under configured ADMIN_PATH (admin/ remains outside public/)
$routeLower = strtolower($route);
if ($routeLower === $adminPath || str_starts_with($routeLower, $adminPath . '/') || $routeLower === $adminPath . '.php') {
    $adminRoutes = [
        $adminPath                         => '/admin/index.php',
        $adminPath . '/index'              => '/admin/index.php',
        $adminPath . '/index.php'          => '/admin/index.php',
        $adminPath . '/dashboard'          => '/admin/index.php',
        $adminPath . '/login'              => '/admin/login.php',
        $adminPath . '/login.php'          => '/admin/login.php',
        $adminPath . '/setup'              => '/admin/setup.php',
        $adminPath . '/setup.php'          => '/admin/setup.php',
        $adminPath . '/analytics'          => '/admin/analytics.php',
        $adminPath . '/analytics.php'      => '/admin/analytics.php',
        $adminPath . '/advertisements'     => '/admin/advertisements.php',
        $adminPath . '/advertisements.php' => '/admin/advertisements.php',
        $adminPath . '/ads'                => '/admin/advertisements.php',
        $adminPath . '/settings'           => '/admin/settings.php',
        $adminPath . '/settings.php'       => '/admin/settings.php',
        $adminPath . '/activity'           => '/admin/activity.php',
        $adminPath . '/activity.php'       => '/admin/activity.php',
        $adminPath . '/logout'             => '/admin/logout.php',
        $adminPath . '/logout.php'         => '/admin/logout.php',
        $adminPath . '/ad-preview'         => '/admin/ad-preview.php',
        $adminPath . '/ad-preview.php'     => '/admin/ad-preview.php',
    ];

    $lookup = $routeLower === $adminPath . '.php' ? $adminPath : $routeLower;
    $targetScript = $adminRoutes[$lookup] ?? null;

    if ($targetScript !== null) {
        // Redirect non-canonical casing/prefixes so the browser matches the lowercase `Path=<adminPath>` session cookie.
        $isCanonicalPath = ($originalPath === $lookup)
            || ($originalPath === $lookup . '/' && !str_ends_with($lookup, '.php'));

        if (!$isCanonicalPath) {
            $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
            $dest = $lookup . ($query !== '' ? '?' . $query : '');
            $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            $status = in_array($method, ['GET', 'HEAD'], true) ? 302 : 307;
            Response::redirect($dest, $status);
        }

        $adminFile = dirname(__DIR__) . $targetScript;
        if (is_file($adminFile)) {
            if (!defined('REELZY_ADMIN_REQUEST')) {
                define('REELZY_ADMIN_REQUEST', true);
            }
            Security::sendSecurityHeaders(true);
            $_SERVER['SCRIPT_FILENAME'] = $adminFile;
            $_SERVER['SCRIPT_NAME'] = $adminPath . '/' . basename($targetScript);
            require $adminFile;
            exit;
        }
    }

    (new PublicController())->notFound();
    exit;
}

match ($route) {
    '/', '/index.php' => (new PublicController())->home(),

    '/reel-audio', '/audio', '/audio.php' => (new PublicController())->audio(),

    '/about', '/privacy-policy', '/terms-of-service', '/disclaimer', '/contact'
        => (new PublicController())->legal(ltrim($route, '/')),

    '/legal.php' => (new PublicController())->legal(
        isset($_GET['page']) && is_string($_GET['page']) ? trim($_GET['page']) : 'about'
    ),

    '/media', '/media.php' => (new DownloadApiController())->serveMedia(false),

    '/api/fetch-video', '/api/fetch-video.php' => (new DownloadApiController())->fetchVideo(),
    '/api/fetch-audio', '/api/fetch-audio.php' => (new DownloadApiController())->fetchAudio(),
    '/api/download', '/api/download.php'       => (new DownloadApiController())->serveMedia(true),

    '/sitemap.xml', '/sitemap.xml.php' => require __DIR__ . '/sitemap.xml.php',
    '/robots.txt', '/robots.txt.php'   => require __DIR__ . '/robots.txt.php',

    default => str_starts_with($route, '/api/')
        ? Response::json(['ok' => false, 'code' => 'NOT_FOUND', 'error' => 'Endpoint not found.'], 404)
        : (new PublicController())->notFound(),
};
