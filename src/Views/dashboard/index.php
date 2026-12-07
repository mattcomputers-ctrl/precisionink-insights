<?php
/**
 * Home — tool launcher. (The yesterday summary and inventory-by-GL-group
 * table live on the Executive Dashboard module now.)
 * @var \PII\Core\Module[] $modules
 */
$user = current_user();
?>
<p class="text-muted" style="margin-top:-0.5rem;">
    Welcome, <?= e($user['display_name'] ?: $user['username']) ?>. Pick a tool to get started.
</p>

<?php if (empty($modules)): ?>
    <div class="empty-state">
        <span class="empty-icon">🔒</span>
        No tools are available to your account yet.<br>
        Ask an administrator to add you to a group.
    </div>
<?php else: ?>
    <div class="tile-grid">
        <?php foreach ($modules as $m): ?>
            <a href="<?= e($m->basePath()) ?>" class="tile">
                <span class="tile-icon"><?= $m->icon() !== '' ? $m->icon() : '▪' ?></span>
                <div class="tile-name"><?= e($m->name()) ?></div>
                <div class="tile-desc"><?= e($m->description()) ?></div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
