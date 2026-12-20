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
    <title>Initial Admin Setup – <?= Security::e($siteName) ?></title>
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
    <main class="adm-auth-card adm-auth-card-wide">
        <div class="adm-auth-brand">
            <?= View::capture('partials/logo', ['settings' => $settings, 'logoSize' => 40]) ?>
            <span class="adm-badge-role">Setup</span>
        </div>

        <h1>Create your first administrator</h1>
        <p class="adm-auth-sub">No default credentials are hardcoded in <?= Security::e($siteName) ?>. Once you create this account, this setup page is permanently locked. You can also use <code>php bin/create-admin.php</code> from the CLI.</p>

        <?php if (!empty($flash) && is_array($flash) && ($flash['message'] ?? '') !== ''): ?>
            <div class="adm-alert adm-alert-<?= Security::e($flash['type']) ?>" role="status"><?= Security::e($flash['message']) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="adm-alert adm-alert-error" role="alert">
                <?= Security::e($error) ?>
                <?php if (!empty($cookieMissing)): ?>
                    <div class="adm-alert-action">
                        <a href="<?= Security::e(Security::adminPath()) ?>/setup.php" target="_blank" rel="noopener">Open Setup in New Tab &nearr;</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="adm-setup-grid">
            <form method="post" action="<?= Security::e(Security::adminPath()) ?>/setup.php" class="adm-form">
                <?= $csrfField ?>

                <?php if ($requiresToken): ?>
                    <div class="adm-field">
                        <label for="setup_token">Setup Token (<code>ADMIN_SETUP_TOKEN</code>)</label>
                        <input type="password" id="setup_token" name="setup_token" required placeholder="From config/env.php">
                    </div>
                <?php endif; ?>

                <div class="adm-field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" value="<?= Security::e($username) ?>" required minlength="3" maxlength="50" pattern="[A-Za-z0-9_.\-]+" placeholder="e.g. reelzy_owner">
                </div>

                <div class="adm-field">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" value="<?= Security::e($email) ?>" required placeholder="you@example.com">
                </div>

                <div class="adm-field">
                    <label for="password">Password (min 10 characters)</label>
                    <div class="adm-pass-wrap">
                        <input type="password" id="password" name="password" required minlength="10" autocomplete="new-password" placeholder="Use a strong unique password">
                        <button type="button" class="adm-pass-toggle" data-toggle-password="#password" aria-label="Show password">Show</button>
                    </div>
                </div>

                <div class="adm-field">
                    <label for="password_confirm">Confirm Password</label>
                    <div class="adm-pass-wrap">
                        <input type="password" id="password_confirm" name="password_confirm" required minlength="10" autocomplete="new-password" placeholder="Repeat password">
                        <button type="button" class="adm-pass-toggle" data-toggle-password="#password_confirm" aria-label="Show password confirmation">Show</button>
                    </div>
                </div>

                <button type="submit" class="adm-btn adm-btn-primary adm-btn-full" <?= $hasBlockingFail ? 'disabled' : '' ?>>
                    Create Administrator Account
                </button>
            </form>

            <div class="adm-checklist">
                <h2>Hosting Compatibility</h2>
                <ul>
                    <?php foreach ($checks as $c): ?>
                        <li class="adm-check-<?= Security::e($c['status']) ?>">
                            <span class="adm-check-dot" aria-hidden="true"></span>
                            <div>
                                <strong><?= Security::e($c['label']) ?></strong>
                                <span><?= Security::e($c['detail']) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="adm-auth-foot">
            <a href="/">&larr; Back to <?= Security::e($siteName) ?></a>
            <a href="<?= Security::e(Security::adminPath()) ?>/setup.php" target="_blank" rel="noopener" data-iframe-only hidden>Open in new tab &nearr;</a>
        </div>
    </main>
    <script src="/assets/js/admin.js?v=1.0.3" defer></script>
</body>
</html>
