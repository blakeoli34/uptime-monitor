<?php
use Core\Time;

$settingsHeading = 'API keys';
$settingsLead = 'Keys for the read-only status API, e.g. dashboards and home-screen widgets.';
require __DIR__ . '/_nav.php';
$base = rtrim($config['app']['url'], '/');
?>
<?php if ($newKey): ?>
    <section class="card card-pad key-reveal" data-reveal style="--d:2">
        <div class="card-title">
            <div>
                <h2>Copy your new key now</h2>
                <p class="muted" style="font-size:13.5px;margin-top:4px">“<?= e($newKey['description']) ?>”. This is the only time it’s shown; we only keep a hash.</p>
            </div>
        </div>
        <div class="sp-link">
            <?= icon('key', 'icon-sm') ?>
            <span class="mono"><?= e($newKey['key']) ?></span>
            <button type="button" data-copy="<?= e($newKey['key']) ?>" data-tip="Copy key" aria-label="Copy key"><?= icon('copy', 'icon-sm') ?></button>
        </div>
    </section>
<?php endif; ?>

<section class="card card-pad" data-reveal style="--d:2;<?= $newKey ? 'margin-top:20px' : '' ?>">
    <div class="card-title">
        <h2>Keys</h2>
        <span class="chip"><?= count($keys) ?></span>
    </div>
    <?php if (!$keys): ?>
        <p class="muted" style="font-size:14px">No keys yet.</p>
    <?php else: ?>
        <div class="item-list">
            <?php foreach ($keys as $k): ?>
                <article class="item">
                    <span class="item-icon"><?= icon('key') ?></span>
                    <div class="item-main">
                        <div class="item-top"><strong><?= e($k['description']) ?></strong></div>
                        <p class="item-meta"><span class="mono"><?= e($k['key_prefix']) ?>…</span> · created <?= Time::format($k['created_at'], 'M j, Y') ?><?= $k['username'] ? ' by ' . e($k['username']) : '' ?> · <?= $k['last_used_at'] ? 'last used ' . Time::since($k['last_used_at']) . ' ago' : 'never used' ?></p>
                    </div>
                    <div class="item-actions">
                        <button class="btn btn--sm" data-confirm-delete="<?= e($k['description']) ?>" data-action="/settings/api-keys/<?= (int)$k['id'] ?>/delete"><?= icon('trash', 'icon-sm') ?> Revoke</button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form method="POST" action="/settings/api-keys/add" class="input-row" style="margin-top:18px">
        <?= \Core\CSRF::getFormField() ?>
        <input class="input" name="description" maxlength="255" required placeholder="What will use it? e.g. Office dashboard" aria-label="Key name">
        <button class="btn btn--primary"><?= icon('plus') ?> Create key</button>
    </form>
</section>

<section class="card card-pad" data-reveal style="--d:3;margin-top:20px">
    <div class="card-title"><h2>Using the API</h2></div>
    <p class="muted" style="font-size:14px">Send the key in an <span class="mono">X-API-Key</span> header.</p>
    <pre class="code-block"><code>curl -H "X-API-Key: upt_…" <?= e($base) ?>/uptime-api/status
curl -H "X-API-Key: upt_…" "<?= e($base) ?>/uptime-api/status?slug=your-status-page"
curl -H "X-API-Key: upt_…" <?= e($base) ?>/uptime-api/monitor-statuses</code></pre>
    <dl class="kv" style="margin-top:14px">
        <div><dt class="mono">/uptime-api/status</dt><dd>Overall state: <span class="mono">all_up</span> or <span class="mono">degraded</span>, with counts and the names of down monitors. Filter with <span class="mono">?slug=</span> or <span class="mono">?status_page=</span>.</dd></div>
        <div><dt class="mono">/uptime-api/monitor-statuses</dt><dd>Every active monitor with its status, last check, response time and today’s uptime.</dd></div>
    </dl>
    <?php if ($legacyKey): ?>
        <p class="help" style="margin-top:14px"><?= icon('info', 'icon-sm') ?> The older key in the server’s <span class="mono">.env</span> (<span class="mono">API_KEY</span>) still works. Remove it there once nothing uses it.</p>
    <?php endif; ?>
</section>

<?php $deleteDetail = 'Anything using this key stops working right away.'; require __DIR__ . '/../partials/delete-modal.php'; ?>
