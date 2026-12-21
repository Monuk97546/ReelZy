<?php

declare(strict_types=1);

namespace ReelZy\Middleware;

use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;

final class CsrfMiddleware
{
    public static function verifyForm(string $scope = 'admin', string $redirectOnFail = ''): void
    {
        if ($redirectOnFail === '') {
            $redirectOnFail = Security::adminUrl('index.php');
        }
        $token = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : null;
        if (!Security::verifyCsrf($token, $scope)) {
            $msg = !isset($_COOKIE[session_name()])
                ? 'Your browser did not send a session cookie. Please enable cookies (or open the admin panel in a new browser tab if viewing inside a preview) and try again.'
                : 'Security verification failed (invalid or expired CSRF token). Please try again.';
            Response::flash('error', $msg);
            Response::redirect($redirectOnFail);
        }
    }

    public static function verifyApi(string $scope = 'public_api'): void
    {
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        $token = is_string($headerToken) && $headerToken !== '' ? $headerToken : null;
        if ($token === null && isset($_POST['_csrf']) && is_string($_POST['_csrf'])) {
            $token = $_POST['_csrf'];
        }
        if (!Security::verifyCsrf($token, $scope)) {
            $msg = !isset($_COOKIE[session_name()])
                ? 'Your browser did not send a session cookie. Please enable cookies or open this page in a new tab and try again.'
                : 'Your session security token expired. Please refresh the page and try again.';
            Response::json([
                'ok'    => false,
                'code'  => 'CSRF_INVALID',
                'error' => $msg,
            ], 403);
        }
    }
}
