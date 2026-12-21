<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;
use ReelZy\Helpers\View;

$siteName = $settings['site_name'] ?? 'ReelZy';
$message = $settings['maintenance_message'] ?? 'We are currently performing scheduled maintenance. Please check back shortly.';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Maintenance – <?= Security::e($siteName) ?></title>
    <link rel="icon" href="/assets/images/favicon.svg">
    <link rel="stylesheet" href="/assets/css/app.css?v=1.0.5">
</head>
<body class="rz-maintenance-body">
    <main class="rz-maintenance-card">
        <div class="rz-maintenance-logo">
            <?= View::capture('partials/logo', ['settings' => $settings, 'logoSize' => 44]) ?>
        </div>
        <span class="rz-eyebrow">Scheduled Maintenance</span>
        <h1>We'll be right back</h1>
        <p><?= Security::e($message) ?></p>
    </main>
</body>
</html>
