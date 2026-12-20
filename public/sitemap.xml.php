<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use ReelZy\Helpers\Security;

header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$base = rtrim(Security::baseUrl(), '/');
$lastmod = gmdate('Y-m-d');

$urls = [
    ['loc' => $base . '/',                 'changefreq' => 'weekly',  'priority' => '1.0'],
    ['loc' => $base . '/reel-audio',       'changefreq' => 'weekly',  'priority' => '0.9'],
    ['loc' => $base . '/about',            'changefreq' => 'monthly', 'priority' => '0.4'],
    ['loc' => $base . '/privacy-policy',   'changefreq' => 'monthly', 'priority' => '0.3'],
    ['loc' => $base . '/terms-of-service', 'changefreq' => 'monthly', 'priority' => '0.3'],
    ['loc' => $base . '/disclaimer',       'changefreq' => 'monthly', 'priority' => '0.3'],
    ['loc' => $base . '/contact',          'changefreq' => 'monthly', 'priority' => '0.4'],
];

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . Security::e($u['loc']) . "</loc>\n";
    echo '    <lastmod>' . $lastmod . "</lastmod>\n";
    echo '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
    echo '    <priority>' . $u['priority'] . "</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
