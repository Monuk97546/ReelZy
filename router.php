<?php

declare(strict_types=1);

/**
 * Router script for PHP's built-in development server.
 * Usage: php -S 0.0.0.0:8080 router.php
 *
 * In production, use Apache (.htaccess) or Nginx instead.
 */

$root = __DIR__;
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uriPath = is_string($uriPath) ? rawurldecode($uriPath) : '/';

// Prevent null-byte or path traversal attempts
if (str_contains($uriPath, "\0") || str_contains($uriPath, '..')) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo '400 Bad Request';
    return true;
}

// Block sensitive internal directories & files
if (preg_match('#(?:^|/)\.#', $uriPath)
    || preg_match('#^/(?:app|config|database|storage|bin|vendor)(?:/|$)#i', $uriPath)
    || preg_match('#^/(?:router\.php|README\.md|\.gitignore)$#i', $uriPath)
    || preg_match('#\.(?:sql|env|log|bak|sh|zip|tar|gz)$#i', $uriPath)
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 Forbidden';
    return true;
}

// Resolve ADMIN_PATH without bootstrapping the full app on static asset hits.
// Preferred config is config/.env; config/env.php remains a compatibility fallback.
$adminSlug = 'rz-manage';
require_once $root . '/app/Helpers/Env.php';
$envFile = is_file($root . '/config/.env')
    ? $root . '/config/.env'
    : (is_file($root . '/config/env.php') ? $root . '/config/env.php' : (is_file($root . '/.env') ? $root . '/.env' : ''));
if ($envFile !== '') {
    if (str_ends_with($envFile, '.php')) {
        \ReelZy\Helpers\Env::loadPhp($envFile);
    } else {
        \ReelZy\Helpers\Env::load($envFile);
    }
}
$rawAdminPath = \ReelZy\Helpers\Env::get('ADMIN_PATH');
if (is_string($rawAdminPath) && $rawAdminPath !== '') {
    $cand = strtolower(trim(trim($rawAdminPath), '/'));
    $reserved = [
        'api', 'assets', 'uploads', 'public', 'media', 'reel-audio', 'audio',
        'about', 'contact', 'disclaimer', 'privacy-policy', 'terms-of-service',
        'sitemap.xml', 'robots.txt', 'ads.txt', 'app-ads.txt', 'index.php',
        'app', 'config', 'database', 'storage', 'bin', 'vendor',
    ];
    if (preg_match('/^[a-z0-9][a-z0-9_-]{1,48}$/', $cand) === 1 && !in_array($cand, $reserved, true)) {
        $adminSlug = $cand;
    }
}
$adminPath = '/' . $adminSlug;

// Allowlisted admin panel scripts (kept outside public/; old /admin falls through to 404 unless ADMIN_PATH=admin)
$adminRoutes = [
    $adminPath                          => '/admin/index.php',
    $adminPath . '/'                    => '/admin/index.php',
    $adminPath . '/index'               => '/admin/index.php',
    $adminPath . '/index/'              => '/admin/index.php',
    $adminPath . '/index.php'           => '/admin/index.php',
    $adminPath . '/dashboard'           => '/admin/index.php',
    $adminPath . '/dashboard/'          => '/admin/index.php',
    $adminPath . '/login'               => '/admin/login.php',
    $adminPath . '/login/'              => '/admin/login.php',
    $adminPath . '/login.php'           => '/admin/login.php',
    $adminPath . '/setup'               => '/admin/setup.php',
    $adminPath . '/setup/'              => '/admin/setup.php',
    $adminPath . '/setup.php'           => '/admin/setup.php',
    $adminPath . '/analytics'           => '/admin/analytics.php',
    $adminPath . '/analytics/'          => '/admin/analytics.php',
    $adminPath . '/analytics.php'       => '/admin/analytics.php',
    $adminPath . '/advertisements'      => '/admin/advertisements.php',
    $adminPath . '/advertisements/'     => '/admin/advertisements.php',
    $adminPath . '/advertisements.php'  => '/admin/advertisements.php',
    $adminPath . '/ads'                 => '/admin/advertisements.php',
    $adminPath . '/ads/'                => '/admin/advertisements.php',
    $adminPath . '/settings'            => '/admin/settings.php',
    $adminPath . '/settings/'           => '/admin/settings.php',
    $adminPath . '/settings.php'        => '/admin/settings.php',
    $adminPath . '/activity'            => '/admin/activity.php',
    $adminPath . '/activity/'           => '/admin/activity.php',
    $adminPath . '/activity.php'        => '/admin/activity.php',
    $adminPath . '/logout'              => '/admin/logout.php',
    $adminPath . '/logout/'             => '/admin/logout.php',
    $adminPath . '/logout.php'          => '/admin/logout.php',
    $adminPath . '/ad-preview'          => '/admin/ad-preview.php',
    $adminPath . '/ad-preview/'         => '/admin/ad-preview.php',
    $adminPath . '/ad-preview.php'      => '/admin/ad-preview.php',
];

$uriLower = strtolower($uriPath);
if ($uriLower === $adminPath || str_starts_with($uriLower, $adminPath . '/') || $uriLower === $adminPath . '.php') {
    if (isset($adminRoutes[$uriPath])) {
        $target = $root . $adminRoutes[$uriPath];
        if (!defined('REELZY_ADMIN_REQUEST')) {
            define('REELZY_ADMIN_REQUEST', true);
        }
        $_SERVER['SCRIPT_FILENAME'] = $target;
        $_SERVER['SCRIPT_NAME'] = $adminPath . '/' . basename($adminRoutes[$uriPath]);
        require $target;
        return true;
    }
    $lookup = $uriLower === $adminPath . '.php' ? $adminPath : $uriLower;
    if (isset($adminRoutes[$lookup])) {
        $dest = rtrim($lookup, '/') ?: $adminPath;
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        if ($qs !== '') {
            $dest .= '?' . str_replace(["\r", "\n"], '', $qs);
        }
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        http_response_code(in_array($method, ['GET', 'HEAD'], true) ? 302 : 307);
        header('Location: ' . $dest);
        return true;
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    return true;
}

// Serve public/ads.txt or public/app-ads.txt when present (matches Apache .htaccess)
if ($uriLower === '/ads.txt' || $uriLower === '/app-ads.txt') {
    $adsTxt = $root . '/public' . $uriLower;
    if (is_file($adsTxt)) {
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=3600');
        readfile($adsTxt);
        return true;
    }
}

// Static assets inside public/assets/ and public/uploads/ (never execute PHP from uploads!)
$staticPath = str_starts_with($uriPath, '/public/') ? substr($uriPath, 7) : $uriPath;
if (preg_match('#^/(assets|uploads)(?:/|$)#', $staticPath)) {
    $publicDir = realpath($root . '/public');
    $candidate = realpath($root . '/public' . $staticPath);
    if ($publicDir !== false && $candidate !== false && str_starts_with($candidate, $publicDir . DIRECTORY_SEPARATOR) && is_file($candidate)) {
        $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
        $blockedExts = ['php', 'phtml', 'phar', 'htaccess', 'sh', 'cgi'];
        if (in_array($ext, $blockedExts, true)) {
            http_response_code(403);
            echo '403 Forbidden';
            return true;
        }
        $mimeMap = [
            'css'   => 'text/css; charset=utf-8',
            'js'    => 'application/javascript; charset=utf-8',
            'svg'   => 'image/svg+xml',
            'png'   => 'image/png',
            'jpg'   => 'image/jpeg',
            'jpeg'  => 'image/jpeg',
            'webp'  => 'image/webp',
            'gif'   => 'image/gif',
            'ico'   => 'image/x-icon',
            'woff2' => 'font/woff2',
            'woff'  => 'font/woff',
            'json'  => 'application/json',
            'txt'   => 'text/plain; charset=utf-8',
        ];
        if (!isset($mimeMap[$ext])) {
            http_response_code(403);
            echo '403 Forbidden';
            return true;
        }
        header('Content-Type: ' . $mimeMap[$ext]);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=86400');
        header('Content-Length: ' . (string) filesize($candidate));
        readfile($candidate);
        return true;
    }
    if ($publicDir !== false && $candidate !== false && is_dir($candidate)) {
        http_response_code(403);
        echo '403 Forbidden';
        return true;
    }
}

// Forward all public, API, SEO, and 404 routes to public/index.php (matching Apache .htaccess)
$frontController = $root . '/public/index.php';
$_SERVER['SCRIPT_FILENAME'] = $frontController;
$_SERVER['SCRIPT_NAME'] = '/public/index.php';
require $frontController;
return true;
