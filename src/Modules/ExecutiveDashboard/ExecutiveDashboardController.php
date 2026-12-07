<?php

declare(strict_types=1);

namespace PII\Modules\ExecutiveDashboard;

use PII\Core\CMSDatabase;
use PII\Services\DashboardService;

require_once dirname(__DIR__, 2) . '/Helpers/layout.php';

/**
 * ExecutiveDashboardController — the metrics that used to sit on the
 * home page (gated by margin.view there). Access is now this module's
 * own exec_dashboard.view permission, assigned per group.
 */
class ExecutiveDashboardController
{
    public function index(): void
    {
        $shipments = null;
        $inventory = null;
        $cmsError  = null;

        if (CMSDatabase::isConfigured()) {
            try {
                $svc       = new DashboardService();
                $shipments = $svc->yesterdayShipments();
                $inventory = $svc->yesterdayInventory();
            } catch (\Throwable $e) {
                $cmsError = $e->getMessage();
            }
        } else {
            $cmsError = 'CMS database not configured.';
        }

        layout('exec_dashboard::index', [
            'pageTitle' => 'Executive Dashboard',
            'shipments' => $shipments,
            'inventory' => $inventory,
            'cmsError'  => $cmsError,
        ], 'exec_dashboard');
    }
}
