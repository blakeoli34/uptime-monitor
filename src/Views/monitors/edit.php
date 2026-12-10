<?php
$type = $monitor['type'] ?? 'http';
$interval = (int)($monitor['interval_seconds'] ?? 60);
$action = $isNew ? '/monitors/add' : '/monitors/' . (int)$monitor['id'] . '/edit';
$types = [
    'http' => ['icon' => 'globe', 'label' => 'Website', 'hint' => 'HTTP(S) status check'],
    'tcp' => ['icon' => 'plug', 'label' => 'TCP port', 'hint' => 'Can we open a connection?'],
    'ssl' => ['icon' => 'lock', 'label' => 'SSL certificate', 'hint' => 'Valid and trusted cert'],
];
$intervals = [60 => '1 min', 120 => '2 min', 300 => '5 min', 600 => '10 min'];
?>
<div class="page-head" data-reveal>
    <div>
        <a href="<?= $isNew ? '/monitors' : '/monitors/' . (int)$monitor['id'] ?>" class="back-link"><?= icon('arrow-left', 'icon-sm') ?> <?= $isNew ? 'All monitors' : e($monitor['name']) ?></a>
        <h1><?= $isNew ? 'New monitor' : e($monitor['name']) ?></h1>
        <p><?= $isNew ? 'Tell us what to watch. The first check runs the moment you save.' : 'Changes take effect immediately. The monitor restarts with the new settings.' ?></p>
    </div>
</div>

<form method="POST" action="<?= $action ?>" class="form-layout">
    <?= \Core\CSRF::getFormField() ?>

    <div>
        <section class="card form-section" data-reveal style="--d:1">
            <h2>What should we check?</h2>
            <p class="muted">Pick a check type and give it a name you’ll recognise in alerts.</p>

            <div class="form-grid">
                <div class="seg" role="radiogroup" aria-label="Monitor type">
                    <?php foreach ($types as $key => $t): ?>
                        <input type="radio" name="type" id="type-<?= $key ?>" value="<?= $key ?>" <?= $type === $key ? 'checked' : '' ?>>
                        <label for="type-<?= $key ?>">
                            <?= icon($t['icon'], 'icon-lg') ?>
                            <strong><?= $t['label'] ?></strong>
                            <small><?= $t['hint'] ?></small>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="field">
                    <label class="label" for="name">Name</label>
                    <input class="input" type="text" id="name" name="name" value="<?= e($monitor['name'] ?? '') ?>" placeholder="Marketing site" required maxlength="255">
                </div>

                <div class="field">
                    <label class="label" for="urlInput" id="urlLabel">URL</label>
                    <input class="input mono" type="text" id="urlInput" name="url" value="<?= e($monitor['url'] ?? '') ?>" placeholder="https://example.com" required maxlength="255">
                    <p class="help" id="urlHelp">The full address, including https://</p>
                </div>

                <div class="collapse" id="portField">
                    <div>
                        <div class="field">
                            <label class="label" for="port">Port</label>
                            <input class="input mono" type="number" id="port" name="port" value="<?= e($monitor['port'] ?? '443') ?>" min="1" max="65535">
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="card form-section" data-reveal style="--d:2">
            <h2>How often?</h2>
            <p class="muted">Failures must last 2 minutes before they count as an incident, so short blips never page you.</p>
            <div class="seg seg--compact" role="radiogroup" aria-label="Check interval">
                <?php foreach ($intervals as $seconds => $label): ?>
                    <input type="radio" name="interval_seconds" id="int-<?= $seconds ?>" value="<?= $seconds ?>" <?= $interval === $seconds ? 'checked' : '' ?>>
                    <label for="int-<?= $seconds ?>"><strong><?= $label ?></strong></label>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="card form-section collapse-host" data-reveal style="--d:3" id="httpRules">
            <h2>What counts as up?</h2>
            <p class="muted">Optional rules for website checks. By default any 2xx or 3xx response is up.</p>
            <div class="form-grid">
                <div class="field">
                    <label class="label" for="expected">Expected status code <span class="opt">(optional)</span></label>
                    <input class="input mono" type="number" id="expected" name="expected_status_code" value="<?= e($monitor['expected_status_code'] ?? '') ?>" placeholder="Any 2xx or 3xx" min="100" max="599">
                </div>
                <div class="field">
                    <label class="label" for="keyword">Keyword <span class="opt">(optional)</span></label>
                    <input class="input" type="text" id="keyword" name="keyword" value="<?= e($monitor['keyword'] ?? '') ?>" placeholder="e.g. Add to cart" maxlength="500">
                    <p class="help">We download the page (up to 2&nbsp;MB) and look for this exact text in the HTML. Handy for catching blank pages, error screens and “database connection” messages that still return 200.</p>
                </div>
                <div class="collapse" id="keywordOptions">
                    <div>
                        <div class="form-grid" style="gap:14px">
                            <div class="seg seg--compact" role="radiogroup" aria-label="Keyword rule">
                                <?php $kwMode = $monitor['keyword_mode'] ?? 'present'; ?>
                                <input type="radio" name="keyword_mode" id="kw-present" value="present" <?= $kwMode !== 'absent' ? 'checked' : '' ?>>
                                <label for="kw-present"><strong>Must be on the page</strong></label>
                                <input type="radio" name="keyword_mode" id="kw-absent" value="absent" <?= $kwMode === 'absent' ? 'checked' : '' ?>>
                                <label for="kw-absent"><strong>Must not be on the page</strong></label>
                            </div>
                            <label class="check"><input type="checkbox" name="keyword_case_sensitive" value="1" <?= !empty($monitor['keyword_case_sensitive']) ? 'checked' : '' ?>> Match upper and lower case exactly</label>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="card form-section" data-reveal style="--d:4">
            <h2>Alerts</h2>
            <p class="muted">Where we post when this monitor goes down, recovers<?= \Core\Settings::bool('still_down_enabled') ? ', stays down' : '' ?> or has an expiring certificate.</p>
            <?php if (empty($channels)): ?>
                <p class="muted" style="font-size:14px">No alert channels yet.<?php if ($auth->isAdmin()): ?> <a href="/settings/alerts" style="color:var(--brand-deep);font-weight:600">Set one up in Settings</a>.<?php else: ?> Ask an admin to add one.<?php endif; ?></p>
            <?php else: ?>
                <div class="chips">
                    <?php foreach ($channels as $ch): $cid = (int)$ch['id']; ?>
                        <input type="checkbox" name="channels[]" id="ch-<?= $cid ?>" value="<?= $cid ?>" <?= in_array($cid, $selectedChannels, true) ? 'checked' : '' ?>>
                        <label for="ch-<?= $cid ?>"><span class="tick"><?= icon('check') ?></span><?= icon($ch['type'] === 'email' ? 'mail' : 'webhook', 'icon-sm') ?> <?= e($ch['name']) ?><?php if ($ch['is_default']): ?> <span class="muted" style="font-size:12px">· default</span><?php endif; ?></label>
                    <?php endforeach; ?>
                </div>
                <p class="help" style="margin-top:12px"><?= $isNew ? 'Default channels are pre-selected.' : 'Untick a channel to stop alerts for this monitor only.' ?><?php if ($auth->isAdmin()): ?> <a href="/settings/alerts" style="color:var(--brand-deep);font-weight:600">Manage channels</a><?php endif; ?></p>
            <?php endif; ?>
        </section>

        <div class="form-actions">
            <a href="<?= $isNew ? '/monitors' : '/monitors/' . (int)$monitor['id'] ?>" class="btn btn--ghost">Cancel</a>
            <button type="submit" class="btn btn--primary"><?= icon('check') ?> <?= $isNew ? 'Create monitor' : 'Save changes' ?></button>
        </div>
    </div>

    <aside class="card side-card" data-reveal style="--d:2">
        <span class="eyebrow">Live preview</span>
        <div style="display:flex;align-items:center;gap:12px">
            <span class="m-status-icon" style="display:grid;place-items:center;width:42px;height:42px;border-radius:13px;background:var(--up-soft)"><span class="dot dot--lg"></span></span>
            <div style="min-width:0">
                <strong id="pvName" style="display:block;font-family:var(--font-display);font-size:17px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($monitor['name'] ?? 'Untitled monitor') ?></strong>
                <span class="muted" id="pvMeta" style="font-size:12.5px"></span>
            </div>
        </div>
        <div class="preview-url" id="pvUrl"><?= e($monitor['url'] ?? 'https://example.com') ?></div>
        <?php if (!$isNew): ?>
            <a class="btn btn--sm" href="/monitors/<?= (int)$monitor['id'] ?>"><?= icon('monitor', 'icon-sm') ?> View monitor</a>
        <?php endif; ?>
        <?php if (!$isNew && isset($monitor['created_at'])): ?>
            <p class="muted" style="font-size:12.5px">Monitoring since <?= \Core\Time::format($monitor['created_at'], 'F j, Y') ?></p>
        <?php endif; ?>
    </aside>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('.form-layout');
    var url = document.getElementById('urlInput');
    var urlLabel = document.getElementById('urlLabel');
    var urlHelp = document.getElementById('urlHelp');
    var port = document.getElementById('portField');
    var http = document.getElementById('httpRules');
    var keyword = document.getElementById('keyword');
    var kwOptions = document.getElementById('keywordOptions');
    var name = document.getElementById('name');
    var pvName = document.getElementById('pvName');
    var pvMeta = document.getElementById('pvMeta');
    var pvUrl = document.getElementById('pvUrl');
    var copy = {
        http: ['URL', 'https://example.com', 'The full address, including https://', 'Website check'],
        tcp: ['Hostname', 'example.com', 'Hostname or IP address to connect to', 'TCP port check'],
        ssl: ['Hostname', 'example.com', 'We connect on port 443 and verify the certificate', 'SSL certificate check']
    };

    function current(nameAttr) {
        var el = form.querySelector('input[name="' + nameAttr + '"]:checked');
        return el ? el.value : null;
    }

    function update() {
        var type = current('type') || 'http';
        var c = copy[type];
        urlLabel.textContent = c[0];
        url.placeholder = c[1];
        urlHelp.textContent = c[2];
        port.classList.toggle('is-closed', type !== 'tcp');
        http.hidden = type !== 'http';
        kwOptions.classList.toggle('is-closed', keyword.value.trim() === '');
        document.getElementById('port').required = type === 'tcp';
        var every = form.querySelector('input[name="interval_seconds"]:checked');
        var everyLabel = every ? every.nextElementSibling.textContent.trim() : '';
        pvName.textContent = name.value || 'Untitled monitor';
        pvMeta.textContent = c[3] + (everyLabel ? ' · every ' + everyLabel : '');
        var portVal = document.getElementById('port').value;
        pvUrl.textContent = (url.value || c[1]) + (type === 'tcp' && portVal ? ':' + portVal : '');
    }

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
});
</script>
