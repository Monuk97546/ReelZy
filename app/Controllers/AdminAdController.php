<?php

declare(strict_types=1);

namespace ReelZy\Controllers;

use ReelZy\Helpers\AdRenderer;
use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;
use ReelZy\Helpers\View;
use ReelZy\Middleware\AdminAuthMiddleware;
use ReelZy\Middleware\CsrfMiddleware;
use ReelZy\Models\AdminActivity;
use ReelZy\Models\Advertisement;
use ReelZy\Models\Setting;

final class AdminAdController
{
    public function index(): void
    {
        $admin = AdminAuthMiddleware::requireAuth();
        /** @var array<string, string> $placements */
        $placements = $GLOBALS['reelzy_config']['ad_placements'];

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
            CsrfMiddleware::verifyForm('admin_ads', Security::adminUrl('advertisements.php'));
            $action = (string) ($_POST['action'] ?? '');

            if ($action === 'save_toggles') {
                $pairs = [
                    'ads_enabled'    => isset($_POST['ads_enabled']) ? '1' : '0',
                    'ads_show_label' => isset($_POST['ads_show_label']) ? '1' : '0',
                ];
                foreach (array_keys($placements) as $key) {
                    $pairs['ad_placement_' . $key] = isset($_POST['placement_' . $key]) ? '1' : '0';
                }
                Setting::setMany($pairs);
                AdminActivity::log((int) $admin['id'], 'ads_settings_updated', 'Updated global and placement advertisement toggles');
                Response::flash('success', 'Advertisement visibility settings updated.');
                Response::redirect(Security::adminUrl('advertisements.php'));
            }

            if ($action === 'create' || $action === 'update') {
                $name = trim((string) ($_POST['ad_name'] ?? ''));
                $placement = trim((string) ($_POST['placement'] ?? ''));
                $code = trim((string) ($_POST['ad_code'] ?? ''));
                $status = isset($_POST['status']) && $_POST['status'] === '1' ? 1 : 0;

                $back = ($action === 'update' && isset($_POST['id']) && (int) $_POST['id'] > 0)
                    ? Security::adminUrl('advertisements.php?edit=') . (int) $_POST['id']
                    : Security::adminUrl('advertisements.php');

                if ($name === '' || !isset($placements[$placement]) || $code === '') {
                    Response::flash('error', 'Please fill in the advertisement name, placement, and HTML/JS code.');
                    Response::redirect($back);
                }

                $check = AdRenderer::validate($code);
                if ($check['error'] !== null) {
                    Response::flash('error', $check['error']);
                    Response::redirect($back);
                }
                $code = $check['code'];
                $suffix = $check['warning'] !== null ? (' Note: ' . $check['warning']) : '';

                if ($action === 'create') {
                    $id = Advertisement::create($name, $placement, $code, $status);
                    AdminActivity::log((int) $admin['id'], 'ad_created', "Created ad #{$id} ({$name}) in {$placement}");
                    Response::flash('success', 'Advertisement created successfully.' . $suffix);
                } else {
                    $id = (int) ($_POST['id'] ?? 0);
                    $existing = Advertisement::find($id);
                    if ($existing === null) {
                        Response::flash('error', 'Advertisement not found.');
                        Response::redirect(Security::adminUrl('advertisements.php'));
                    }
                    Advertisement::update($id, $name, $placement, $code, $status);
                    AdminActivity::log((int) $admin['id'], 'ad_updated', "Updated ad #{$id} ({$name}) in {$placement}");
                    Response::flash('success', 'Advertisement updated successfully.' . $suffix);
                }
                Response::redirect(Security::adminUrl('advertisements.php'));
            }

            if ($action === 'toggle') {
                $id = (int) ($_POST['id'] ?? 0);
                $next = Advertisement::toggleStatus($id);
                if ($next !== null) {
                    AdminActivity::log((int) $admin['id'], 'ad_toggled', "Set ad #{$id} status to " . ($next === 1 ? 'enabled' : 'disabled'));
                    Response::flash('success', 'Advertisement status updated.');
                }
                Response::redirect(Security::adminUrl('advertisements.php'));
            }

            if ($action === 'delete') {
                $id = (int) ($_POST['id'] ?? 0);
                $existing = Advertisement::find($id);
                if ($existing !== null) {
                    Advertisement::delete($id);
                    AdminActivity::log((int) $admin['id'], 'ad_deleted', "Deleted ad #{$id} ({$existing['ad_name']})");
                    Response::flash('success', 'Advertisement deleted.');
                }
                Response::redirect(Security::adminUrl('advertisements.php'));
            }
        }

        $editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
        $editing = $editId > 0 ? Advertisement::find($editId) : null;

        View::render('admin/advertisements', [
            'admin'      => $admin,
            'settings'   => Setting::all(),
            'activeMenu' => 'advertisements',
            'pageTitle'  => 'Advertisements',
            'flash'      => Response::pullFlash(),
            'placements' => $placements,
            'ads'        => Advertisement::all(),
            'editing'    => $editing,
            'csrfField'  => Security::csrfField('admin_ads'),
        ], 'admin');
    }

    public function preview(): void
    {
        AdminAuthMiddleware::requireAuth();
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $ad = $id > 0 ? Advertisement::find($id) : null;

        // Isolate preview content inside sandboxed opaque origin (never shares admin session)
        header("Content-Security-Policy: sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox allow-forms;");
        header('Referrer-Policy: no-referrer-when-downgrade');
        header('Content-Type: text/html; charset=utf-8');

        if ($ad === null) {
            echo '<!doctype html><meta charset="utf-8"><body style="font-family:system-ui;padding:24px;color:#666">Advertisement not found.</body>';
            exit;
        }

        echo AdRenderer::buildIframeDocument((string) $ad['ad_code'], false);
        exit;
    }
}
