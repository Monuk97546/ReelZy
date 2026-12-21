<?php

declare(strict_types=1);

namespace ReelZy\Config;

use PDO;
use PDOException;
use ReelZy\Helpers\Env;
use ReelZy\Helpers\Logger;

final class Database
{
    private static ?PDO $pdo = null;
    private static bool $failed = false;
    private static string $lastDiagnosis = '';

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        if (self::$failed) {
            throw new \RuntimeException('Database connection error. ' . self::$lastDiagnosis);
        }

        $host = trim(Env::get('DB_HOST', '127.0.0.1'));
        $port = trim(Env::get('DB_PORT', '3306')) ?: '3306';
        $db   = trim(Env::get('DB_DATABASE', 'reelzy_db'));
        $user = trim(Env::get('DB_USERNAME', 'root'));
        $pass = Env::get('DB_PASSWORD', '');
        $charset = preg_replace('/[^a-z0-9_]/i', '', Env::get('DB_CHARSET', 'utf8mb4')) ?: 'utf8mb4';
        $sslEnabled = Env::bool('DB_SSL', false);
        $sslCa = trim(Env::get('DB_SSL_CA', ''));
        $sslVerify = Env::bool('DB_SSL_VERIFY_SERVER_CERT', true);
        // Setting a CA path also enables TLS for convenience.
        $sslEnabled = $sslEnabled || $sslCa !== '';

        // Fail fast with a clear admin diagnosis if placeholder values are still present
        if (self::hasPlaceholder($host, $db, $user, $pass)) {
            self::$failed = true;
            self::$lastDiagnosis = 'config/.env still contains placeholder database values (e.g. YOUR_MYSQL_HOST). Replace DB_HOST, DB_DATABASE, DB_USERNAME, and DB_PASSWORD with your real hosting MySQL details.';
            throw new \RuntimeException('Database connection error. ' . self::$lastDiagnosis);
        }

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $db, $charset);
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 4,
        ];

        if ($sslEnabled) {
            try {
                $options = self::addSslOptions($options, $sslCa, $sslVerify);
            } catch (\RuntimeException $e) {
                self::$failed = true;
                self::$lastDiagnosis = $e->getMessage();
                throw new \RuntimeException('Database connection error. ' . self::$lastDiagnosis);
            }
        }

        try {
            self::$pdo = new PDO($dsn, $user, $pass, $options);
            self::$pdo->exec("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");
            self::$failed = false;
            self::$lastDiagnosis = '';
            return self::$pdo;
        } catch (PDOException $e) {
            self::$failed = true;
            self::$lastDiagnosis = self::classifyError($e);
            Logger::error('Database connection failed', ['code' => (string) $e->getCode(), 'diagnosis' => self::$lastDiagnosis]);
            throw new \RuntimeException('Database connection error. ' . self::$lastDiagnosis);
        }
    }

    public static function serverVersion(): string
    {
        try {
            return (string) self::connection()->getAttribute(PDO::ATTR_SERVER_VERSION);
        } catch (\Throwable) {
            return 'Unavailable';
        }
    }

    /**
     * Return a safe, password-free setup hint for the admin panel.
     */
    public static function diagnosis(?\Throwable $e = null): string
    {
        if (Env::loadedPath() === null && self::hasNoEnvOverride()) {
            return 'The config/.env file was not found. Copy config/.env.example to config/.env, enter your MySQL credentials, and import database/database-shared-hosting.sql in phpMyAdmin.';
        }
        if (self::$lastDiagnosis !== '') {
            return self::$lastDiagnosis;
        }
        if ($e instanceof PDOException) {
            return self::classifyError($e);
        }
        return 'Verify DB_HOST, DB_DATABASE, DB_USERNAME, and DB_PASSWORD in config/.env, then import database/database-shared-hosting.sql (or database/database.sql) in phpMyAdmin.';
    }

    public static function reset(): void
    {
        self::$pdo = null;
        self::$failed = false;
        self::$lastDiagnosis = '';
    }

    /**
     * Add PDO MySQL TLS options. A CA file is required so the driver cannot
     * silently fall back to an unencrypted connection.
     */
    private static function addSslOptions(array $options, string $ca, bool $verify): array
    {
        $ca = self::resolveSslPath($ca);
        if ($ca === '') {
            $ca = self::detectSystemCaBundle();
        }
        if ($ca === '') {
            throw new \RuntimeException('SSL is enabled, but no CA certificate was found. Set DB_SSL_CA to your TiDB CA file or system CA bundle in config/.env.');
        }
        if (!is_file($ca) || !is_readable($ca)) {
            throw new \RuntimeException('The DB_SSL_CA file is missing or unreadable. Upload the TiDB CA certificate and set its absolute path in config/.env.');
        }

        if (defined('PDO::MYSQL_ATTR_SSL_CA')) {
            $options[constant('PDO::MYSQL_ATTR_SSL_CA')] = $ca;
        }
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[constant('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')] = $verify;
        }
        return $options;
    }

    private static function resolveSslPath(string $path): string
    {
        if ($path === '' || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            return $path;
        }
        $root = defined('REELZY_ROOT') ? REELZY_ROOT : (string) getcwd();
        return rtrim($root, '/' . DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $path;
    }

    private static function detectSystemCaBundle(): string
    {
        foreach ([
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/ca-bundle.pem',
            '/etc/ssl/cert.pem',
            '/etc/pki/tls/cacert.pem',
        ] as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }
        return '';
    }

    private static function hasPlaceholder(string $host, string $db, string $user, string $pass): bool
    {
        if ($host === '' || $db === '' || $user === '') {
            return true;
        }
        foreach ([$host, $db, $user, $pass] as $val) {
            if (preg_match('/^YOUR_(MYSQL|DB)_/i', $val) === 1) {
                return true;
            }
        }
        return false;
    }

    private static function hasNoEnvOverride(): bool
    {
        return getenv('DB_HOST') === false && getenv('DB_DATABASE') === false && getenv('DB_USERNAME') === false;
    }

    private static function classifyError(PDOException $e): string
    {
        $sqlState = (string) $e->getCode();
        $msg = strtolower($e->getMessage());

        if (preg_match('/ssl|tls|certificate|secure transport|insecure transport|wrong version number/i', $msg) === 1) {
            return 'The database TLS/SSL handshake failed. For TiDB Cloud (especially Starter/Essential Public endpoint), set DB_SSL=true and DB_SSL_CA to the CA certificate in config/.env; keep DB_SSL_VERIFY_SERVER_CERT=true if possible. Verify that PHP can read the CA file.';
        }
        if ($sqlState === '42S02' || str_contains($msg, "doesn't exist") && str_contains($msg, 'table')) {
            return 'Connected to MySQL, but the ReelZy tables are missing. Open phpMyAdmin, select your database, and import database/database-shared-hosting.sql.';
        }
        if (str_contains($msg, '[1045]') || str_contains($msg, 'access denied for user')) {
            return 'MySQL rejected the username or password (error 1045). Double-check DB_USERNAME and DB_PASSWORD in config/.env.';
        }
        if (str_contains($msg, '[1044]') || str_contains($msg, 'access denied for') && str_contains($msg, 'database')) {
            return 'This MySQL user does not have permission on the selected database (error 1044). Verify DB_DATABASE and user privileges in config/.env.';
        }
        if (str_contains($msg, '[1049]') || str_contains($msg, 'unknown database')) {
            return 'The database name in config/.env does not exist (error 1049). Double-check DB_DATABASE (including any hosting prefix).';
        }
        if (str_contains($msg, '[2002]') || str_contains($msg, '[2005]') || str_contains($msg, 'name or service not known') || str_contains($msg, 'connection refused') || str_contains($msg, 'timed out')) {
            return 'Could not reach the database host. Check DB_HOST and DB_PORT. For TiDB Cloud, use the Public endpoint hostname and port 4000, and add your IP to the TiDB access list. For shared hosting, use your assigned MySQL hostname (not 127.0.0.1).';
        }
        return 'Verify DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, and DB_PASSWORD in config/.env, and ensure database/database-shared-hosting.sql has been imported.';
    }
}
