#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use ReelZy\Models\Admin;
use ReelZy\Models\AdminActivity;

$opts = getopt('', ['username:', 'email:', 'password:', 'password-stdin', 'help']);
if (isset($opts['help'])) {
    echo "ReelZy – Create Administrator Account\n\n";
    echo "Usage:\n";
    echo "  php bin/create-admin.php                                  (interactive)\n";
    echo "  php bin/create-admin.php --username=admin --email=a@b.com --password-stdin\n";
    exit(0);
}

$username = isset($opts['username']) && is_string($opts['username']) ? trim($opts['username']) : '';
$email = isset($opts['email']) && is_string($opts['email']) ? trim($opts['email']) : '';
$password = '';

if (isset($opts['password-stdin'])) {
    $password = rtrim((string) stream_get_contents(STDIN), "\r\n");
} elseif (isset($opts['password']) && is_string($opts['password'])) {
    $password = $opts['password'];
}

if ($username === '') {
    fwrite(STDOUT, "Admin username (3-50 chars): ");
    $username = trim((string) fgets(STDIN));
}
if ($email === '') {
    fwrite(STDOUT, "Admin email: ");
    $email = trim((string) fgets(STDIN));
}
if ($password === '') {
    fwrite(STDOUT, "Admin password (min 10 chars): ");
    if (function_exists('system') && DIRECTORY_SEPARATOR === '/') {
        @system('stty -echo 2>/dev/null');
        $password = rtrim((string) fgets(STDIN), "\r\n");
        @system('stty echo 2>/dev/null');
        fwrite(STDOUT, "\n");
    } else {
        $password = rtrim((string) fgets(STDIN), "\r\n");
    }
}

if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
    fwrite(STDERR, "Error: Username must be 3-50 characters (letters, numbers, ., _, -).\n");
    exit(1);
}
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Error: Invalid email address.\n");
    exit(1);
}
if (strlen($password) < 10) {
    fwrite(STDERR, "Error: Password must be at least 10 characters.\n");
    exit(1);
}

try {
    if (Admin::existsByUsernameOrEmail($username, $email)) {
        fwrite(STDERR, "Error: An administrator with that username or email already exists.\n");
        exit(1);
    }
    $id = Admin::create($username, $email, $password);
    AdminActivity::log($id, 'admin_created', 'Administrator account created via CLI bin/create-admin.php');
    fwrite(STDOUT, "Success: Administrator '{$username}' (ID #{$id}) created.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
    exit(1);
}
