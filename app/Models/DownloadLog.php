<?php

declare(strict_types=1);

namespace ReelZy\Models;

use ReelZy\Config\Database;

final class DownloadLog
{
    public static function record(string $type, string $domain, string $status, ?string $errorMessage = null): void
    {
        try {
            $type = $type === 'audio' ? 'audio' : 'video';
            $status = $status === 'success' ? 'success' : 'failed';
            $stmt = Database::connection()->prepare(
                'INSERT INTO download_logs (download_type, source_domain, status, error_message, created_at)
                 VALUES (:t, :d, :s, :e, UTC_TIMESTAMP())'
            );
            $stmt->execute([
                ':t' => $type,
                ':d' => substr(trim($domain) !== '' ? trim($domain) : 'unknown', 0, 191),
                ':s' => $status,
                ':e' => $errorMessage !== null ? substr(trim($errorMessage), 0, 1000) : null,
            ]);
        } catch (\Throwable) {
            // Never interrupt download response on logging failure
        }
    }

    /**
     * @return array<string, int>
     */
    public static function overallStats(): array
    {
        $sql = "SELECT
            COUNT(*) AS total_attempts,
            COALESCE(SUM(download_type = 'video'), 0) AS video_total,
            COALESCE(SUM(download_type = 'video' AND status = 'success'), 0) AS video_success,
            COALESCE(SUM(download_type = 'video' AND status = 'failed'), 0) AS video_failed,
            COALESCE(SUM(download_type = 'audio'), 0) AS audio_total,
            COALESCE(SUM(download_type = 'audio' AND status = 'success'), 0) AS audio_success,
            COALESCE(SUM(download_type = 'audio' AND status = 'failed'), 0) AS audio_failed,
            COALESCE(SUM(created_at >= UTC_DATE()), 0) AS today_total,
            COALESCE(SUM(created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)), 0) AS weekly_total,
            COALESCE(SUM(created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)), 0) AS monthly_total
            FROM download_logs";
        $row = Database::connection()->query($sql)->fetch() ?: [];
        return array_map('intval', $row);
    }

    /**
     * @return array<string, int>
     */
    public static function rangeStats(string $startDate, string $endDate): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(download_type = 'video'), 0) AS video_total,
                COALESCE(SUM(download_type = 'video' AND status = 'success'), 0) AS video_success,
                COALESCE(SUM(download_type = 'video' AND status = 'failed'), 0) AS video_failed,
                COALESCE(SUM(download_type = 'audio'), 0) AS audio_total,
                COALESCE(SUM(download_type = 'audio' AND status = 'success'), 0) AS audio_success,
                COALESCE(SUM(download_type = 'audio' AND status = 'failed'), 0) AS audio_failed,
                COALESCE(SUM(status = 'success'), 0) AS success_total,
                COALESCE(SUM(status = 'failed'), 0) AS failed_total
             FROM download_logs
             WHERE created_at >= :s AND created_at <= :e"
        );
        $stmt->execute([':s' => $startDate . ' 00:00:00', ':e' => $endDate . ' 23:59:59']);
        $row = $stmt->fetch() ?: [];
        return array_map('intval', $row);
    }

    /**
     * @return array<string, array{video: int, audio: int, success: int, failed: int}>
     */
    public static function dailySeries(string $startDate, string $endDate): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT DATE(created_at) AS day,
                    COALESCE(SUM(download_type = 'video'), 0) AS video,
                    COALESCE(SUM(download_type = 'audio'), 0) AS audio,
                    COALESCE(SUM(status = 'success'), 0) AS success,
                    COALESCE(SUM(status = 'failed'), 0) AS failed
             FROM download_logs
             WHERE created_at >= :s AND created_at <= :e
             GROUP BY DATE(created_at)
             ORDER BY day ASC"
        );
        $stmt->execute([':s' => $startDate . ' 00:00:00', ':e' => $endDate . ' 23:59:59']);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['day']] = [
                'video'   => (int) $row['video'],
                'audio'   => (int) $row['audio'],
                'success' => (int) $row['success'],
                'failed'  => (int) $row['failed'],
            ];
        }
        return $map;
    }

    /**
     * @return array<string, array{video: int, audio: int}>
     */
    public static function monthlySeries(int $months = 12): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym,
                    COALESCE(SUM(download_type = 'video'), 0) AS video,
                    COALESCE(SUM(download_type = 'audio'), 0) AS audio
             FROM download_logs
             WHERE created_at >= DATE_SUB(DATE_FORMAT(UTC_DATE(), '%Y-%m-01 00:00:00'), INTERVAL :m MONTH)
             GROUP BY ym
             ORDER BY ym ASC"
        );
        $stmt->bindValue(':m', max(1, $months - 1), \PDO::PARAM_INT);
        $stmt->execute();
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['ym']] = [
                'video' => (int) $row['video'],
                'audio' => (int) $row['audio'],
            ];
        }
        return $map;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $limit = 12, string $type = '', string $status = '', ?string $startDate = null, ?string $endDate = null): array
    {
        $where = [];
        $params = [];
        if (in_array($type, ['video', 'audio'], true)) {
            $where[] = 'download_type = :t';
            $params[':t'] = $type;
        }
        if (in_array($status, ['success', 'failed'], true)) {
            $where[] = 'status = :s';
            $params[':s'] = $status;
        }
        if ($startDate !== null && $endDate !== null) {
            $where[] = 'created_at >= :sd AND created_at <= :ed';
            $params[':sd'] = $startDate . ' 00:00:00';
            $params[':ed'] = $endDate . ' 23:59:59';
        }
        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $stmt = Database::connection()->prepare(
            "SELECT id, download_type, source_domain, status, error_message, created_at
             FROM download_logs
             {$whereSql}
             ORDER BY id DESC
             LIMIT :lim"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', max(1, min(100, $limit)), \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
