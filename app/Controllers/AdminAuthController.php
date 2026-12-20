<?php

declare(strict_types=1);

namespace ReelZy\Controllers;

use ReelZy\Helpers\Env;
use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;
use ReelZy\Helpers\SystemCheck;
use ReelZy\Helpers\View;
use ReelZy\Middleware\AdminAuthMiddleware;
use ReelZy\Models\Admin;
use ReelZy\Models\AdminActivity;
use ReelZy\Models\Setting;
use ReelZy\Services\RateLimiter;

final class AdminAuthController
{
    public function login(): void
    {
        Security::sendSecurityHeaders(true);
        Security::startSession(true);

        if (Admin::count() === 0) {
            Response::redirect(Security::adminUrl('setup.php'));
        }
        if (AdminAuthMiddleware::isLoggedIn()) {
            Response::redirect(Security::adminUrl('index.php'));
        }

        $error = '';
        $identifier = '';
        $cookieMissing = false;
        $maxAttempts = max(3, Env::int('ADMIN_LOGIN_MAX_ATTEMPTS', 5));
        $lockMinutes = max(1, Env::int('ADMIN_LOGIN_LOCKOUT_MINUTES', 15));
        $lockSeconds = $lockMinutes * 60;

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
            $identifier = trim((string) ($_POST['identifier'] ?? ''));
            $csrfToken = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : null;

            if (!Security::verifyCsrf($csrfToken, 'admin_login')) {
                http_response_code(400);
                $cookieMissing = !isset($_COOKIE[session_name()]);
                $error = $cookieMissing
                    ? 'Your browser did not send a session cookie. If you are viewing inside an embedded preview with third-party cookies blocked, open the admin panel in a new tab and sign in there.'
                    : 'Security verification failed (invalid or expired CSRF token). Please try again.';
            } else {
                $password = (string) ($_POST['password'] ?? '');

                $ipKey = Security::ipHash('admin-login-ip');
                $idKey = Security::hashIdentifier(strtolower($identifier) . '|' . Security::clientIp(), 'admin-login-id');

                $ipCheck = RateLimiter::check('admin_login', $ipKey, $maxAttempts * 2, $lockSeconds);
                $idCheck = RateLimiter::check('admin_login', $idKey, $maxAttempts, $lockSeconds);

                if (!$ipCheck['allowed'] || !$idCheck['allowed']) {
                    $wait = max($ipCheck['retry_after'], $idCheck['retry_after']);
                    $mins = (int) ceil($wait / 60);
                    $error = "Too many failed login attempts. Please try again in {$mins} minute(s).";
                } elseif ($identifier === '' || $password === '') {
                    $error = 'Please enter both your username/email and password.';
                } else {
                    $admin = Admin::findByLogin($identifier);
                    if ($admin !== null && Admin::verifyPassword($admin, $password)) {
                        RateLimiter::clear('admin_login', $idKey);
                        AdminAuthMiddleware::login($admin);
                        AdminActivity::log((int) $admin['id'], 'login_success', 'Signed in to admin panel');
                        Response::redirect(Security::adminUrl('index.php'));
                    }

                    // Record failed attempt & use constant-time fallback delay to discourage enumeration
                    if ($admin === null) {
                        password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
                    }
                    RateLimiter::hit('admin_login', $ipKey, $maxAttempts * 2, $lockSeconds);
                    $after = RateLimiter::hit('admin_login', $idKey, $maxAttempts, $lockSeconds);

                    AdminActivity::log(
                        $admin !== null ? (int) $admin['id'] : null,
                        'login_failed',
                        'Failed login attempt for identifier: ' . substr($identifier, 0, 80)
                    );

                    $error = ($after['allowed'] && $after['remaining'] > 0)
                        ? 'Invalid username/email or password.'
                        : "Too many failed login attempts. Account sign-in is locked for {$lockMinutes} minutes.";
                }
            }
        }

        View::render('admin/login', [
            'settings'      => Setting::all(),
            'error'         => $error,
            'cookieMissing' => $cookieMissing,
            'flash'         => Response::pullFlash(),
            'identifier'    => $identifier,
            'csrfField'     => Security::csrfField('admin_login'),
        ]);
    }

    public function setup(): void
    {
        Security::sendSecurityHeaders(true);
        Security::startSession(true);

        // Permanently locked once the first administrator account exists
        if (Admin::count() > 0) {
            Response::flash('info', 'An administrator account already exists. Please sign in.');
            Response::redirect(Security::adminUrl('login.php'));
        }

        $requiredToken = trim(Env::get('ADMIN_SETUP_TOKEN', ''));
        $checks = SystemCheck::fullReport(Setting::get('ffmpeg_path', ''), Setting::get('ytdlp_path', ''));
        $hasBlockingFail = false;
        foreach ($checks as $c) {
            if ($c['required'] && $c['status'] === 'fail') {
                $hasBlockingFail = true;
            }
        }

        $error = '';
        $username = '';
        $email = '';
        $cookieMissing = false;

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $csrfToken = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : null;

            if (!Security::verifyCsrf($csrfToken, 'admin_setup')) {
                http_response_code(400);
                $cookieMissing = !isset($_COOKIE[session_name()]);
                $error = $cookieMissing
                    ? 'Your browser did not send a session cookie. If you are viewing inside an embedded preview with third-party cookies blocked, open the setup page in a new tab and try again.'
                    : 'Security verification failed (invalid or expired CSRF token). Please try again.';
            } else {
                $password = (string) ($_POST['password'] ?? '');
                $confirm = (string) ($_POST['password_confirm'] ?? '');
                $token = trim((string) ($_POST['setup_token'] ?? ''));

                if ($requiredToken !== '' && !hash_equals($requiredToken, $token)) {
                    $error = 'Invalid ADMIN_SETUP_TOKEN. Check your config/env.php file.';
                } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
                    $error = 'Username must be 3–50 characters and contain only letters, numbers, dots, underscores, or hyphens.';
                } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $error = 'Please enter a valid administrator email address.';
                } elseif (strlen($password) < 10) {
                    $error = 'Password must be at least 10 characters long.';
                } elseif (!hash_equals($password, $confirm)) {
                    $error = 'Password confirmation does not match.';
                } elseif (Admin::count() > 0) {
                    Response::redirect(Security::adminUrl('login.php'));
                } else {
                    try {
                        $id = Admin::create($username, $email, $password);
                    } catch (\PDOException $e) {
                        if ((string) $e->getCode() === '23000') {
                            Response::flash('info', 'An administrator account already exists. Please sign in.');
                            Response::redirect(Security::adminUrl('login.php'));
                        }
                        throw $e;
                    }
                    AdminActivity::log($id, 'admin_created', 'Initial administrator account created via setup screen');
                    $admin = Admin::findById($id);
                    if ($admin !== null) {
                        AdminAuthMiddleware::login($admin);
                        Response::flash('success', 'Welcome to ReelZy! Your administrator account has been created and the setup route is now permanently locked.');
                        Response::redirect(Security::adminUrl('index.php'));
                    }
                    Response::redirect(Security::adminUrl('login.php'));
                }
            }
        }

        View::render('admin/setup', [
            'settings'        => Setting::all(),
            'checks'          => $checks,
            'hasBlockingFail' => $hasBlockingFail,
            'requiresToken'   => $requiredToken !== '',
            'error'           => $error,
            'cookieMissing'   => $cookieMissing,
            'flash'           => Response::pullFlash(),
            'username'        => $username,
            'email'           => $email,
            'csrfField'       => Security::csrfField('admin_setup'),
        ]);
    }

    public function logout(): void
    {
        Security::sendSecurityHeaders(true);
        Security::startSession(true);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
            $token = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : null;
            if (Security::verifyCsrf($token, 'admin_logout')) {
                $adminId = isset($_SESSION['admin_id']) && is_int($_SESSION['admin_id']) ? $_SESSION['admin_id'] : null;
                if ($adminId !== null) {
                    AdminActivity::log($adminId, 'logout', 'Signed out of admin panel');
                }
                AdminAuthMiddleware::destroySession();
                Response::flash('success', 'You have been signed out securely.');
                Response::redirect(Security::adminUrl('login.php'));
            }
        }

        Response::redirect(Security::adminUrl('index.php'));
    }
}
