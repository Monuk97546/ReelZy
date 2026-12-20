<?php

declare(strict_types=1);

namespace ReelZy\Models;

use ReelZy\Config\Database;

final class Admin
{
    public static function count(): int
    {
        $pdo = Database::connection();
        return (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, username, email, created_at, updated_at FROM admins WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByLogin(string $identifier): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, username, email, password, created_at, updated_at
             FROM admins
             WHERE username = :u OR email = :e
             LIMIT 1'
        );
        $stmt->execute([':u' => $identifier, ':e' => strtolower($identifier)]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public static function existsByUsernameOrEmail(string $username, string $email): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM admins WHERE username = :u OR email = :e'
        );
        $stmt->execute([':u' => $username, ':e' => strtolower($email)]);
        return ((int) $stmt->fetchColumn()) > 0;
    }

    public static function create(string $username, string $email, string $plainPassword): int
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash = password_hash($plainPassword, $algo);
        $stmt = Database::connection()->prepare(
            'INSERT INTO admins (username, email, password, created_at, updated_at)
             VALUES (:u, :e, :p, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        );
        $stmt->execute([
            ':u' => trim($username),
            ':e' => strtolower(trim($email)),
            ':p' => $hash,
        ]);
        return (int) Database::connection()->lastInsertId();
    }

    public static function verifyPassword(array $admin, string $plainPassword): bool
    {
        $stored = (string) ($admin['password'] ?? '');
        if ($stored === '' || !password_verify($plainPassword, $stored)) {
            return false;
        }
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        if (password_needs_rehash($stored, $algo)) {
            $newHash = password_hash($plainPassword, $algo);
            $stmt = Database::connection()->prepare(
                'UPDATE admins SET password = :p, updated_at = UTC_TIMESTAMP() WHERE id = :id'
            );
            $stmt->execute([':p' => $newHash, ':id' => (int) $admin['id']]);
        }
        return true;
    }
}
