<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use ReelZy\Helpers\Security;

header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$base = rtrim(Security::baseUrl(), '/');

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Disallow: /admin\n";
echo "Disallow: /admin/\n";
echo "Disallow: /api/\n";
echo "Disallow: /media\n";
echo "Disallow: /media.php\n";
echo "Disallow: /storage/\n";
echo "Disallow: /config/\n";
echo "Disallow: /app/\n\n";
echo "Sitemap: {$base}/sitemap.xml\n";
