<?php

declare(strict_types=1);

namespace ReelZy\Controllers;

use ReelZy\Config\Database;
use ReelZy\Helpers\Crypto;
use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;
use ReelZy\Helpers\SystemCheck;
use ReelZy\Helpers\Upload;
use ReelZy\Helpers\UrlValidator;
use ReelZy\Helpers\View;
use ReelZy\Middleware\AdminAuthMiddleware;
use ReelZy\Middleware\CsrfMiddleware;
use ReelZy\Models\AdminActivity;
use ReelZy\Models\Setting;
use ReelZy\Services\HttpClient;
use ReelZy\Services\InstagramDownloader;
use ReelZy\Services\TempFileManager;

final class AdminSettingsController
{
    public function index(): void
    {
        $admin = AdminAuthMiddleware::requireAuth();
        $tab = isset($_GET['tab']) && is_string($_GET['tab']) ? $_GET['tab'] : 'general';
        $validTabs = ['general', 'seo', 'api', 'media', 'ads', 'system'];
        if (!in_array($tab, $validTabs, true)) {
            $tab = 'general';
        }

        /** @var array<string, string> $placements */
        $placements = $GLOBALS['reelzy_config']['ad_placements'];
        /** @var array<string, string> $providers */
        $providers = $GLOBALS['reelzy_config']['api_providers'];

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
            $section = (string) ($_POST['section'] ?? 'general');
            $redirectTab = match ($section) {
                'test_api'   => 'api',
                'clean_temp' => 'media',
                default      => in_array($section, $validTabs, true) ? $section : 'general',
            };
            CsrfMiddleware::verifyForm('admin_settings', Security::adminUrl('settings.php?tab=') . $redirectTab);

            match ($section) {
                'general'    => $this->saveGeneral((int) $admin['id']),
                'seo'        => $this->saveSeo((int) $admin['id']),
                'api'        => $this->saveApi((int) $admin['id'], $providers),
                'test_api'   => $this->testApi((int) $admin['id']),
                'media'      => $this->saveMedia((int) $admin['id']),
                'clean_temp' => $this->cleanTemp((int) $admin['id']),
                'ads'        => $this->saveAds((int) $admin['id'], $placements),
                default      => Response::redirect(Security::adminUrl('settings.php')),
            };
        }

        $settings = Setting::all();
        $ffmpeg = SystemCheck::detectFfmpeg($settings['ffmpeg_path'] ?? '', true);
        $ytdlp = SystemCheck::detectYtDlp($settings['ytdlp_path'] ?? '', true);
        $checks = SystemCheck::fullReport($settings['ffmpeg_path'] ?? '', $settings['ytdlp_path'] ?? '');
        $tempStats = TempFileManager::stats();
        $maskedKey = Crypto::mask(Setting::getDecryptedApiKey());
        $downloader = new InstagramDownloader();

        View::render('admin/settings', [
            'admin'         => $admin,
            'settings'      => $settings,
            'activeMenu'    => 'settings',
            'pageTitle'     => 'Settings',
            'tab'           => $tab,
            'flash'         => Response::pullFlash(),
            'placements'    => $placements,
            'providers'     => $providers,
            'ffmpeg'        => $ffmpeg,
            'ytdlp'         => $ytdlp,
            'checks'        => $checks,
            'tempStats'     => $tempStats,
            'maskedKey'     => $maskedKey,
            'hasAppKey'     => Crypto::hasKey(),
            'apiConfigured' => $downloader->isConfigured(),
            'dbVersion'     => Database::serverVersion(),
            'csrfField'     => Security::csrfField('admin_settings'),
        ], 'admin');
    }

    private function saveGeneral(int $adminId): never
    {
        $siteName = trim(substr((string) ($_POST['site_name'] ?? 'ReelZy'), 0, 80)) ?: 'ReelZy';
        $tagline = trim(substr((string) ($_POST['site_tagline'] ?? ''), 0, 160));
        $desc = trim(substr((string) ($_POST['site_description'] ?? ''), 0, 1000));
        $contactEmail = trim((string) ($_POST['contact_email'] ?? ''));
        $contactInfo = trim(substr((string) ($_POST['contact_info'] ?? ''), 0, 2000));
        $maintenance = isset($_POST['maintenance_mode']) ? '1' : '0';
        $maintMsg = trim(substr((string) ($_POST['maintenance_message'] ?? ''), 0, 500));

        if ($contactEmail !== '' && filter_var($contactEmail, FILTER_VALIDATE_EMAIL) === false) {
            Response::flash('error', 'Please enter a valid contact email address.');
            Response::redirect(Security::adminUrl('settings.php?tab=general'));
        }

        $pairs = [
            'site_name'           => $siteName,
            'site_tagline'        => $tagline,
            'site_description'    => $desc,
            'contact_email'       => $contactEmail,
            'contact_info'        => $contactInfo,
            'maintenance_mode'    => $maintenance,
            'maintenance_message' => $maintMsg !== '' ? $maintMsg : 'ReelZy is currently under maintenance.',
        ];

        $warnings = [];
        if (isset($_POST['remove_logo'])) {
            Upload::deleteOld(Setting::get('site_logo', ''));
            $pairs['site_logo'] = '';
        } elseif (!empty($_FILES['site_logo']['name'])) {
            $up = Upload::saveImage($_FILES['site_logo'], 'logo', ['png', 'jpg', 'jpeg', 'webp', 'svg'], 2097152);
            if ($up['ok'] && isset($up['path'])) {
                Upload::deleteOld(Setting::get('site_logo', ''));
                $pairs['site_logo'] = $up['path'];
            } else {
                $warnings[] = 'Logo upload: ' . ($up['error'] ?? 'Failed');
            }
        }

        if (isset($_POST['remove_favicon'])) {
            Upload::deleteOld(Setting::get('site_favicon', ''));
            $pairs['site_favicon'] = '';
        } elseif (!empty($_FILES['site_favicon']['name'])) {
            $up = Upload::saveImage($_FILES['site_favicon'], 'favicon', ['png', 'ico', 'svg'], 1048576);
            if ($up['ok'] && isset($up['path'])) {
                Upload::deleteOld(Setting::get('site_favicon', ''));
                $pairs['site_favicon'] = $up['path'];
            } else {
                $warnings[] = 'Favicon upload: ' . ($up['error'] ?? 'Failed');
            }
        }

        Setting::setMany($pairs);
        AdminActivity::log($adminId, 'settings_general', 'Updated general branding and maintenance settings (maintenance=' . $maintenance . ')');

        if ($warnings !== []) {
            Response::flash('warning', 'Settings saved with notices: ' . implode(' | ', $warnings));
        } else {
            Response::flash('success', 'General & branding settings saved.');
        }
        Response::redirect(Security::adminUrl('settings.php?tab=general'));
    }

    private function saveSeo(int $adminId): never
    {
        $pairs = [
            'seo_title'             => trim(substr((string) ($_POST['seo_title'] ?? ''), 0, 160)),
            'seo_description'       => trim(substr((string) ($_POST['seo_description'] ?? ''), 0, 320)),
            'seo_keywords'          => trim(substr((string) ($_POST['seo_keywords'] ?? ''), 0, 400)),
            'seo_audio_title'       => trim(substr((string) ($_POST['seo_audio_title'] ?? ''), 0, 160)),
            'seo_audio_description' => trim(substr((string) ($_POST['seo_audio_description'] ?? ''), 0, 320)),
            'seo_audio_keywords'    => trim(substr((string) ($_POST['seo_audio_keywords'] ?? ''), 0, 400)),
        ];
        Setting::setMany($pairs);
        AdminActivity::log($adminId, 'settings_seo', 'Updated SEO titles, meta descriptions, and keywords');
        Response::flash('success', 'SEO settings saved.');
        Response::redirect(Security::adminUrl('settings.php?tab=seo'));
    }

    /**
     * @param array<string, string> $providers
     */
    private function saveApi(int $adminId, array $providers): never
    {
        $provider = trim((string) ($_POST['api_provider'] ?? 'ytdlp'));
        if (!isset($providers[$provider])) {
            $provider = 'none';
        }
        $ytdlpPath = trim((string) ($_POST['ytdlp_path'] ?? ''));
        if ($ytdlpPath !== '' && !preg_match('#^[A-Za-z0-9._/\\:-]+$#', $ytdlpPath)) {
            Response::flash('error', 'yt-dlp binary path contains invalid characters.');
            Response::redirect(Security::adminUrl('settings.php?tab=api'));
        }

        $endpoint = array_key_exists('api_endpoint', $_POST)
            ? trim((string) $_POST['api_endpoint'])
            : Setting::get('api_endpoint', '');
        $allowLocal = HttpClient::allowLocalTesting();

        if (!in_array($provider, ['none', 'ytdlp'], true) && $endpoint !== '' && UrlValidator::validateEndpointUrl($endpoint, $allowLocal) === null) {
            Response::flash('error', 'API Endpoint must be a valid HTTPS URL (without embedded credentials).');
            Response::redirect(Security::adminUrl('settings.php?tab=api'));
        }

        $method = strtoupper(trim((string) ($_POST['api_method'] ?? 'GET')));
        if (!in_array($method, ['GET', 'POST'], true)) {
            $method = 'GET';
        }

        $pairs = [
            'api_provider'            => $provider,
            'ytdlp_path'              => $ytdlpPath,
            'api_endpoint'            => $endpoint,
            'api_host'                => trim(substr((string) ($_POST['api_host'] ?? ''), 0, 191)),
            'api_method'              => $method,
            'api_url_param'           => preg_replace('/[^A-Za-z0-9_.-]/', '', trim((string) ($_POST['api_url_param'] ?? 'url'))) ?: 'url',
            'api_auth_header'         => preg_replace('/[^A-Za-z0-9-]/', '', trim((string) ($_POST['api_auth_header'] ?? 'Authorization'))) ?: 'Authorization',
            'api_auth_prefix'         => trim(substr((string) ($_POST['api_auth_prefix'] ?? ''), 0, 40)),
            'api_extra_headers'       => trim(substr((string) ($_POST['api_extra_headers'] ?? ''), 0, 1000)),
            'api_path_video'          => trim(substr((string) ($_POST['api_path_video'] ?? ''), 0, 120)),
            'api_path_thumbnail'      => trim(substr((string) ($_POST['api_path_thumbnail'] ?? ''), 0, 120)),
            'api_path_title'          => trim(substr((string) ($_POST['api_path_title'] ?? ''), 0, 120)),
            'api_path_author'         => trim(substr((string) ($_POST['api_path_author'] ?? ''), 0, 120)),
            'api_path_duration'       => trim(substr((string) ($_POST['api_path_duration'] ?? ''), 0, 120)),
            'api_allowed_media_hosts' => trim(substr((string) ($_POST['api_allowed_media_hosts'] ?? ''), 0, 500)),
        ];

        $newKey = trim((string) ($_POST['api_key'] ?? ''));
        if (isset($_POST['clear_api_key'])) {
            $pairs['api_key'] = '';
        } elseif ($newKey !== '') {
            if (!Crypto::hasKey()) {
                Response::flash('error', 'Set a 64-character hex APP_KEY in config/env.php before saving API credentials so they can be encrypted at rest.');
                Response::redirect(Security::adminUrl('settings.php?tab=api'));
            }
            $pairs['api_key'] = Crypto::encrypt($newKey);
        }

        if ($provider === 'none') {
            $pairs['api_last_test_status'] = 'unconfigured';
            $pairs['api_last_test_message'] = 'Downloads disabled.';
            $pairs['api_last_test_at'] = gmdate('Y-m-d H:i:s');
            $flashType = 'success';
            $flashMsg = 'Download provider disabled.';
        } elseif ($provider === 'ytdlp') {
            $yt = SystemCheck::detectYtDlp($ytdlpPath, true);
            $ytSrc = !empty($yt['bundled']) ? 'built-in bin/yt-dlp' : $yt['binary'];
            $pairs['api_last_test_status'] = $yt['available'] ? 'connected' : 'error';
            $pairs['api_last_test_message'] = $yt['available']
                ? ('yt-dlp ' . $yt['version'] . ' is ready (' . $ytSrc . ').')
                : $yt['reason'];
            $pairs['api_last_test_at'] = gmdate('Y-m-d H:i:s');
            $flashType = $yt['available'] ? 'success' : 'warning';
            $flashMsg = $yt['available']
                ? ('Saved! yt-dlp ' . $yt['version'] . (!empty($yt['bundled']) ? ' (built-in)' : '') . ' is ready for public Reel downloads.')
                : ('Saved, but yt-dlp is not ready yet: ' . $yt['reason']);
        } else {
            $pairs['api_last_test_status'] = 'untested';
            $pairs['api_last_test_message'] = 'Configuration saved. Click "Test Connection" to verify connectivity.';
            $flashType = 'success';
            $flashMsg = 'API provider configuration saved securely. Run "Test Connection" to verify.';
        }

        Setting::setMany($pairs);
        AdminActivity::log($adminId, 'settings_api', 'Updated download provider configuration (provider=' . $provider . ')');
        Response::flash($flashType, $flashMsg);
        Response::redirect(Security::adminUrl('settings.php?tab=api'));
    }

    private function testApi(int $adminId): never
    {
        $downloader = new InstagramDownloader();
        $result = $downloader->testProviderConnection();

        Setting::setMany([
            'api_last_test_status'  => $result['status'],
            'api_last_test_message' => $result['message'],
            'api_last_test_at'      => gmdate('Y-m-d H:i:s'),
        ]);

        AdminActivity::log($adminId, 'api_connection_test', 'API test result: ' . $result['status'] . ' – ' . $result['message']);
        Response::flash($result['ok'] ? 'success' : 'error', $result['message']);
        Response::redirect(Security::adminUrl('settings.php?tab=api'));
    }

    private function saveMedia(int $adminId): never
    {
        $ffPath = trim((string) ($_POST['ffmpeg_path'] ?? ''));
        if ($ffPath !== '' && !preg_match('#^[A-Za-z0-9._/\\:-]+$#', $ffPath)) {
            Response::flash('error', 'FFmpeg path contains invalid characters.');
            Response::redirect(Security::adminUrl('settings.php?tab=media'));
        }
        $bitrate = (int) ($_POST['default_audio_bitrate'] ?? 192);
        if (!in_array($bitrate, [128, 192, 256, 320], true)) {
            $bitrate = 192;
        }
        $maxMb = max(10, min(500, (int) ($_POST['max_file_size_mb'] ?? 150)));
        $ttl = max(5, min(180, (int) ($_POST['temp_file_ttl_minutes'] ?? 20)));
        $jobs = max(1, min(16, (int) ($_POST['max_concurrent_jobs'] ?? 4)));

        Setting::setMany([
            'ffmpeg_path'           => $ffPath,
            'default_audio_bitrate' => (string) $bitrate,
            'max_file_size_mb'      => (string) $maxMb,
            'temp_file_ttl_minutes' => (string) $ttl,
            'max_concurrent_jobs'   => (string) $jobs,
        ]);

        AdminActivity::log($adminId, 'settings_media', "Updated FFmpeg/media settings (bitrate={$bitrate}k, max={$maxMb}MB, ttl={$ttl}m)");
        Response::flash('success', 'FFmpeg & media processing settings saved.');
        Response::redirect(Security::adminUrl('settings.php?tab=media'));
    }

    private function cleanTemp(int $adminId): never
    {
        $res = TempFileManager::cleanup(true);
        AdminActivity::log($adminId, 'temp_cleanup', "Removed {$res['deleted']} temp file(s), freed " . Response::formatBytes($res['bytes_freed']));
        Response::flash('success', "Cleaned {$res['deleted']} temporary file(s) (" . Response::formatBytes($res['bytes_freed']) . " freed).");
        Response::redirect(Security::adminUrl('settings.php?tab=media'));
    }

    /**
     * @param array<string, string> $placements
     */
    private function saveAds(int $adminId, array $placements): never
    {
        $pairs = [
            'ads_enabled'    => isset($_POST['ads_enabled']) ? '1' : '0',
            'ads_show_label' => isset($_POST['ads_show_label']) ? '1' : '0',
        ];
        foreach (array_keys($placements) as $key) {
            $pairs['ad_placement_' . $key] = isset($_POST['placement_' . $key]) ? '1' : '0';
        }
        Setting::setMany($pairs);
        AdminActivity::log($adminId, 'settings_ads', 'Updated advertisement toggles from Settings');
        Response::flash('success', 'Advertisement settings saved.');
        Response::redirect(Security::adminUrl('settings.php?tab=ads'));
    }
}
