<?php

declare(strict_types=1);

namespace ReelZy\Models;

use ReelZy\Config\Database;

final class PageAnalytics
{
    public static function record(
        string $pageName,
        string $visitorHash,
        string $deviceType,
        string $browser,
        ?string $referrer
    ): void {
        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO page_analytics (page_name, visitor_hash, device_type, browser, referrer, visited_at)
                 VALUES (:p, :v, :d, :b, :r, UTC_TIMESTAMP())'
            );
            $stmt->execute([
                ':p' => substr($pageName, 0, 100),
                ':v' => substr($visitorHash, 0, 64),
                ':d' => substr($deviceType, 0, 32),
                ':b' => substr($browser, 0, 64),
                ':r' => $referrer !== null && $referrer !== '' ? substr($referrer, 0, 255) : null,
            ]);
        } catch (\Throwable) {
            // Never interrupt page render on analytics failure
        }
    }

    /**
     * @return array<string, int>
     */
    public static function overallStats(): array
    {
        $sql = "SELECT
            COUNT(*) AS total_page_views,
            COUNT(DISTINCT CONCAT(visitor_hash, ':', DATE(visited_at))) AS total_visits,
            COUNT(DISTINCT CASE WHEN visited_at >= UTC_DATE() THEN visitor_hash END) AS today_visitors,
            COALESCE(SUM(visited_at >= UTC_DATE()), 0) AS today_views,
            COUNT(DISTINCT CASE WHEN visited_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY) THEN visitor_hash END) AS weekly_visitors,
            COALESCE(SUM(visited_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)), 0) AS weekly_views,
            COUNT(DISTINCT CASE WHEN visited_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY) THEN visitor_hash END) AS monthly_visitors,
            COALESCE(SUM(visited_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)), 0) AS monthly_views
            FROM page_analytics";
        $row = Database::connection()->query($sql)->fetch() ?: [];
        return array_map('intval', $row);
    }

    /**
     * @return array{views: int, unique_visitors: int}
     */
    public static function rangeSummary(string $startDate, string $endDate): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM page_analytics
             WHERE visited_at >= :s AND visited_at <= :e'
        );
        $stmt->execute([':s' => $startDate . ' 00:00:00', ':e' => $endDate . ' 23:59:59']);
        $row = $stmt->fetch() ?: [];
        return [
            'views'           => (int) ($row['views'] ?? 0),
            'unique_visitors' => (int) ($row['unique_visitors'] ?? 0),
        ];
    }

    /**
     * @return array<string, array{views: int, visitors: int}>
     */
    public static function dailySeries(string $startDate, string $endDate): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DATE(visited_at) AS day,
                    COUNT(*) AS views,
                    COUNT(DISTINCT visitor_hash) AS visitors
             FROM page_analytics
             WHERE visited_at >= :s AND visited_at <= :e
             GROUP BY DATE(visited_at)
             ORDER BY day ASC'
        );
        $stmt->execute([':s' => $startDate . ' 00:00:00', ':e' => $endDate . ' 23:59:59']);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['day']] = [
                'views'    => (int) $row['views'],
                'visitors' => (int) $row['visitors'],
            ];
        }
        return $map;
    }

    /**
     * @return array<string, array{views: int, visitors: int}>
     */
    public static function monthlySeries(int $months = 12): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT DATE_FORMAT(visited_at, '%Y-%m') AS ym,
                    COUNT(*) AS views,
                    COUNT(DISTINCT visitor_hash) AS visitors
             FROM page_analytics
             WHERE visited_at >= DATE_SUB(DATE_FORMAT(UTC_DATE(), '%Y-%m-01 00:00:00'), INTERVAL :m MONTH)
             GROUP BY ym
             ORDER BY ym ASC"
        );
        $stmt->bindValue(':m', max(1, $months - 1), \PDO::PARAM_INT);
        $stmt->execute();
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['ym']] = [
                'views'    => (int) $row['views'],
                'visitors' => (int) $row['visitors'],
            ];
        }
        return $map;
    }

    /**
     * @return array<int, array{page_name: string, views: int, visitors: int}>
     */
    public static function byPage(string $startDate, string $endDate): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT page_name, COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
             FROM page_analytics
             WHERE visited_at >= :s AND visited_at <= :e
             GROUP BY page_name
             ORDER BY views DESC'
        );
        $stmt->execute([':s' => $startDate . ' 00:00:00', ':e' => $endDate . ' 23:59:59']);
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [
                'page_name' => (string) $r['page_name'],
                'views'     => (int) $r['views'],
                'visitors'  => (int) $r['visitors'],
            ];
        }
        return $rows;
    }

    /**
     * @return array<int, array{label: string, count: int}>
     */
    public static function byDevice(string $startDate, string $endDate): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT device_type AS label, COUNT(*) AS count
             FROM page_analytics
             WHERE visited_at >= :s AND visited_at <= :e
             GROUP BY device_type
             ORDER BY count DESC'
        );
        $stmt->execute([':s' => $startDate . ' 00:00:00', ':e' => $endDate . ' 23:59:59']);
        return array_map(static fn(array $r): array => [
            'label' => ucfirst((string) $r['label']),
            'count' => (int) $r['count'],
        ], $stmt->fetchAll());
    }

    /**
     * @return array<int, array{label: string, count: int}>
     */
    public static function byBrowser(string $startDate, string $endDate): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT browser AS label, COUNT(*) AS count
             FROM page_analytics
             WHERE visited_at >= :s AND visited_at <= :e
             GROUP BY browser
             ORDER BY count DESC
             LIMIT 10'
        );
        $stmt->execute([':s' => $startDate . ' 00:00:00', ':e' => $endDate . ' 23:59:59']);
        return array_map(static fn(array $r): array => [
            'label' => (string) $r['label'],
            'count' => (int) $r['count'],
        ], $stmt->fetchAll());
    }
}
