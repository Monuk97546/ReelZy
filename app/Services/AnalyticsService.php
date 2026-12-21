<?php

declare(strict_types=1);

namespace ReelZy\Services;

use ReelZy\Helpers\Security;
use ReelZy\Models\PageAnalytics;

final class AnalyticsService
{
    public static function track(string $pageName): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'GET') {
            return;
        }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $device = self::detectDevice($ua);
        $browser = self::detectBrowser($ua);

        // Daily-rotating privacy-preserving visitor hash (no raw IP stored)
        $visitorHash = Security::hashIdentifier(
            Security::clientIp() . '|' . substr($ua, 0, 120) . '|' . gmdate('Y-m-d'),
            'analytics-visitor'
        );

        $referrer = self::normalizeReferrer((string) ($_SERVER['HTTP_REFERER'] ?? ''));

        PageAnalytics::record($pageName, $visitorHash, $device, $browser, $referrer);
    }

    public static function detectDevice(string $ua): string
    {
        $l = strtolower($ua);
        if ($l === '' || preg_match('/bot|crawl|spider|slurp|mediapartners|bingpreview|lighthouse|curl|wget|python-requests|headless/i', $l)) {
            if (preg_match('/headlesschrome/i', $l)) {
                return str_contains($l, 'mobile') ? 'mobile' : 'desktop';
            }
            return 'bot';
        }
        if (preg_match('/ipad|tablet|playbook|silk|kindle|(android(?!.*mobile))/i', $l)) {
            return 'tablet';
        }
        if (preg_match('/mobile|iphone|ipod|blackberry|opera mini|iemobile|wpdesktop|windows phone|webos|android.*mobile/i', $l)) {
            return 'mobile';
        }
        return 'desktop';
    }

    public static function detectBrowser(string $ua): string
    {
        if ($ua === '') {
            return 'Unknown';
        }
        if (preg_match('/Edg(?:A|iOS)?\//i', $ua)) {
            return 'Edge';
        }
        if (preg_match('/OPR\/|Opera/i', $ua)) {
            return 'Opera';
        }
        if (preg_match('/SamsungBrowser/i', $ua)) {
            return 'Samsung Internet';
        }
        if (preg_match('/Brave/i', $ua)) {
            return 'Brave';
        }
        if (preg_match('/Vivaldi/i', $ua)) {
            return 'Vivaldi';
        }
        if (preg_match('/Firefox|FxiOS/i', $ua)) {
            return 'Firefox';
        }
        if (preg_match('/Chrome|CriOS/i', $ua)) {
            return 'Chrome';
        }
        if (preg_match('/Safari/i', $ua)) {
            return 'Safari';
        }
        if (preg_match('/bot|crawl|spider|curl|wget/i', $ua)) {
            return 'Bot / CLI';
        }
        return 'Other';
    }

    private static function normalizeReferrer(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $parts = parse_url($raw);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $refHost = strtolower((string) $parts['host']);
        $selfHost = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
        if ($refHost === $selfHost) {
            return null;
        }
        return substr($refHost, 0, 255);
    }

    /**
     * Build a contiguous date-labeled array between $startDate and $endDate inclusive.
     *
     * @return array{labels: string[], keys: string[]}
     */
    public static function dateAxis(string $startDate, string $endDate): array
    {
        $labels = [];
        $keys = [];
        $cur = new \DateTimeImmutable($startDate, new \DateTimeZone('UTC'));
        $end = new \DateTimeImmutable($endDate, new \DateTimeZone('UTC'));
        $count = 0;
        while ($cur <= $end && $count < 366) {
            $keys[] = $cur->format('Y-m-d');
            $labels[] = $cur->format('M j');
            $cur = $cur->modify('+1 day');
            $count++;
        }
        return ['labels' => $labels, 'keys' => $keys];
    }

    /**
     * Build contiguous month labels for the trailing $months months.
     *
     * @return array{labels: string[], keys: string[]}
     */
    public static function monthAxis(int $months = 12): array
    {
        $labels = [];
        $keys = [];
        $now = new \DateTimeImmutable('first day of this month', new \DateTimeZone('UTC'));
        $start = $now->modify('-' . max(0, $months - 1) . ' months');
        for ($i = 0; $i < $months; $i++) {
            $m = $start->modify('+' . $i . ' months');
            $keys[] = $m->format('Y-m');
            $labels[] = $m->format('M Y');
        }
        return ['labels' => $labels, 'keys' => $keys];
    }
}
