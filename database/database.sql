-- ============================================================================
-- ReelZy – Instagram Reels & Audio Downloader
-- Database Schema & Initial Configuration
-- Compatible with MySQL 8.0+ and MariaDB 10.6+
-- Charset: utf8mb4 / Collation: utf8mb4_unicode_ci
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `reelzy_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `reelzy_db`;

-- ----------------------------------------------------------------------------
-- 1. admins
-- Note: No default administrator account is inserted here for security.
-- Create your first admin via `php bin/create-admin.php` or the web setup wizard at `/rz-manage/setup.php` (automatically locked forever once an admin exists).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(60) NOT NULL,
    `email` VARCHAR(191) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admins_username` (`username`),
    UNIQUE KEY `uq_admins_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. download_logs
-- Privacy-first: stores domain & status only, never raw user IP or private URLs.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `download_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `download_type` ENUM('video', 'audio') NOT NULL,
    `source_domain` VARCHAR(191) NOT NULL,
    `status` ENUM('success', 'failed') NOT NULL,
    `error_message` TEXT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_download_logs_created_at` (`created_at`),
    KEY `idx_download_logs_type_status_date` (`download_type`, `status`, `created_at`),
    KEY `idx_download_logs_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. page_analytics
-- Privacy-first: visitor_hash is a salted SHA-256 hash (no raw IPs stored).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `page_analytics` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `page_name` VARCHAR(100) NOT NULL,
    `visitor_hash` CHAR(64) NOT NULL,
    `device_type` VARCHAR(32) NOT NULL DEFAULT 'desktop',
    `browser` VARCHAR(64) NOT NULL DEFAULT 'Other',
    `referrer` VARCHAR(255) NULL DEFAULT NULL,
    `visited_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_page_analytics_visited_at` (`visited_at`),
    KEY `idx_page_analytics_page_date` (`page_name`, `visited_at`),
    KEY `idx_page_analytics_visitor_date` (`visitor_hash`, `visited_at`),
    KEY `idx_page_analytics_device` (`device_type`),
    KEY `idx_page_analytics_browser` (`browser`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. advertisements
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `advertisements` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ad_name` VARCHAR(150) NOT NULL,
    `ad_code` MEDIUMTEXT NOT NULL,
    `placement` ENUM(
        'homepage_top',
        'homepage_between',
        'homepage_bottom',
        'audio_top',
        'audio_between',
        'audio_bottom',
        'footer'
    ) NOT NULL,
    `status` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_advertisements_placement_status` (`placement`, `status`),
    KEY `idx_advertisements_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. website_settings
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `website_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` MEDIUMTEXT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_website_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. admin_activity
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_activity` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` INT UNSIGNED NULL DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL,
    `details` TEXT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_admin_activity_admin_id` (`admin_id`),
    KEY `idx_admin_activity_action` (`action`),
    KEY `idx_admin_activity_created_at` (`created_at`),
    CONSTRAINT `fk_admin_activity_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Initial Default Website Settings (INSERT IGNORE preserves existing values)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `website_settings` (`setting_key`, `setting_value`) VALUES
    -- Branding & General
    ('site_name', 'ReelZy'),
    ('site_tagline', 'Download Reels. Save Your Vibes.'),
    ('site_description', 'ReelZy is a fast, modern Instagram Reels Downloader and Reel Audio Downloader for saving public MP4 videos and MP3 audio tracks you own or have permission to download.'),
    ('site_logo', ''),
    ('site_favicon', ''),
    ('contact_email', 'support@example.com'),
    ('contact_info', 'For support, licensing, or copyright inquiries, please reach out to our team by email. We respond to valid takedown and permission requests promptly.'),
    ('maintenance_mode', '0'),
    ('maintenance_message', 'ReelZy is currently undergoing scheduled maintenance to improve performance. Please check back shortly.'),

    -- SEO Metadata
    ('seo_title', 'Instagram Reels Downloader – ReelZy'),
    ('seo_description', 'Download public Instagram Reels in original MP4 quality with ReelZy. Fast, secure, mobile-friendly Instagram Reels Downloader with no account required.'),
    ('seo_keywords', 'Instagram Reels Downloader, download Instagram Reels, save Reels MP4, ReelZy'),
    ('seo_audio_title', 'Instagram Reel Audio Downloader – ReelZy'),
    ('seo_audio_description', 'Extract clean MP3 audio from supported public Instagram Reels using ReelZy. Preview tracks online and download high-quality MP3 files in seconds.'),
    ('seo_audio_keywords', 'Instagram Reel Audio Downloader, Reel to MP3, extract Instagram Reel audio, ReelZy'),

    -- Download Engine / Provider (defaults to yt-dlp local CLI; API credentials remain empty)
    ('api_provider', 'ytdlp'),
    ('ytdlp_path', ''),
    ('api_endpoint', ''),
    ('api_host', ''),
    ('api_key', ''),
    ('api_method', 'GET'),
    ('api_url_param', 'url'),
    ('api_auth_header', 'Authorization'),
    ('api_auth_prefix', 'Bearer'),
    ('api_extra_headers', ''),
    ('api_path_video', ''),
    ('api_path_thumbnail', ''),
    ('api_path_title', ''),
    ('api_path_author', ''),
    ('api_path_duration', ''),
    ('api_allowed_media_hosts', ''),
    ('api_last_test_status', 'untested'),
    ('api_last_test_message', 'Using built-in yt-dlp (bin/yt-dlp). No API key required.'),
    ('api_last_test_at', ''),

    -- FFmpeg & Processing
    ('ffmpeg_path', ''),
    ('default_audio_bitrate', '192'),
    ('max_file_size_mb', '150'),
    ('temp_file_ttl_minutes', '20'),
    ('max_concurrent_jobs', '4'),

    -- Advertisement Global & Per-Placement Toggles
    ('ads_enabled', '1'),
    ('ads_show_label', '1'),
    ('ad_placement_homepage_top', '1'),
    ('ad_placement_homepage_between', '1'),
    ('ad_placement_homepage_bottom', '1'),
    ('ad_placement_audio_top', '1'),
    ('ad_placement_audio_between', '1'),
    ('ad_placement_audio_bottom', '1'),
    ('ad_placement_footer', '1');

-- Default Configured Advertisement (idempotent: safe to re-import)
INSERT INTO `advertisements` (`ad_name`, `ad_code`, `placement`, `status`, `created_at`, `updated_at`)
SELECT
    'Adsterra Banner 728x90 (ID: 32676346)',
    '<script>\n  atOptions = {\n    ''key'' : ''23e8163909d43080e15dcad2b4b5e6a9'',\n    ''format'' : ''iframe'',\n    ''height'' : 90,\n    ''width'' : 728,\n    ''params'' : {}\n  };\n</script>\n<script data-cfasync="false" src="https://bauval.org/22/23e8163909d43080e15dcad2b4b5e6a9"></script>',
    'homepage_top',
    1,
    UTC_TIMESTAMP(),
    UTC_TIMESTAMP()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `advertisements`
    WHERE `placement` = 'homepage_top'
      AND `ad_name` = 'Adsterra Banner 728x90 (ID: 32676346)'
);

SET FOREIGN_KEY_CHECKS = 1;
