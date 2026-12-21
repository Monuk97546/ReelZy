<?php

declare(strict_types=1);

namespace ReelZy\Controllers;

use ReelZy\Helpers\Response;
use ReelZy\Helpers\View;
use ReelZy\Middleware\AdminAuthMiddleware;
use ReelZy\Models\DownloadLog;
use ReelZy\Models\PageAnalytics;
use ReelZy\Models\Setting;
use ReelZy\Services\AnalyticsService;

final class AdminAnalyticsController
{
    public function index(): void
    {
        $admin = AdminAuthMiddleware::requireAuth();
        $settings = Setting::all();

        $today = gmdate('Y-m-d');
        $preset = isset($_GET['preset']) && is_string($_GET['preset']) ? $_GET['preset'] : '30d';
        $rawStart = isset($_GET['start']) && is_string($_GET['start']) ? trim($_GET['start']) : '';
        $rawEnd = isset($_GET['end']) && is_string($_GET['end']) ? trim($_GET['end']) : '';

        if ($rawStart !== '' && $rawEnd !== '' && $this->isValidDate($rawStart) && $this->isValidDate($rawEnd)) {
            $preset = 'custom';
            $startDate = $rawStart <= $rawEnd ? $rawStart : $rawEnd;
            $endDate = $rawStart <= $rawEnd ? $rawEnd : $rawStart;
        } else {
            $endDate = $today;
            $startDate = match ($preset) {
                'today' => $today,
                '7d'    => gmdate('Y-m-d', strtotime('-6 days')),
                '90d'   => gmdate('Y-m-d', strtotime('-89 days')),
                default => gmdate('Y-m-d', strtotime('-29 days')),
            };
            if (!in_array($preset, ['today', '7d', '30d', '90d'], true)) {
                $preset = '30d';
            }
        }

        // Cap range to 365 days
        $diffDays = (int) ((strtotime($endDate) - strtotime($startDate)) / 86400);
        if ($diffDays > 365) {
            $startDate = gmdate('Y-m-d', strtotime($endDate . ' -365 days'));
        }

        $logType = isset($_GET['type']) && is_string($_GET['type']) ? $_GET['type'] : '';
        $logStatus = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';

        $overallTraffic = PageAnalytics::overallStats();
        $rangeTraffic = PageAnalytics::rangeSummary($startDate, $endDate);
        $rangeDownloads = DownloadLog::rangeStats($startDate, $endDate);
        $byPage = PageAnalytics::byPage($startDate, $endDate);
        $byDevice = PageAnalytics::byDevice($startDate, $endDate);
        $byBrowser = PageAnalytics::byBrowser($startDate, $endDate);
        $logs = DownloadLog::recent(30, $logType, $logStatus, $startDate, $endDate);

        $axis = AnalyticsService::dateAxis($startDate, $endDate);
        $dailyT = PageAnalytics::dailySeries($startDate, $endDate);
        $dailyD = DownloadLog::dailySeries($startDate, $endDate);

        $viewsSeries = [];
        $visitorsSeries = [];
        $videoSeries = [];
        $audioSeries = [];
        foreach ($axis['keys'] as $k) {
            $viewsSeries[] = $dailyT[$k]['views'] ?? 0;
            $visitorsSeries[] = $dailyT[$k]['visitors'] ?? 0;
            $videoSeries[] = $dailyD[$k]['video'] ?? 0;
            $audioSeries[] = $dailyD[$k]['audio'] ?? 0;
        }

        $chartData = [
            'labels'   => $axis['labels'],
            'views'    => $viewsSeries,
            'visitors' => $visitorsSeries,
            'video'    => $videoSeries,
            'audio'    => $audioSeries,
            'devices'  => $byDevice,
            'browsers' => $byBrowser,
        ];

        View::render('admin/analytics', [
            'admin'          => $admin,
            'settings'       => $settings,
            'activeMenu'     => 'analytics',
            'pageTitle'      => 'Analytics',
            'flash'          => Response::pullFlash(),
            'preset'         => $preset,
            'startDate'      => $startDate,
            'endDate'        => $endDate,
            'logType'        => $logType,
            'logStatus'      => $logStatus,
            'overallTraffic' => $overallTraffic,
            'rangeTraffic'   => $rangeTraffic,
            'rangeDownloads' => $rangeDownloads,
            'byPage'         => $byPage,
            'byDevice'       => $byDevice,
            'byBrowser'      => $byBrowser,
            'logs'           => $logs,
            'chartDataJson'  => json_encode($chartData, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        ], 'admin');
    }

    private function isValidDate(string $d): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            return false;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $d);
        return $dt !== false && $dt->format('Y-m-d') === $d;
    }
}
