<?php
$action = $isNew ? '/status-pages/add' : '/status-pages/' . (int)$page['id'] . '/edit';
$selected = array_map('intval', $selectedMonitors ?? []);
$isPublic = $isNew ? true : !empty($page['is_public']);
$appUrl = rtrim($config['app']['url'], '/');
$display = $display ?? [];
$opt = function (string $key, bool $default) use ($page, $isNew) {
    return $isNew ? $default : !empty($page[$key]);
};
$switches = [
    ['show_uptime', true, 'Uptime percentages', 'Each service’s uptime, and the overall figure at the top.'],
    ['show_bars', true, '90-day history bars', 'One bar per day, colored by that day’s uptime.'],
    ['show_response_time', false, 'Response time', 'Average response time over the last 24 hours.'],
    ['show_incidents', true, 'Incident history', 'Outages from the last 30 days.'],
    ['show_error_details', true, 'Error details in incidents', 'Technical messages such as “HTTP 503”. Turn off to only show when and how long.'],
];
?>
<div class="page-head" data-reveal>
    <div>
        <a href="/status-pages" class="back-link"><?= icon('arrow-left', 'icon-sm') ?> All status pages</a>
        <h1><?= $isNew ? 'New status page' : e($page['name']) ?></h1>
        <p>Choose which monitors appear, how they’re presented, and where the page lives.</p>
    </div>
</div>

<form method="POST" action="<?= $action ?>" class="form-layout">
    <?= \Core\CSRF::getFormField() ?>

    <div>
        <section class="card form-section" data-reveal style="--d:1">
            <h2>Page details</h2>
            <p class="muted">Shown at the top of the public page.</p>
            <div class="form-grid">
                <div class="field">
                    <label class="label" for="spName">Name</label>
                    <input class="input" type="text" id="spName" name="name" value="<?= e($page['name'] ?? '') ?>" placeholder="Acme Co. Status" required maxlength="255">
                </div>
                <div class="field">
                    <label class="label" for="slugInput">Slug</label>
                    <input class="input mono" type="text" id="slugInput" name="slug" value="<?= e($page['slug'] ?? '') ?>" pattern="[a-z0-9-]+" placeholder="acme-status" required maxlength="255">
                    <p class="help">Lowercase letters, numbers and hyphens.</p>
                </div>
                <div class="field">
                    <label class="label" for="desc">Description <span class="opt">(optional)</span></label>
                    <textarea class="textarea" id="desc" name="description" rows="3" maxlength="1000" placeholder="Live status for our websites and services."><?= e($page['description'] ?? '') ?></textarea>
                </div>
                <label class="switch">
                    <input type="checkbox" name="is_public" value="1" <?= $isPublic ? 'checked' : '' ?>>
                    <span class="track"></span>
                    <span>
                        <strong style="display:block;font-size:14px">Public page</strong>
                        <span class="help">Anyone with the link can view it. Turn off to hide it.</span>
                    </span>
                </label>
            </div>
        </section>

        <section class="card form-section" data-reveal style="--d:2">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
                <div>
                    <h2>Monitors</h2>
                    <p class="muted" style="margin-bottom:18px;font-size:14px"><span id="selCount"><?= count($selected) ?></span> selected</p>
                </div>
                <?php if (!empty($monitors)): ?>
                    <button type="button" class="btn btn--sm" id="toggleAll">Select all</button>
                <?php endif; ?>
            </div>
            <?php if (empty($monitors)): ?>
                <p class="muted">No monitors yet. <a href="/monitors/add" style="color:var(--brand-deep);font-weight:600">Create one first</a>.</p>
            <?php else: ?>
                <div class="chips" id="monitorChips">
                    <?php foreach ($monitors as $monitor): $id = (int)$monitor['id']; ?>
                        <input type="checkbox" name="monitor_ids[]" id="m-<?= $id ?>" value="<?= $id ?>" <?= in_array($id, $selected, true) ? 'checked' : '' ?>>
                        <label for="m-<?= $id ?>"><span class="tick"><?= icon('check') ?></span><?= e($monitor['name']) ?></label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card form-section" data-reveal style="--d:2" id="monitorDetails" <?= $selected ? '' : 'hidden' ?>>
            <h2>Monitor details</h2>
            <p class="muted">How each monitor appears on this page. Leave a name blank to use the monitor’s own name. Use the arrows to set the order.</p>
            <div class="spm-list" id="spmList">
                <?php foreach ($monitors ?? [] as $monitor):
                    $id = (int)$monitor['id'];
                    $d = $display[$id] ?? [];
                    $isHttp = $monitor['type'] === 'http';
                ?>
                    <div class="spm-row" data-id="<?= $id ?>" <?= in_array($id, $selected, true) ? '' : 'hidden' ?>>
                        <input type="hidden" name="order[]" value="<?= $id ?>">
                        <div class="spm-move">
                            <button type="button" class="btn btn--sm btn--icon" data-move="-1" aria-label="Move <?= e($monitor['name']) ?> up"><?= icon('chevron-up', 'icon-sm') ?></button>
                            <button type="button" class="btn btn--sm btn--icon" data-move="1" aria-label="Move <?= e($monitor['name']) ?> down"><?= icon('chevron-down', 'icon-sm') ?></button>
                        </div>
                        <div class="spm-fields">
                            <div class="spm-title">
                                <strong><?= e($monitor['name']) ?></strong>
                                <?php if ($isHttp && $monitor['url']): ?><span class="mono"><?= e(preg_replace('#^https?://#', '', rtrim($monitor['url'], '/'))) ?></span><?php endif; ?>
                            </div>
                            <div class="grid-fields">
                                <input class="input" type="text" name="display[<?= $id ?>][name]" value="<?= e($d['display_name'] ?? '') ?>" placeholder="Public name (optional)" maxlength="255" aria-label="Public name for <?= e($monitor['name']) ?>">
                                <input class="input" type="text" name="display[<?= $id ?>][description]" value="<?= e($d['description'] ?? '') ?>" placeholder="Short description (optional)" maxlength="255" aria-label="Description for <?= e($monitor['name']) ?>">
                            </div>
                            <?php if ($isHttp): ?>
                                <label class="check">
                                    <input type="checkbox" name="display[<?= $id ?>][link]" value="1" <?= !empty($d['show_link']) ? 'checked' : '' ?>>
                                    <span>Link the name to the website</span>
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="card form-section" data-reveal style="--d:2">
            <h2>What visitors see</h2>
            <p class="muted">Choose which details this page shows.</p>
            <div class="switch-list">
                <?php foreach ($switches as [$key, $default, $title, $help]): ?>
                    <label class="switch">
                        <input type="checkbox" name="<?= $key ?>" value="1" <?= $opt($key, $default) ? 'checked' : '' ?>>
                        <span class="track"></span>
                        <span>
                            <strong style="display:block;font-size:14px"><?= e($title) ?></strong>
                            <span class="help"><?= e($help) ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="card form-section" data-reveal style="--d:3">
            <h2>Custom domain</h2>
            <p class="muted">Optional. Serve this page from <span class="mono">status.yourdomain.com</span>.</p>
            <div class="field">
                <label class="label" for="domain">Domain</label>
                <input class="input mono" type="text" id="domain" name="custom_domain" value="<?= e($page['custom_domain'] ?? '') ?>" placeholder="yourdomain.com" maxlength="255">
                <p class="help">Point <span class="mono">status.yourdomain.com</span> at this server. If the domain isn’t on the same Cloudflare account, use an A record to the server’s IP, not a CNAME.</p>
            </div>
        </section>

        <div class="form-actions">
            <a href="/status-pages" class="btn btn--ghost">Cancel</a>
            <button type="submit" class="btn btn--primary"><?= icon('check') ?> <?= $isNew ? 'Create status page' : 'Save changes' ?></button>
        </div>
    </div>

    <aside class="card side-card" data-reveal style="--d:2">
        <span class="eyebrow">Public URL</span>
        <div class="preview-url"><?= e($appUrl) ?>/status/<b id="slugPreview"><?= e($page['slug'] ?? 'your-page') ?></b></div>
        <div class="preview-url" id="domainPreview" <?= empty($page['custom_domain']) ? 'hidden' : '' ?>>https://status.<b id="domainText"><?= e($page['custom_domain'] ?? '') ?></b></div>
        <?php if (!$isNew): ?>
            <a class="btn btn--sm" href="/status/<?= e($page['slug']) ?>" target="_blank" rel="noopener"><?= icon('external', 'icon-sm') ?> Open live page</a>
        <?php endif; ?>
    </aside>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var name = document.getElementById('spName');
    var slug = document.getElementById('slugInput');
    var preview = document.getElementById('slugPreview');
    var domain = document.getElementById('domain');
    var domainPreview = document.getElementById('domainPreview');
    var domainText = document.getElementById('domainText');
    var slugTouched = slug.value !== '';

    function slugify(text) {
        return text.toString().toLowerCase().trim()
            .replace(/[^a-z0-9\s-]/g, '')
            .replace(/[\s-]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }

    name.addEventListener('input', function () {
        if (!slugTouched) {
            slug.value = slugify(name.value);
            preview.textContent = slug.value || 'your-page';
        }
    });
    slug.addEventListener('input', function () {
        slugTouched = true;
        var pos = slug.selectionStart;
        slug.value = slug.value.toLowerCase().replace(/[^a-z0-9-]/g, '-').replace(/-{2,}/g, '-');
        slug.setSelectionRange(pos, pos);
        preview.textContent = slug.value || 'your-page';
    });
    domain.addEventListener('input', function () {
        var v = domain.value.trim().replace(/^https?:\/\//, '').replace(/^status\./, '');
        domainText.textContent = v;
        domainPreview.hidden = !v;
    });

    var boxes = Array.prototype.slice.call(document.querySelectorAll('#monitorChips input'));
    var count = document.getElementById('selCount');
    var toggle = document.getElementById('toggleAll');
    var details = document.getElementById('monitorDetails');
    var list = document.getElementById('spmList');
    function sync() {
        var n = boxes.filter(function (b) { return b.checked; }).length;
        count.textContent = n;
        boxes.forEach(function (b) {
            var row = list && list.querySelector('.spm-row[data-id="' + b.value + '"]');
            if (!row) return;
            // A newly ticked monitor goes to the bottom of the order.
            if (b.checked && row.hidden) list.appendChild(row);
            row.hidden = !b.checked;
        });
        if (details) details.hidden = n === 0;
        if (toggle) toggle.textContent = n === boxes.length ? 'Clear all' : 'Select all';
    }
    boxes.forEach(function (b) { b.addEventListener('change', sync); });
    if (toggle) toggle.addEventListener('click', function () {
        var all = boxes.every(function (b) { return b.checked; });
        boxes.forEach(function (b) { b.checked = !all; });
        sync();
    });
    sync();

    if (list) list.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-move]');
        if (!btn) return;
        var row = btn.closest('.spm-row');
        var step = parseInt(btn.getAttribute('data-move'), 10);
        var sib = row;
        do { sib = step < 0 ? sib.previousElementSibling : sib.nextElementSibling; } while (sib && sib.hidden);
        if (!sib) return;
        if (step < 0) list.insertBefore(row, sib); else list.insertBefore(sib, row);
        row.classList.remove('is-moved'); void row.offsetWidth; row.classList.add('is-moved');
        btn.focus();
    });
});
</script>
