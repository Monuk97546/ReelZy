<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;
use ReelZy\Helpers\View;

$siteName = $settings['site_name'] ?? 'ReelZy';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Admin Sign In – <?= Security::e($siteName) ?></title>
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
    <link rel="stylesheet" href="/assets/css/admin.css?v=1.0.3">
</head>
<body class="adm-auth-body">
    <div class="adm-auth-glow" aria-hidden="true"></div>
    <main class="adm-auth-card">
        <div class="adm-auth-brand">
            <?= View::capture('partials/logo', ['settings' => $settings, 'logoSize' => 42]) ?>
            <span class="adm-badge-role">Admin</span>
        </div>

        <h1>Sign in to <?= Security::e($siteName) ?></h1>
        <p class="adm-auth-sub">Restricted administrator panel. Public visitors do not need an account.</p>

        <?php if (!empty($flash) && $flash['message'] !== ''): ?>
            <div class="adm-alert adm-alert-<?= Security::e($flash['type']) ?>"><?= Security::e($flash['message']) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="adm-alert adm-alert-error" role="alert">
                <?= Security::e($error) ?>
                <?php if (!empty($cookieMissing)): ?>
                    <div class="adm-alert-action">
                        <a href="<?= Security::e(Security::adminPath()) ?>/login.php" target="_blank" rel="noopener">Open Sign In in New Tab &nearr;</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= Security::e(Security::adminPath()) ?>/login.php" class="adm-form" autocomplete="on">
            <?= $csrfField ?>

            <div class="adm-field">
                <label for="identifier">Username or Email</label>
                <input
                    type="text"
                    id="identifier"
                    name="identifier"
                    value="<?= Security::e($identifier) ?>"
                    required
                    data-autofocus
                    autocomplete="username"
                    placeholder="Enter username or email"
                >
            </div>

            <div class="adm-field">
                <label for="password">Password</label>
                <div class="adm-pass-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                        autocomplete="current-password"
                        placeholder="Enter password"
                    >
                    <button type="button" class="adm-pass-toggle" data-toggle-password="#password" aria-label="Show password">Show</button>
                </div>
            </div>

            <button type="submit" class="adm-btn adm-btn-primary adm-btn-full">Sign In</button>
        </form>

        <div class="adm-auth-foot">
            <a href="/">&larr; Back to <?= Security::e($siteName) ?></a>
            <a href="<?= Security::e(Security::adminPath()) ?>/login.php" target="_blank" rel="noopener" data-iframe-only hidden>Open in new tab &nearr;</a>
        </div>
    </main>
    <script src="/assets/js/admin.js?v=1.0.3" defer></script>
</body>
</html>
