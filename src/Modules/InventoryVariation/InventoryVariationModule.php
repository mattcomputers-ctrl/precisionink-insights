<?php

declare(strict_types=1);

namespace PII\Modules\InventoryVariation;

use PII\Core\Module;
use PII\Core\Router;

/**
 * Inventory Variation (Matt, 2026-12-11) — compare per-item inventory
 * between two dates (e.g. before and after a physical inventory). Packs
 * roll up into their master item: one row per item, with quantity and
 * value at each date plus the change, sortable, Excel export.
 *
 * Each date is fetched from the CMS GetInventoryAtDate TVF once
 * (~45 seconds) and cached locally; comparisons are then instant.
 */
class InventoryVariationModule extends Module
{
    public function key(): string         { return 'inventory_variation'; }
    public function name(): string        { return 'Inventory Variation'; }
    public function basePath(): string    { return '/inventory-variation'; }
    public function icon(): string        { return '⚖'; }
    public function description(): string { return 'Per-item inventory change between two dates — packs rolled into their master item.'; }
    public function viewsPath(): ?string  { return __DIR__ . '/Views'; }
    public function permissionKey(): string { return 'inventory_variation.view'; }

    public function permissions(): array
    {
        return [
            'inventory_variation.view' => 'Compare inventory between two dates (quantities and values by item)',
        ];
    }

    public function syncJobs(): array
    {
        return [];   // on-demand CMS fetches, cached locally
    }

    public function registerRoutes(Router $router): void
    {
        $c = InventoryVariationController::class;
        $router->group('/inventory-variation', function (Router $r) use ($c) {
            $r->get('',        $c . '@index');
            $r->get('/export', $c . '@export');
        });
    }
}
