<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;

$siteName = 'ReelZy';
if (isset($settings['site_name']) && is_string($settings['site_name']) && trim($settings['site_name']) !== '') {
    $siteName = trim($settings['site_name']);
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Page Not Found – <?= Security::e($siteName) ?></title>
    <link rel="icon" href="/assets/images/favicon.svg">
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#09090f;color:#f8fafc}
        .card{max-width:460px;width:100%;text-align:center;padding:40px 28px;border-radius:20px;background:#12121d;border:1px solid rgba(255,255,255,.08);box-shadow:0 24px 60px rgba(0,0,0,.45)}
        .code{display:inline-block;font-size:13px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:#f472b6;background:rgba(236,72,153,.12);padding:6px 14px;border-radius:999px;margin-bottom:16px}
        h1{margin:0 0 10px;font-size:28px;line-height:1.2}
        p{margin:0 0 26px;color:#94a3b8;line-height:1.6;font-size:15px}
        .actions{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}
        a{display:inline-flex;align-items:center;justify-content:center;padding:11px 20px;border-radius:12px;font-size:14px;font-weight:600;text-decoration:none;transition:opacity .15s ease}
        a:hover{opacity:.9}
        .primary{background:linear-gradient(135deg,#7c3aed,#ec4899);color:#fff}
        .secondary{background:rgba(255,255,255,.06);color:#e2e8f0;border:1px solid rgba(255,255,255,.1)}
    </style>
</head>
<body>
    <main class="card">
        <span class="code">Error 404</span>
        <h1>Page not found</h1>
        <p>The page you requested does not exist or may have been moved.</p>
        <div class="actions">
            <a href="/" class="primary">Go to Home</a>
            <a href="/reel-audio" class="secondary">Reel Audio</a>
        </div>
    </main>
</body>
</html>
