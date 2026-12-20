#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use ReelZy\Config\Database;
use ReelZy\Helpers\SystemCheck;

echo "ReelZy Hosting Compatibility Check\n";
echo str_repeat('=', 56) . "\n";

$failed = false;
foreach (SystemCheck::fullReport() as $c) {
    $tag = match ($c['status']) {
        'ok'   => '[OK]  ',
        'warn' => '[WARN]',
        default => '[FAIL]',
    };
    if ($c['required'] && $c['status'] === 'fail') {
        $failed = true;
    }
    echo sprintf("%s %-32s %s\n", $tag, $c['label'], $c['detail']);
}

try {
    Database::connection();
    $ver = Database::serverVersion();
    echo sprintf("[OK]   %-32s Connected (%s)\n", 'Database Connection', $ver);
} catch (Throwable $e) {
    echo sprintf("[WARN] %-32s %s\n", 'Database Connection', $e->getMessage());
}

echo str_repeat('=', 56) . "\n";
echo $failed ? "One or more REQUIRED checks failed.\n" : "All required checks passed.\n";
exit($failed ? 1 : 0);
