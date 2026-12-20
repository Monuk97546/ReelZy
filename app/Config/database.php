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
            return 'The config/.env file was not found. Enable "Show Hidden Files" in your File Manager, copy config/.env.example to config/.env, enter your MySQL credentials, and import database/database-shared-hosting.sql in phpMyAdmin.';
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
            return 'Could not reach the MySQL server host. On shared hosting (like InfinityFree), DB_HOST is your assigned hostname (e.g. sqlXXX.infinityfree.com), not 127.0.0.1.';
        }
        return 'Verify DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, and DB_PASSWORD in config/.env, and ensure database/database-shared-hosting.sql has been imported.';
    }
}
