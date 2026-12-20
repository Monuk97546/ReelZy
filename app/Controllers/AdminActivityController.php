<?php

declare(strict_types=1);

namespace ReelZy\Controllers;

use ReelZy\Helpers\Response;
use ReelZy\Helpers\View;
use ReelZy\Middleware\AdminAuthMiddleware;
use ReelZy\Models\AdminActivity;
use ReelZy\Models\Setting;

final class AdminActivityController
{
    public function index(): void
    {
        $admin = AdminAuthMiddleware::requireAuth();
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $actionFilter = isset($_GET['action']) && is_string($_GET['action']) ? trim($_GET['action']) : '';
        $search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';

        $result = AdminActivity::paginate($page, 25, $actionFilter, $search);
        $actions = AdminActivity::distinctActions();

        View::render('admin/activity', [
            'admin'        => $admin,
            'settings'     => Setting::all(),
            'activeMenu'   => 'activity',
            'pageTitle'    => 'Activity Log',
            'flash'        => Response::pullFlash(),
            'rows'         => $result['rows'],
            'total'        => $result['total'],
            'page'         => $result['page'],
            'pages'        => $result['pages'],
            'actions'      => $actions,
            'actionFilter' => $actionFilter,
            'search'       => $search,
        ], 'admin');
    }
}
