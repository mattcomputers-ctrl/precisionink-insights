<?php

declare(strict_types=1);

namespace PII\Modules\InventoryVariation;

use PII\Core\CMSDatabase;
use PII\Core\CMSUnavailableException;
use PII\Core\Database;
use PII\Modules\OrderReadiness\ListExporter;

require_once dirname(__DIR__, 2) . '/Helpers/layout.php';

/**
 * InventoryVariationController — before/after inventory by master item.
 *
 * A requested date missing from the local cache is fetched from the CMS
 * GetInventoryAtDate TVF (slow, ~45 s) and stored per item with its
 * roll-up key; the comparison itself always runs on the local cache.
 */
class InventoryVariationController
{
    public function index(): void
    {
        [$base, $comp] = $this->dates();
        $q = trim((string) ($_GET['q'] ?? ''));
        $changedOnly = ($_GET['all'] ?? '') !== '1';
        $countsOnly = ($_GET['counts'] ?? '') === '1';
        $error = null;
        $rows = [];
        $fetched = [];

        if ($base !== null && $comp !== null) {
            try {
                foreach ([$base, $comp] as $d) {
                    if ($this->ensureSnapshot($d)) {
                        $fetched[] = $d;
                    }
                }
                $rows = $this->compare($base, $comp, $q, $changedOnly, $countsOnly);
            } catch (CMSUnavailableException $e) {
                $error = $e->friendlyMessage();
            } catch (\Throwable $e) {
                $error = 'CMS query failed: ' . $e->getMessage();
            }
        }

        layout('inventory_variation::index', [
            'pageTitle'   => 'Inventory Variation',
            'base'        => $base,
            'comp'        => $comp,
            'q'           => $q,
            'changedOnly' => $changedOnly,
            'countsOnly'  => $countsOnly,
            'rows'        => $rows,
            'fetched'     => $fetched,
            'cached'      => $this->cachedDates(),
            'error'       => $error,
        ], 'inventory_variation');
    }

    public function export(): void
    {
        require_permission('export');
        [$base, $comp] = $this->dates();
        if ($base === null || $comp === null) {
            $_SESSION['_flash']['error'] = 'Pick both dates first.';
            back();
        }
        $countsOnly = ($_GET['counts'] ?? '') === '1';
        try {
            $this->ensureSnapshot($base);
            $this->ensureSnapshot($comp);
            $rows = $this->compare($base, $comp, trim((string) ($_GET['q'] ?? '')), ($_GET['all'] ?? '') !== '1', $countsOnly);
        } catch (\Throwable $e) {
            $_SESSION['_flash']['error'] = $e instanceof CMSUnavailableException
                ? $e->friendlyMessage() : 'CMS query failed: ' . $e->getMessage();
            back();
        }

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                $r['master'], $r['description'], $r['unit'], $r['gl_group'], $r['packs'],
                $r['base_qty'], round($r['base_value'], 2),
                $r['comp_qty'], round($r['comp_value'], 2),
                $r['dqty'], round($r['dvalue'], 2),
            ];
        }
        Database::getInstance()->insert('audit_log', [
            'user_id' => current_user_id(), 'entity_type' => 'inventory_variation',
            'entity_id' => null, 'action' => 'export',
            'details' => json_encode(['base' => $base, 'comp' => $comp, 'rows' => count($out)]),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
        $deltaLabel = $countsOnly ? ' (count adjustments only)' : '';
        ListExporter::stream('Inventory variation ' . $base . ' vs ' . $comp . $deltaLabel,
            ['Item', 'Description', 'Unit', 'GL group', 'Rolled-up items',
             'Qty ' . $base, 'Value ' . $base, 'Qty ' . $comp, 'Value ' . $comp,
             'Qty change' . $deltaLabel, 'Value change' . $deltaLabel],
            $out, ($_GET['format'] ?? 'xlsx') === 'csv' ? 'csv' : 'xlsx');
    }

    /** @return array{0:?string,1:?string} validated [base, compare] dates */
    private function dates(): array
    {
        $pick = function (string $key): ?string {
            $v = trim((string) ($_GET[$key] ?? ''));
            if ($v === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || strtotime($v) === false) {
                return null;
            }
            return $v;
        };
        return [$pick('base'), $pick('comp')];
    }

    /** @return list<array{date:string,items:int}> dates already in the cache */
    private function cachedDates(): array
    {
        return array_map(
            fn($r) => ['date' => (string) $r['snapshot_date'], 'items' => (int) $r['n']],
            Database::getInstance()->fetchAll(
                "SELECT snapshot_date, COUNT(*) AS n FROM inv_var_snapshots
                 GROUP BY snapshot_date ORDER BY snapshot_date DESC LIMIT 40")
        );
    }

    /**
     * Fetch one date from CMS into the local cache if it isn't there yet.
     * Returns true when a (slow) CMS fetch actually happened.
     */
    private function ensureSnapshot(string $date): bool
    {
        $db = Database::getInstance();
        if ($db->fetch("SELECT 1 FROM inv_var_snapshots WHERE snapshot_date = ? LIMIT 1", [$date])) {
            return false;
        }

        set_time_limit(600);   // the TVF takes ~45 s per date
        $cms = CMSDatabase::getInstance();

        $items = $cms->fetchAll("
            SELECT ItemCode, MAX(Description) AS Description, MAX(GLGroup) AS GLGroup,
                   MAX(Unit) AS Unit, SUM(Qty) AS Qty, SUM(ActualValue) AS Value
            FROM CMS.dbo.GetInventoryAtDate(?, NULL)
            GROUP BY ItemCode
            HAVING SUM(Qty) <> 0 OR SUM(ActualValue) <> 0", [$date]);
        if ($items === []) {
            throw new \RuntimeException("CMS has no inventory data for {$date}.");
        }

        // Pack → master, resolved now so the comparison never needs CMS again.
        $master = $this->masterMap();

        $db->beginTransaction();
        try {
            $db->delete('inv_var_snapshots', 'snapshot_date = ?', [$date]);
            foreach ($items as $r) {
                $code = (string) $r['ItemCode'];
                $db->insert('inv_var_snapshots', [
                    'snapshot_date' => $date,
                    'item_code'     => $code,
                    'master_code'   => $master[$code] ?? $code,
                    'description'   => (string) ($r['Description'] ?? ''),
                    'gl_group'      => (string) ($r['GLGroup'] ?? ''),
                    'unit'          => (string) ($r['Unit'] ?? ''),
                    'qty'           => (float) $r['Qty'],
                    'value'         => (float) $r['Value'],
                ]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }

        Database::getInstance()->insert('audit_log', [
            'user_id' => current_user_id(), 'entity_type' => 'inventory_variation',
            'entity_id' => $date, 'action' => 'fetch_snapshot',
            'details' => json_encode(['items' => count($items)]),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
        return true;
    }

    /**
     * Pack → master: the bulk its recipe packages (the one UI line that
     * itself has a recipe; containers don't).
     *
     * @return array<string,string> pack item code => master item code
     */
    private function masterMap(): array
    {
        $master = [];
        foreach (CMSDatabase::getInstance()->fetchAll("
            SELECT Pack, Master FROM (
                SELECT p.ItemCode AS Pack, b.ItemCode AS Master,
                       ROW_NUMBER() OVER (PARTITION BY p.ItemCode ORDER BY rd.QtyReqd DESC) AS rn
                FROM CMS.dbo.Item p
                JOIN CMS.dbo.RecipeDetail rd ON rd.Recipe = p.CostingRecipe AND rd.Context = 'UI'
                JOIN CMS.dbo.Item b ON b.Item = rd.Item AND b.CostingRecipe IS NOT NULL
                WHERE p.Context = 'PP' AND p.ReplacedBy IS NULL
            ) m WHERE rn = 1") as $r) {
            $master[(string) $r['Pack']] = (string) $r['Master'];
        }
        return $master;
    }

    /**
     * COUNT-adjustment movements per MASTER item, dated after $base
     * through $comp (Matt, 2026-12-11: ignore value changes from making
     * and selling — physical-count corrections only). Live CMS.
     *
     * @return array<string,array{qty:float,value:float,items:array<string,true>}>
     */
    private function countAdjustments(string $base, string $comp): array
    {
        $rows = CMSDatabase::getInstance()->fetchAll("
            SELECT i.ItemCode, SUM(d.Qty) AS Qty, SUM(d.Value) AS Value
            FROM CMS.dbo.InvMovement m
            JOIN CMS.dbo.InvMovementDtl d ON d.InvMovement = m.InvMovement
            JOIN CMS.dbo.ChangeSet cs ON cs.ChangeSet = m.ChangeSet
            JOIN CMS.dbo.Item i ON i.Item = m.Item
            WHERE m.Context = 'COUNT'
              AND cs.ChangeDate >= DATEADD(DAY, 1, ?)
              AND cs.ChangeDate <  DATEADD(DAY, 1, ?)
            GROUP BY i.ItemCode", [$base, $comp]);

        $map = $this->masterMap();
        $out = [];
        foreach ($rows as $r) {
            $code = (string) $r['ItemCode'];
            $m = $map[$code] ?? $code;
            $out[$m] ??= ['qty' => 0.0, 'value' => 0.0, 'items' => []];
            $out[$m]['qty']   += (float) $r['Qty'];
            $out[$m]['value'] += (float) $r['Value'];
            if ($code !== $m) {
                $out[$m]['items'][$code] = true;
            }
        }
        return $out;
    }

    /**
     * One row per MASTER item from the local cache: qty + value at each
     * date, the change, and which pack codes were rolled in. With
     * $countsOnly the change columns carry ONLY the physical-count
     * adjustments in the window — production, sales and receipts are
     * invisible to them.
     *
     * @return list<array<string,mixed>> sorted by |value change| desc
     */
    private function compare(string $base, string $comp, string $q, bool $changedOnly, bool $countsOnly = false): array
    {
        $db = Database::getInstance();
        $groups = [];

        foreach (['base' => $base, 'comp' => $comp] as $side => $date) {
            foreach ($db->fetchAll(
                "SELECT * FROM inv_var_snapshots WHERE snapshot_date = ?", [$date]) as $r) {
                $m = (string) $r['master_code'];
                $g = &$groups[$m];
                $g ??= [
                    'master' => $m, 'description' => '', 'unit' => '', 'gl_group' => '',
                    'packs' => [], 'base_qty' => 0.0, 'base_value' => 0.0,
                    'comp_qty' => 0.0, 'comp_value' => 0.0, 'master_desc_seen' => false,
                ];
                $g[$side . '_qty']   += (float) $r['qty'];
                $g[$side . '_value'] += (float) $r['value'];
                // Prefer the master item's own description/unit/GL group;
                // fall back to the first pack seen.
                if ((string) $r['item_code'] === $m) {
                    $g['description'] = (string) $r['description'];
                    $g['unit'] = (string) $r['unit'];
                    $g['gl_group'] = (string) $r['gl_group'];
                    $g['master_desc_seen'] = true;
                } elseif (!$g['master_desc_seen'] && $g['description'] === '') {
                    $g['description'] = (string) $r['description'];
                    $g['unit'] = (string) $r['unit'];
                    $g['gl_group'] = (string) $r['gl_group'];
                }
                if ((string) $r['item_code'] !== $m) {
                    $g['packs'][(string) $r['item_code']] = true;
                }
                unset($g);
            }
        }

        // Counts-only: the change columns become the sum of COUNT movements
        // in the window; items counted but absent from both snapshots (e.g.
        // zero before and after) still get a row.
        $adj = $countsOnly ? $this->countAdjustments($base, $comp) : null;
        if ($adj !== null) {
            foreach ($adj as $m => $a) {
                if (!isset($groups[$m])) {
                    $groups[$m] = [
                        'master' => $m, 'description' => '', 'unit' => '', 'gl_group' => '',
                        'packs' => $a['items'], 'base_qty' => 0.0, 'base_value' => 0.0,
                        'comp_qty' => 0.0, 'comp_value' => 0.0, 'master_desc_seen' => false,
                    ];
                }
            }
        }

        $rows = [];
        foreach ($groups as $g) {
            if ($adj !== null) {
                $a = $adj[$g['master']] ?? null;
                $g['dqty']   = round($a['qty'] ?? 0.0, 4);
                $g['dvalue'] = round($a['value'] ?? 0.0, 2);
            } else {
                $g['dqty']   = round($g['comp_qty'] - $g['base_qty'], 4);
                $g['dvalue'] = round($g['comp_value'] - $g['base_value'], 2);
            }
            $g['packs']  = implode(', ', array_keys($g['packs']));
            if ($changedOnly && abs($g['dqty']) < 1e-9 && abs($g['dvalue']) < 0.005) {
                continue;
            }
            if ($q !== '' && stripos($g['master'] . ' ' . $g['description'] . ' ' . $g['gl_group'] . ' ' . $g['packs'], $q) === false) {
                continue;
            }
            unset($g['master_desc_seen']);
            $rows[] = $g;
        }

        usort($rows, fn($a, $b) => abs($b['dvalue']) <=> abs($a['dvalue']));
        return $rows;
    }
}
