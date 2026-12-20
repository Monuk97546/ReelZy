<?php

declare(strict_types=1);

namespace ReelZy\Models;

use ReelZy\Config\Database;

final class AdminActivity
{
    public static function log(?int $adminId, string $action, string $details = ''): void
    {
        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO admin_activity (admin_id, action, details, created_at)
                 VALUES (:aid, :action, :details, UTC_TIMESTAMP())'
            );
            $stmt->execute([
                ':aid'     => $adminId,
                ':action'  => substr(trim($action), 0, 100),
                ':details' => substr(trim($details), 0, 2000),
            ]);
        } catch (\Throwable) {
            // Do not crash primary flow if audit logging fails
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $limit = 10): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.id, a.admin_id, a.action, a.details, a.created_at, ad.username
             FROM admin_activity a
             LEFT JOIN admins ad ON ad.id = a.admin_id
             ORDER BY a.id DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':lim', max(1, min(100, $limit)), \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, total: int, pages: int, page: int}
     */
    public static function paginate(int $page = 1, int $perPage = 25, string $actionFilter = '', string $search = ''): array
    {
        $pdo = Database::connection();
        $where = [];
        $params = [];

        if ($actionFilter !== '') {
            $where[] = 'a.action = :action';
            $params[':action'] = $actionFilter;
        }
        if ($search !== '') {
            $where[] = '(a.details LIKE :q1 OR a.action LIKE :q2 OR ad.username LIKE :q3)';
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM admin_activity a LEFT JOIN admins ad ON ad.id = a.admin_id {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $perPage = max(5, min(100, $perPage));
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $stmt = $pdo->prepare(
            "SELECT a.id, a.admin_id, a.action, a.details, a.created_at, ad.username
             FROM admin_activity a
             LEFT JOIN admins ad ON ad.id = a.admin_id
             {$whereSql}
             ORDER BY a.id DESC
             LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, \PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return [
            'rows'  => $stmt->fetchAll(),
            'total' => $total,
            'pages' => $pages,
            'page'  => $page,
        ];
    }

    /**
     * @return string[]
     */
    public static function distinctActions(): array
    {
        $rows = Database::connection()
            ->query('SELECT DISTINCT action FROM admin_activity ORDER BY action ASC')
            ->fetchAll(\PDO::FETCH_COLUMN);
        return array_map('strval', $rows);
    }
}
