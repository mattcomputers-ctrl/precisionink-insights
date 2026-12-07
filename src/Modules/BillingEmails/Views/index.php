<?php
/**
 * Customer Billing Email List — every bill-to account + its emails.
 * @var array $rows  @var string $q  @var bool $showInactive
 * @var int $emailCount  @var int $missing  @var ?string $error
 */
$qs = fn(array $extra) => '/billing-emails?' . http_build_query(array_filter(
    $extra + ['q' => $q, 'inactive' => $showInactive ? '1' : ''], fn($v) => $v !== ''));
?>
<div class="card">
    <div class="toolbar">
        <div>
            <h2 class="card-title"><?= count($rows) ?> bill-to account<?= count($rows) === 1 ? '' : 's' ?></h2>
            <div class="card-subtitle">
                <?= (int) $emailCount ?> email address<?= $emailCount === 1 ? '' : 'es' ?> on file, straight from CMS.
                <?php if ($missing > 0): ?>
                    <strong class="text-danger"><?= (int) $missing ?> account<?= $missing === 1 ? ' has' : 's have' ?> no email on file.</strong>
                <?php endif; ?>
            </div>
        </div>
        <form method="GET" action="/billing-emails" class="flex gap-1">
            <?php if ($showInactive): ?><input type="hidden" name="inactive" value="1"><?php endif; ?>
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Account, name, contact or email…" style="min-width:230px;">
            <button type="submit" class="btn btn-sm">Search</button>
        </form>
        <div class="flex gap-1 items-center">
            <label style="display:inline-flex;gap:0.35rem;align-items:center;cursor:pointer;font-size:0.9rem;">
                <input type="checkbox" onchange="location.href='<?= e($qs(['inactive' => $showInactive ? '' : '1'])) ?>'" <?= $showInactive ? 'checked' : '' ?>>
                Include inactive
            </label>
            <button type="button" class="btn btn-sm" id="copy-emails" title="Copy every address shown below (deduplicated, semicolon-separated — ready for BCC)">⧉ Copy all emails</button>
            <?php if (user_can('export')): ?>
                <a href="<?= e('/billing-emails/export?' . http_build_query(array_filter(['q' => $q, 'inactive' => $showInactive ? '1' : '']))) ?>"
                   class="btn btn-sm" data-export="1">⬇ Excel</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($error !== null): ?>
        <div class="alert alert-info"><?= e($error) ?></div>
    <?php elseif ($rows === []): ?>
        <div class="empty-state"><span class="empty-icon">✉</span><?= $q !== '' ? 'No account matches your search.' : 'No bill-to accounts found.' ?></div>
    <?php else: ?>
    <div class="table-scroll">
        <table class="table">
            <thead>
                <tr><th>Account</th><th>Name</th><th>Contact</th><th>Email addresses</th><th>Phone</th><th>Terms</th></tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr<?= $r['inactive'] ? ' style="opacity:0.55;"' : '' ?>>
                    <td class="nowrap"><strong><?= e($r['code']) ?></strong>
                        <?php if ($r['inactive']): ?><div class="tag">inactive</div><?php endif; ?>
                    </td>
                    <td><?= e($r['name']) ?></td>
                    <td class="text-muted"><?= e($r['contact']) ?></td>
                    <td style="font-size:0.9rem;">
                        <?php foreach ($r['emails'] as $email): ?>
                            <div class="nowrap"><a class="email-addr" href="mailto:<?= e($email) ?>"><?= e($email) ?></a></div>
                        <?php endforeach; ?>
                    </td>
                    <td class="text-muted nowrap"><?= e($r['phone']) ?></td>
                    <td class="text-muted"><?= e($r['terms']) ?></td>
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
    // The site runs on plain HTTP inside the plant, where the modern
    // clipboard API is unavailable — fall back to the legacy path.
    async function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            try { await navigator.clipboard.writeText(text); return true; } catch (e) { /* fall through */ }
        }
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;top:-1000px;opacity:0;';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        let ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        ta.remove();
        return ok;
    }

    document.getElementById('copy-emails')?.addEventListener('click', async () => {
        const seen = new Set();
        document.querySelectorAll('.email-addr').forEach((a) => seen.add(a.textContent.trim().toLowerCase()));
        if (seen.size === 0) { window.PII.toast('No email addresses to copy.', 'ℹ'); return; }
        if (await copyText([...seen].join('; '))) {
            window.PII.toast('Copied ' + seen.size + ' email address' + (seen.size === 1 ? '' : 'es') + ' — paste into BCC.');
        } else {
            window.PII.toast('Could not copy — your browser blocked it.', '✖');
        }
    });
})();
</script>
