<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;
use ReelZy\Helpers\View;

$siteName = $settings['site_name'] ?? 'ReelZy';
$tagline = $settings['site_tagline'] ?? 'Download Reels. Save Your Vibes.';
$customFavicon = trim((string) ($settings['site_favicon'] ?? ''));
$faviconHref = ($customFavicon !== '' && str_starts_with($customFavicon, '/uploads/'))
    ? $customFavicon
    : '/assets/images/favicon.svg';
$ogImage = rtrim((string) ($baseUrl ?? ''), '/') . '/assets/images/og-cover.jpg';
$assetVer = '1.0.6';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Security::e($pageTitle ?? $siteName) ?></title>
    <meta name="description" content="<?= Security::e($metaDesc ?? '') ?>">
    <?php if (trim((string) ($metaKeywords ?? '')) !== ''): ?>
        <meta name="keywords" content="<?= Security::e((string) $metaKeywords) ?>">
    <?php endif; ?>
    <meta name="robots" content="<?= Security::e((string) ($metaRobots ?? 'index, follow')) ?>">
    <link rel="canonical" href="<?= Security::e($canonicalUrl ?? '') ?>">
    <link rel="icon" href="<?= Security::e($faviconHref) ?>">
    <meta name="theme-color" content="#7C3AED">

    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:locale" content="en_US">
    <meta property="og:site_name" content="<?= Security::e($siteName) ?>">
    <meta property="og:title" content="<?= Security::e($pageTitle ?? $siteName) ?>">
    <meta property="og:description" content="<?= Security::e($metaDesc ?? '') ?>">
    <meta property="og:url" content="<?= Security::e($canonicalUrl ?? '') ?>">
    <meta property="og:image" content="<?= Security::e($ogImage) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="<?= Security::e($pageTitle ?? $siteName) ?>">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= Security::e($pageTitle ?? $siteName) ?>">
    <meta name="twitter:description" content="<?= Security::e($metaDesc ?? '') ?>">
    <meta name="twitter:image" content="<?= Security::e($ogImage) ?>">
    <meta name="twitter:image:alt" content="<?= Security::e($pageTitle ?? $siteName) ?>">

    <?php if (!empty($csrfToken)): ?>
        <meta name="csrf-token" content="<?= Security::e((string) $csrfToken) ?>">
    <?php endif; ?>

    <!-- Instant zero-FOUC theme bootstrap -->
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('reelzy_theme');
                if (saved === 'dark' || saved === 'light') {
                    document.documentElement.setAttribute('data-theme', saved);
                } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.setAttribute('data-theme', 'dark');
                }
            } catch (e) {}
        })();
    </script>

    <!-- Fonts (graceful system fallback if offline) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="/assets/css/app.css?v=<?= $assetVer ?>">

    <?php if (!empty($schemaJson)): ?>
        <script type="application/ld+json"><?= $schemaJson ?></script>
    <?php endif; ?>
</head>
<body>
    <a class="rz-skip-link" href="#main-content">Skip to content</a>

    <header class="rz-header">
        <div class="rz-container rz-header-inner">
            <a href="/" class="rz-brand-link" aria-label="<?= Security::e($siteName) ?> home">
                <?= View::capture('partials/logo', ['settings' => $settings, 'logoSize' => 36]) ?>
            </a>

            <nav class="rz-nav" aria-label="Primary navigation">
                <a href="/" class="rz-nav-link<?= ($activeNav ?? '') === 'home' ? ' is-active' : '' ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><polygon points="10 8 16 12 10 16 10 8"/></svg>
                    <span>Home</span>
                </a>
                <a href="/reel-audio" class="rz-nav-link<?= ($activeNav ?? '') === 'audio' ? ' is-active' : '' ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                    <span>Reel Audio</span>
                </a>
            </nav>

            <div class="rz-header-actions">
                <button type="button" class="rz-theme-toggle" data-theme-toggle aria-label="Switch color theme" title="Toggle light/dark theme">
                    <svg class="rz-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                    <svg class="rz-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>
                <button type="button" class="rz-mobile-toggle" data-mobile-nav-toggle aria-label="Open menu" aria-expanded="false" aria-controls="mobile-nav">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="3" y1="7" x2="21" y2="7"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="17" x2="21" y2="17"/></svg>
                </button>
            </div>
        </div>
        <div class="rz-mobile-nav" id="mobile-nav" hidden>
            <div class="rz-container rz-mobile-nav-inner">
                <a href="/" class="rz-mobile-link<?= ($activeNav ?? '') === 'home' ? ' is-active' : '' ?>">Home — Reels Downloader</a>
                <a href="/reel-audio" class="rz-mobile-link<?= ($activeNav ?? '') === 'audio' ? ' is-active' : '' ?>">Reel Audio — MP3 Downloader</a>
            </div>
        </div>
    </header>

    <main id="main-content">
        <?= $content ?? '' ?>
    </main>

    <?= View::capture('partials/ad_slot', ['slotKey' => 'footer']) ?>

    <footer class="rz-footer">
        <div class="rz-container">
            <div class="rz-footer-top">
                <div class="rz-footer-brand">
                    <a href="/" class="rz-brand-link">
                        <?= View::capture('partials/logo', ['settings' => $settings, 'logoSize' => 32]) ?>
                    </a>
                    <p class="rz-footer-tagline"><?= Security::e($tagline) ?></p>
                </div>

                <nav class="rz-footer-links" aria-label="Footer navigation">
                    <a href="/about">About</a>
                    <a href="/privacy-policy">Privacy Policy</a>
                    <a href="/terms-of-service">Terms of Service</a>
                    <a href="/disclaimer">Disclaimer</a>
                    <a href="/contact">Contact</a>
                </nav>
            </div>

            <div class="rz-footer-bottom">
                <p><?= Security::e($siteName) ?> is an independent utility and is not affiliated with, endorsed by, or sponsored by Instagram or Meta Platforms, Inc. Only download public content you own or have permission to save.</p>
                <p class="rz-copyright">&copy; <?= date('Y') ?> <?= Security::e($siteName) ?>. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script src="/assets/js/theme.js?v=<?= $assetVer ?>" defer></script>
    <script src="/assets/js/app.js?v=<?= $assetVer ?>" defer></script>
</body>
</html>
