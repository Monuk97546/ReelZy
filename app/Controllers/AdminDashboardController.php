<?php

declare(strict_types=1);

namespace ReelZy\Controllers;

use ReelZy\Helpers\Response;
use ReelZy\Helpers\SystemCheck;
use ReelZy\Helpers\View;
use ReelZy\Middleware\AdminAuthMiddleware;
use ReelZy\Models\AdminActivity;
use ReelZy\Models\Advertisement;
use ReelZy\Models\DownloadLog;
use ReelZy\Models\PageAnalytics;
use ReelZy\Models\Setting;
use ReelZy\Services\AnalyticsService;
use ReelZy\Services\InstagramDownloader;

final class AdminDashboardController
{
    public function index(): void
    {
        $admin = AdminAuthMiddleware::requireAuth();
        $settings = Setting::all();

        $traffic = PageAnalytics::overallStats();
        $downloads = DownloadLog::overallStats();
        $adSummary = Advertisement::countSummary();
        $recentActivity = AdminActivity::recent(8);
        $recentDownloads = DownloadLog::recent(8);

        $ffmpeg = SystemCheck::detectFfmpeg($settings['ffmpeg_path'] ?? '');
        $ytdlp = SystemCheck::detectYtDlp($settings['ytdlp_path'] ?? '');
        $downloader = new InstagramDownloader();
        $apiConfigured = $downloader->isConfigured();
        if (($settings['api_provider'] ?? 'ytdlp') === 'ytdlp') {
            $apiStatus = $apiConfigured ? 'connected' : 'error';
        } else {
            $apiStatus = $apiConfigured ? ($settings['api_last_test_status'] ?? 'configured') : 'unconfigured';
        }

        // Build chart datasets: 7d, 30d, 12m
        $today = gmdate('Y-m-d');
        $start7 = gmdate('Y-m-d', strtotime('-6 days'));
        $start30 = gmdate('Y-m-d', strtotime('-29 days'));

        $dailyTraffic30 = PageAnalytics::dailySeries($start30, $today);
        $dailyDl30 = DownloadLog::dailySeries($start30, $today);
        $monthlyTraffic = PageAnalytics::monthlySeries(12);
        $monthlyDl = DownloadLog::monthlySeries(12);

        $buildDaily = static function (string $s, string $e) use ($dailyTraffic30, $dailyDl30): array {
            $axis = AnalyticsService::dateAxis($s, $e);
            $views = [];
            $visitors = [];
            $dl = [];
            foreach ($axis['keys'] as $k) {
                $views[] = $dailyTraffic30[$k]['views'] ?? 0;
                $visitors[] = $dailyTraffic30[$k]['visitors'] ?? 0;
                $dl[] = ($dailyDl30[$k]['video'] ?? 0) + ($dailyDl30[$k]['audio'] ?? 0);
            }
            return ['labels' => $axis['labels'], 'views' => $views, 'visitors' => $visitors, 'downloads' => $dl];
        };

        $mAxis = AnalyticsService::monthAxis(12);
        $mViews = [];
        $mVisitors = [];
        $mDl = [];
        foreach ($mAxis['keys'] as $k) {
            $mViews[] = $monthlyTraffic[$k]['views'] ?? 0;
            $mVisitors[] = $monthlyTraffic[$k]['visitors'] ?? 0;
            $mDl[] = ($monthlyDl[$k]['video'] ?? 0) + ($monthlyDl[$k]['audio'] ?? 0);
        }

        $chartData = [
            '7d'  => $buildDaily($start7, $today),
            '30d' => $buildDaily($start30, $today),
            '12m' => ['labels' => $mAxis['labels'], 'views' => $mViews, 'visitors' => $mVisitors, 'downloads' => $mDl],
            'breakdown' => [
                'video_success' => $downloads['video_success'],
                'video_failed'  => $downloads['video_failed'],
                'audio_success' => $downloads['audio_success'],
                'audio_failed'  => $downloads['audio_failed'],
            ],
        ];

        View::render('admin/dashboard', [
            'admin'           => $admin,
            'settings'        => $settings,
            'activeMenu'      => 'dashboard',
            'pageTitle'       => 'Dashboard',
            'flash'           => Response::pullFlash(),
            'traffic'         => $traffic,
            'downloads'       => $downloads,
            'adSummary'       => $adSummary,
            'recentActivity'  => $recentActivity,
            'recentDownloads' => $recentDownloads,
            'ffmpeg'          => $ffmpeg,
            'ytdlp'           => $ytdlp,
            'apiConfigured'   => $apiConfigured,
            'apiStatus'       => $apiStatus,
            'chartDataJson'   => json_encode($chartData, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        ], 'admin');
    }
}
