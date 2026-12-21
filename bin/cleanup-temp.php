#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use ReelZy\Helpers\Response;
use ReelZy\Services\RateLimiter;
use ReelZy\Services\TempFileManager;

$forceAll = in_array('--all', $argv, true);
$res = TempFileManager::cleanup($forceAll);
RateLimiter::cleanupStale();

fwrite(
    STDOUT,
    sprintf(
        "[%s] Deleted %d temp file(s), freed %s.\n",
        gmdate('Y-m-d H:i:s'),
        $res['deleted'],
        Response::formatBytes($res['bytes_freed'])
    )
);
