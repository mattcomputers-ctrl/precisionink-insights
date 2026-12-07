<?php

declare(strict_types=1);

namespace PII\Controllers;

use PII\Services\PermissionService;

require_once dirname(__DIR__) . '/Helpers/layout.php';

/**
 * Home is a plain tool launcher. The yesterday summary and the
 * inventory-by-GL-group table moved to the Executive Dashboard module
 * (exec_dashboard.view) so access is assignable per group
 * (Matt, 2026-12-07).
 */
class DashboardController
{
    public function index(): void
    {
        $userId     = (int) current_user_id();
        $accessible = PermissionService::visibleModules($userId);

        layout('dashboard/index', [
            'pageTitle' => 'Home',
            'modules'   => $accessible,
        ]);
    }
}
