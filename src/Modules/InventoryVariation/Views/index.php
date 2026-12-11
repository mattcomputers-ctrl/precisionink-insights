<?php
/**
 * Inventory Variation — per-item change between two dates, packs rolled
 * into their master item. One row per item; click a column to sort.
 * @var ?string $base  @var ?string $comp  @var string $q  @var bool $changedOnly
 * @var bool $countsOnly  physical-count adjustments only in the change columns
 * @var array $rows  @var list<string> $fetched  @var array $cached  @var ?string $error
 */
$haveResult = $base !== null && $comp !== null && $error === null;
$totBaseV = array_sum(array_column($rows, 'base_value'));
$totCompV = array_sum(array_column($rows, 'comp_value'));
$totDelta = array_sum(array_column($rows, 'dvalue'));
?>
<div class="card">
    <div class="toolbar">
        <div>
            <h2 class="card-title">Inventory Variation</h2>
            <div class="card-subtitle">
                Pick a before and an after date — one row per item, packs rolled into their master item,
                quantity and value at each date. A date's first use fetches it from CMS (about a minute);
                after that it's instant.
            </div>
        </div>
    </div>

    <form method="GET" action="/inventory-variation" class="toolbar" style="align-items:flex-end;">
        <label>Before (base)<br><input type="date" name="base" value="<?= e((string) $base) ?>" required></label>
        <label>After (compare)<br><input type="date" name="comp" value="<?= e((string) $comp) ?>" required></label>
        <label style="flex:1;min-width:200px;">Filter<br>
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Item, description or GL group…" style="width:100%;"></label>
        <label style="display:inline-flex;gap:0.35rem;align-items:center;cursor:pointer;font-size:0.9rem;padding-bottom:0.45rem;">
            <input type="checkbox" name="all" value="1" <?= $changedOnly ? '' : 'checked' ?>>
            Include unchanged items
        </label>
        <label style="display:inline-flex;gap:0.35rem;align-items:center;cursor:pointer;font-size:0.9rem;padding-bottom:0.45rem;"
               title="The change columns show ONLY physical-count adjustments — value moved by production, sales or receipts is excluded">
            <input type="checkbox" name="counts" value="1" <?= $countsOnly ? 'checked' : '' ?>>
            Count adjustments only
        </label>
        <button type="submit" class="btn btn-primary" data-busy-label="Fetching from CMS — about a minute…">Compare</button>
        <?php if ($haveResult && user_can('export')): ?>
            <a href="<?= e('/inventory-variation/export?' . http_build_query(array_filter(['base' => $base, 'comp' => $comp, 'q' => $q, 'all' => $changedOnly ? '' : '1', 'counts' => $countsOnly ? '1' : ''], fn($v) => $v !== '' && $v !== null))) ?>"
               class="btn" data-export="1">⬇ Excel</a>
        <?php endif; ?>
    </form>

    <?php if ($cached !== []): ?>
        <div class="text-muted" style="font-size:0.85rem;margin:0.3rem 0 0.6rem;">
            Already fetched (instant):
            <?php foreach (array_slice($cached, 0, 14) as $cd): ?>
                <span class="tag" style="cursor:pointer;" onclick="IVPick('<?= e($cd['date']) ?>')"
                      title="<?= (int) $cd['items'] ?> items — click to fill a date box"><?= e($cd['date']) ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php foreach ($fetched as $fd): ?>
        <div class="alert alert-info">Fetched <?= e($fd) ?> from CMS and cached it — future comparisons with this date are instant.</div>
    <?php endforeach; ?>

    <?php if ($error !== null): ?>
        <div class="alert alert-warning"><?= e($error) ?></div>
    <?php elseif ($base === null || $comp === null): ?>
        <div class="empty-state"><span class="empty-icon">⚖</span>Pick both dates and hit Compare.</div>
    <?php elseif ($rows === []): ?>
        <div class="empty-state"><span class="empty-icon">✅</span><?= $changedOnly ? 'No item changed between those dates' : 'Nothing matches' ?><?= $q !== '' ? ' with that filter' : '' ?>.</div>
    <?php else: ?>
    <?php if ($countsOnly): ?>
        <div class="alert alert-info">
            Change columns show <strong>physical-count adjustments only</strong> (dated after
            <?= e(fmt_date($base)) ?> through <?= e(fmt_date($comp)) ?>) — value moved by
            production, sales or receipts is excluded. The per-date columns still show the full position.
        </div>
    <?php endif; ?>
    <div class="card-subtitle" style="margin-bottom:0.5rem;">
        <?= count($rows) ?> item<?= count($rows) === 1 ? '' : 's' ?> ·
        total value <?= fmt_money($totBaseV, 0) ?> → <?= fmt_money($totCompV, 0) ?>
        · <?= $countsOnly ? 'count adjustments total' : 'change' ?>:
        <span class="<?= $totDelta < 0 ? 'text-warn' : 'text-good' ?>"><?= ($totDelta >= 0 ? '+' : '') . fmt_money($totDelta, 0) ?></span>
        · click a column header to sort
    </div>
    <div class="table-scroll">
        <table class="table tabular" id="iv-table">
            <thead>
                <tr>
                    <th class="iv-sort" data-k="t">Item</th>
                    <th class="iv-sort" data-k="t">Description</th>
                    <th class="iv-sort" data-k="t">GL group</th>
                    <th class="iv-sort text-right" data-k="n">Qty <?= e(fmt_date($base)) ?></th>
                    <th class="iv-sort text-right" data-k="n">Value <?= e(fmt_date($base)) ?></th>
                    <th class="iv-sort text-right" data-k="n">Qty <?= e(fmt_date($comp)) ?></th>
                    <th class="iv-sort text-right" data-k="n">Value <?= e(fmt_date($comp)) ?></th>
                    <th class="iv-sort text-right" data-k="n"><?= $countsOnly ? 'Count qty adj' : 'Qty change' ?></th>
                    <th class="iv-sort text-right" data-k="n"><?= $countsOnly ? 'Count value adj' : 'Value change' ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="nowrap" data-v="<?= e($r['master']) ?>"><?= item_ctx($r['master']) ?>
                        <?php if ($r['packs'] !== ''): ?>
                            <div class="tag" title="Rolled up: <?= e($r['packs']) ?>">+ packs</div>
                        <?php endif; ?>
                    </td>
                    <td data-v="<?= e($r['description']) ?>"><?= e($r['description']) ?></td>
                    <td class="text-muted" data-v="<?= e($r['gl_group']) ?>"><?= e($r['gl_group']) ?></td>
                    <td class="text-right" data-v="<?= (float) $r['base_qty'] ?>"><?= fmt_number((float) $r['base_qty'], 1) ?> <?= e($r['unit']) ?></td>
                    <td class="text-right" data-v="<?= (float) $r['base_value'] ?>"><?= fmt_money((float) $r['base_value']) ?></td>
                    <td class="text-right" data-v="<?= (float) $r['comp_qty'] ?>"><?= fmt_number((float) $r['comp_qty'], 1) ?> <?= e($r['unit']) ?></td>
                    <td class="text-right" data-v="<?= (float) $r['comp_value'] ?>"><?= fmt_money((float) $r['comp_value']) ?></td>
                    <td class="text-right <?= $r['dqty'] < 0 ? 'text-warn' : ($r['dqty'] > 0 ? 'text-good' : 'text-dim') ?>" data-v="<?= (float) $r['dqty'] ?>">
                        <?= ($r['dqty'] > 0 ? '+' : '') . fmt_number((float) $r['dqty'], 1) ?></td>
                    <td class="text-right <?= $r['dvalue'] < 0 ? 'text-warn' : ($r['dvalue'] > 0 ? 'text-good' : 'text-dim') ?>" data-v="<?= (float) $r['dvalue'] ?>">
                        <strong><?= ($r['dvalue'] > 0 ? '+' : '') . fmt_money((float) $r['dvalue']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<script>
(function () {
    'use strict';
    window.IVPick = function (date) {
        const b = document.querySelector('input[name="base"]');
        const c = document.querySelector('input[name="comp"]');
        if (b && !b.value) { b.value = date; } else if (c && !c.value) { c.value = date; }
        else if (b) { b.value = date; }
    };

    const table = document.getElementById('iv-table');
    if (!table) return;
    let lastTh = null, dir = -1;
    table.querySelectorAll('th.iv-sort').forEach((th, idx) => {
        th.style.cursor = 'pointer';
        th.title = 'Sort by this column';
        th.addEventListener('click', () => {
            dir = (th === lastTh) ? -dir : (th.dataset.k === 'n' ? -1 : 1);
            lastTh = th;
            const numeric = th.dataset.k === 'n';
            const tbody = table.tBodies[0];
            Array.from(tbody.rows)
                .sort((ra, rb) => {
                    const va = ra.cells[idx].dataset.v, vb = rb.cells[idx].dataset.v;
                    const cmp = numeric ? (parseFloat(va) - parseFloat(vb))
                                        : String(va).localeCompare(String(vb));
                    return cmp * dir;
                })
                .forEach((r) => tbody.appendChild(r));
            table.querySelectorAll('th.iv-sort').forEach((h) => { h.textContent = h.textContent.replace(/ [▲▼]$/, ''); });
            th.textContent = th.textContent.replace(/ [▲▼]$/, '') + (dir === 1 ? ' ▲' : ' ▼');
        });
    });
})();
</script>
