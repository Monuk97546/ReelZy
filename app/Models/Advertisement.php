<?php

declare(strict_types=1);

namespace ReelZy\Models;

use ReelZy\Config\Database;

final class Advertisement
{
    /** @var array<string, array<int, array<string, mixed>>>|null */
    private static ?array $activeByPlacement = null;

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        return Database::connection()
            ->query('SELECT id, ad_name, ad_code, placement, status, created_at, updated_at FROM advertisements ORDER BY placement ASC, id DESC')
            ->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, ad_name, ad_code, placement, status, created_at, updated_at FROM advertisements WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Load all active ads once per request, grouped by placement.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function activeForPlacement(string $placement): array
    {
        if (!Setting::isPlacementEnabledSafe($placement)) {
            return [];
        }
        if (self::$activeByPlacement === null) {
            self::$activeByPlacement = [];
            try {
                $rows = Database::connection()
                    ->query('SELECT id, ad_name, ad_code, placement FROM advertisements WHERE status = 1 ORDER BY id ASC')
                    ->fetchAll();
                foreach ($rows as $row) {
                    $p = (string) $row['placement'];
                    self::$activeByPlacement[$p][] = $row;
                }
            } catch (\Throwable) {
                return [];
            }
        }
        return self::$activeByPlacement[$placement] ?? [];
    }

    public static function countSummary(): array
    {
        $row = Database::connection()->query(
            'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END), 0) AS active FROM advertisements'
        )->fetch();
        return [
            'total'  => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
        ];
    }

    public static function create(string $name, string $placement, string $code, int $status): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO advertisements (ad_name, ad_code, placement, status, created_at, updated_at)
             VALUES (:name, :code, :placement, :status, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        );
        $stmt->execute([
            ':name'      => substr(trim($name), 0, 150),
            ':code'      => trim($code),
            ':placement' => $placement,
            ':status'    => $status === 1 ? 1 : 0,
        ]);
        self::$activeByPlacement = null;
        return (int) Database::connection()->lastInsertId();
    }

    public static function update(int $id, string $name, string $placement, string $code, int $status): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE advertisements
             SET ad_name = :name, ad_code = :code, placement = :placement, status = :status, updated_at = UTC_TIMESTAMP()
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'        => $id,
            ':name'      => substr(trim($name), 0, 150),
            ':code'      => trim($code),
            ':placement' => $placement,
            ':status'    => $status === 1 ? 1 : 0,
        ]);
        self::$activeByPlacement = null;
    }

    public static function toggleStatus(int $id): ?int
    {
        $ad = self::find($id);
        if ($ad === null) {
            return null;
        }
        $next = ((int) $ad['status'] === 1) ? 0 : 1;
        $stmt = Database::connection()->prepare(
            'UPDATE advertisements SET status = :s, updated_at = UTC_TIMESTAMP() WHERE id = :id'
        );
        $stmt->execute([':s' => $next, ':id' => $id]);
        self::$activeByPlacement = null;
        return $next;
    }

    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM advertisements WHERE id = :id');
        $stmt->execute([':id' => $id]);
        self::$activeByPlacement = null;
    }
}
