<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;
use ReelZy\Helpers\View;

$siteName = $settings['site_name'] ?? 'ReelZy';
$menu = $activeMenu ?? 'dashboard';
$assetVer = '1.0.6';
$logoutCsrf = Security::csrfField('admin_logout');
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title><?= Security::e($pageTitle ?? 'Admin') ?> – <?= Security::e($siteName) ?> Admin</title>
    <link rel="icon" href="/assets/images/favicon.svg">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('reelzy_theme');
                if (saved === 'dark' || saved === 'light') {
                    document.documentElement.setAttribute('data-theme', saved);
                }
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/admin.css?v=<?= $assetVer ?>">
</head>
<body class="adm-body" data-admin-path="<?= Security::e(Security::adminPath()) ?>">
    <div class="adm-shell">
        <div class="adm-backdrop" id="adm-backdrop" hidden></div>

        <aside class="adm-sidebar" id="adm-sidebar" aria-label="Admin navigation">
            <div class="adm-sidebar-head">
                <a href="<?= Security::e(Security::adminPath()) ?>/index.php" class="adm-brand">
                    <?= View::capture('partials/logo', ['settings' => $settings, 'logoSize' => 32]) ?>
                    <span class="adm-badge-role">Admin</span>
                </a>
                <button type="button" class="adm-icon-btn adm-close-sidebar" id="adm-close-sidebar" aria-label="Close sidebar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>

            <nav class="adm-nav">
                <a href="<?= Security::e(Security::adminPath()) ?>/index.php" class="adm-nav-item<?= $menu === 'dashboard' ? ' is-active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
                    <span>Dashboard</span>
                </a>
                <a href="<?= Security::e(Security::adminPath()) ?>/analytics.php" class="adm-nav-item<?= $menu === 'analytics' ? ' is-active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                    <span>Analytics</span>
                </a>
                <a href="<?= Security::e(Security::adminPath()) ?>/advertisements.php" class="adm-nav-item<?= $menu === 'advertisements' ? ' is-active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 3l-4 4-4-4"/></svg>
                    <span>Advertisements</span>
                </a>
                <a href="<?= Security::e(Security::adminPath()) ?>/settings.php" class="adm-nav-item<?= $menu === 'settings' ? ' is-active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                    <span>Settings</span>
                </a>
                <a href="<?= Security::e(Security::adminPath()) ?>/activity.php" class="adm-nav-item<?= $menu === 'activity' ? ' is-active' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                    <span>Activity Log</span>
                </a>
            </nav>

            <div class="adm-sidebar-foot">
                <a href="/" target="_blank" rel="noopener" class="adm-nav-item adm-nav-subtle">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    <span>View Public Site</span>
                </a>

                <div class="adm-user-card">
                    <div class="adm-avatar" aria-hidden="true">
                        <?= Security::e(strtoupper(substr((string) ($admin['username'] ?? 'A'), 0, 1))) ?>
                    </div>
                    <div class="adm-user-meta">
                        <div class="adm-user-name"><?= Security::e((string) ($admin['username'] ?? 'Admin')) ?></div>
                        <div class="adm-user-email"><?= Security::e((string) ($admin['email'] ?? '')) ?></div>
                    </div>
                </div>

                <form method="post" action="<?= Security::e(Security::adminPath()) ?>/logout.php">
                    <?= $logoutCsrf ?>
                    <button type="submit" class="adm-btn adm-btn-ghost adm-btn-full">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        Sign Out
                    </button>
                </form>
            </div>
        </aside>

        <div class="adm-main">
            <header class="adm-topbar">
                <div class="adm-topbar-left">
                    <button type="button" class="adm-icon-btn adm-open-sidebar" id="adm-open-sidebar" aria-label="Open menu">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="7" x2="21" y2="7"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="17" x2="21" y2="17"/></svg>
                    </button>
                    <h1 class="adm-page-title"><?= Security::e($pageTitle ?? 'Dashboard') ?></h1>
                </div>
                <div class="adm-topbar-right">
                    <?php if (($settings['maintenance_mode'] ?? '0') === '1'): ?>
                        <a href="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=general" class="adm-pill adm-pill-warn">Maintenance ON</a>
                    <?php endif; ?>
                    <button type="button" class="adm-icon-btn" data-theme-toggle aria-label="Toggle theme" title="Toggle light/dark theme">
                        <svg class="rz-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                        <svg class="rz-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                    </button>
                </div>
            </header>

            <main class="adm-content">
                <?php if (!empty($flash) && is_array($flash) && $flash['message'] !== ''): ?>
                    <div class="adm-alert adm-alert-<?= Security::e($flash['type']) ?>" role="status">
                        <?= Security::e($flash['message']) ?>
                    </div>
                <?php endif; ?>

                <?= $content ?? '' ?>
            </main>
        </div>
    </div>

    <script src="/assets/js/theme.js?v=<?= $assetVer ?>" defer></script>
    <script src="/assets/js/charts.js?v=<?= $assetVer ?>" defer></script>
    <script src="/assets/js/admin.js?v=<?= $assetVer ?>" defer></script>
</body>
</html>
