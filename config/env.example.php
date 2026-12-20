<?php

declare(strict_types=1);

// Copy this file to config/env.php and update values for your environment.
// This PHP format works even when InfinityFree hides dotfiles such as .env.
// Never commit config/env.php to version control or expose it publicly.

if (!defined('REELZY_CONFIG_LOAD')) {
    http_response_code(404);
    exit;
}

return [
    // Application
    'APP_NAME' => 'ReelZy',
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    // Public base URL without trailing slash (e.g. https://reelzy.example.com)
    'APP_URL' => 'http://localhost:8080',
    'APP_TIMEZONE' => 'UTC',

    // 64-character hex encryption & hashing key (REQUIRED for encrypting API keys at rest)
    // Generate with: php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
    'APP_KEY' => '',

    // Custom URL slug for the Admin Panel (default: rz-manage -> /rz-manage).
    // The old /admin path returns 404. On Apache, also update rz-manage in root .htaccess if changed.
    'ADMIN_PATH' => 'rz-manage',

    // Optional one-time token to protect the web-based /rz-manage/setup.php form.
    // Leave empty on localhost or when using the CLI tool php bin/create-admin.php.
    'ADMIN_SETUP_TOKEN' => '',

    // Database (MySQL 8.0+ / MariaDB 10.6+)
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_DATABASE' => 'reelzy_db',
    'DB_USERNAME' => 'root',
    'DB_PASSWORD' => '',
    'DB_CHARSET' => 'utf8mb4',

    // Security & Session
    'SESSION_NAME' => 'reelzy_session',
    'SESSION_LIFETIME' => '7200',
    // Set to true when serving over HTTPS (or leave auto to detect HTTPS / X-Forwarded-Proto)
    'SESSION_SECURE' => 'auto',
    // Use Lax (or Strict) in production; None is only needed for cross-site HTTPS iframe previews
    'SESSION_SAMESITE' => 'Lax',
    // Set auto (adds Partitioned/CHIPS when SameSite=None and Secure), true, or false
    'SESSION_PARTITIONED' => 'auto',
    // Set true only behind a reverse proxy that sets standard forwarding headers
    'TRUST_PROXY_HEADERS' => 'false',
    // Force HTTPS detection when behind a TLS-terminating proxy that omits X-Forwarded-Proto
    'APP_FORCE_HTTPS' => 'false',
    // Recommended in production: SAMEORIGIN (leave blank only if embedding in a sandbox preview iframe)
    'X_FRAME_OPTIONS' => 'SAMEORIGIN',

    // Optional: Rate limiting
    'API_RATE_LIMIT_PER_MINUTE' => '20',
    'ADMIN_LOGIN_MAX_ATTEMPTS' => '5',
    'ADMIN_LOGIN_LOCKOUT_MINUTES' => '15',

    // Optional: Override built-in bin/yt-dlp with a custom binary path (leave empty for ready-to-use default)
    'YTDLP_PATH' => '',

    // Optional: Explicit FFmpeg binary path (auto-detected if left empty)
    'FFMPEG_PATH' => '',

    // Optional: Comma-separated extra trusted CDN hostnames/suffixes returned by your authorized API
    'ALLOWED_MEDIA_HOSTS' => '',
];
