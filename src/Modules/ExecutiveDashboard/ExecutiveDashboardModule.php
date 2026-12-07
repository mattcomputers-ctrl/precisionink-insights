<?php

declare(strict_types=1);

namespace PII\Modules\ExecutiveDashboard;

use PII\Core\Module;
use PII\Core\Router;

/**
 * Executive Dashboard (Matt, 2026-12-07) — the yesterday summary
 * (revenue, packed cost %, inventory total vs 30-day averages) and the
 * inventory-by-GL-group table, moved OFF the home page onto their own
 * permission-gated page so access is assignable per group like any
 * other module.
 */
class ExecutiveDashboardModule extends Module
{
    public function key(): string         { return 'exec_dashboard'; }
    public function name(): string        { return 'Executive Dashboard'; }
    public function basePath(): string    { return '/executive'; }
    public function icon(): string        { return '📊'; }
    public function description(): string { return "Yesterday's revenue, cost % and inventory value — with 30-day averages and the GL-group breakdown."; }
    public function viewsPath(): ?string  { return __DIR__ . '/Views'; }
    public function permissionKey(): string { return 'exec_dashboard.view'; }

    public function permissions(): array
    {
        return [
            'exec_dashboard.view' => "See the Executive Dashboard (yesterday's revenue/cost/margin and inventory by GL group)",
        ];
    }

    public function syncJobs(): array
    {
        return [];   // live CMS + nightly snapshots
    }

    public function registerRoutes(Router $router): void
    {
        $c = ExecutiveDashboardController::class;
        $router->group('/executive', function (Router $r) use ($c) {
            $r->get('', $c . '@index');
        });
    }
}
