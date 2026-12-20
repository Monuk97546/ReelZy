<?php

declare(strict_types=1);

namespace ReelZy\Middleware;

use ReelZy\Helpers\Response;
use ReelZy\Helpers\View;
use ReelZy\Models\Setting;

final class MaintenanceMiddleware
{
    public static function handle(bool $asJson = false): void
    {
        if (!Setting::boolSafe('maintenance_mode', false)) {
            return;
        }

        if (!headers_sent()) {
            http_response_code(503);
            header('Retry-After: 1800');
            header('X-Robots-Tag: noindex, nofollow');
        }

        if ($asJson) {
            Response::json([
                'ok'    => false,
                'code'  => 'MAINTENANCE',
                'error' => Setting::getSafe('maintenance_message', 'ReelZy is currently under maintenance. Please check back shortly.'),
            ], 503);
        }

        View::render('public/maintenance', [
            'settings' => Setting::allSafe(),
        ]);
        exit;
    }
}
