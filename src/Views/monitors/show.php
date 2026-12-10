<?php
use Core\Time;

$id = (int)$monitor['id'];
$isActive = (bool)$monitor['active'];
$known = $monitor['current_status'] !== null;
$isUp = (bool)$monitor['current_status'];
$state = !$isActive ? 'paused' : ($inMaintenance ? 'maintenance' : (!$known ? 'pending' : ($isUp ? 'up' : 'down')));
$display = $monitor['type'] === 'tcp' ? $monitor['url'] . ':' . $monitor['port'] : $monitor['url'];
$typeLabel = ['http' => 'Website', 'tcp' => 'TCP port', 'ssl' => 'SSL certificate'][$monitor['type']] ?? $monitor['type'];
$typeIcon = ['http' => 'globe', 'tcp' => 'plug', 'ssl' => 'lock'][$monitor['type']] ?? 'globe';
$since = $monitor['status_since'] ?: $monitor['created_at'];
$tone = ['down' => 'is-down', 'maintenance' => 'is-maint', 'paused' => 'is-paused', 'pending' => 'is-paused'][$state] ?? '';
$intervalLabel = $monitor['interval_seconds'] % 60 === 0 ? ($monitor['interval_seconds'] / 60) . ' min' : $monitor['interval_seconds'] . 's';
$sslDays = $monitor['ssl_expires_at'] ? (int)floor((Time::fromDb($monitor['ssl_expires_at'])->getTimestamp() - time()) / 86400) : null;
$openNotices = array_values(array_filter($notices, fn($n) => $n['resolved_at'] === null));
$activeWindows = array_values(array_filter($maintenance, fn($w) => (int)$w['is_active'] === 1));
$upcomingWindows = array_values(array_filter($maintenance, fn($w) => (int)$w['is_upcoming'] === 1));
$pastWindows = array_values(array_filter($maintenance, fn($w) => !(int)$w['is_active'] && !(int)$w['is_upcoming']));
$severity = [
    'info' => ['label' => 'Info', 'class' => ''],
    'minor' => ['label' => 'Minor issue', 'class' => 'pill--warn'],
    'major' => ['label' => 'Major issue', 'class' => 'pill--down'],
];
$durations = [30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 480 => '8 hours', 1440 => '24 hours'];
$fmtWindow = function (array $w): string {
    $start = Time::fromDb($w['starts_at'])->setTimezone(Time::tz());
    $end = Time::fromDb($w['ends_at'])->setTimezone(Time::tz());
    $sameDay = $start->format('Y-m-d') === $end->format('Y-m-d');
    return $start->format('M j, g:ia') . ' – ' . $end->format($sameDay ? 'g:ia T' : 'M j, g:ia T');
};
?>
<div class="page-head" data-reveal>
    <div style="min-width:0">
        <a href="/monitors" class="back-link"><?= icon('arrow-left', 'icon-sm') ?> All monitors</a>
        <h1 class="mon-title"><?= e($monitor['name']) ?></h1>
        <p class="mon-sub">
            <span class="chip"><?= icon($typeIcon, 'icon-sm') ?> <?= e($typeLabel) ?></span>
            <?php if ($monitor['type'] === 'http'): ?>
                <a class="mono" href="<?= e($monitor['url']) ?>" target="_blank" rel="noopener"><?= e(preg_replace('#^https?://#', '', $display)) ?> <?= icon('external', 'icon-sm') ?></a>
            <?php else: ?>
                <span class="mono"><?= e($display) ?></span>
            <?php endif; ?>
        </p>
    </div>
    <div class="actions">
        <?php if ($isActive): ?>
            <button type="button" class="btn" data-check-now="/monitors/<?= $id ?>/check"><?= icon('refresh', 'icon-sm') ?> <span>Check now</span></button>
        <?php endif; ?>
        <a href="/monitors/<?= $id ?>/edit" class="btn"><?= icon('edit', 'icon-sm') ?> Edit</a>
        <form method="POST" action="/monitors/<?= $id ?>/toggle">
            <?= \Core\CSRF::getFormField() ?>
            <button class="btn"><?= icon($isActive ? 'pause' : 'play', 'icon-sm') ?> <?= $isActive ? 'Pause' : 'Resume' ?></button>
        </form>
        <div class="menu-wrap">
            <button class="btn btn--icon" data-menu-toggle aria-haspopup="true" aria-expanded="false" aria-label="More actions"><?= icon('dots') ?></button>
            <div class="menu" role="menu">
                <a href="#maintenance" role="menuitem" data-open-details="maintForm"><?= icon('wrench', 'icon-sm') ?> Schedule maintenance</a>
                <a href="#notices" role="menuitem" data-open-details="noticeForm"><?= icon('megaphone', 'icon-sm') ?> Post a notice</a>
                <hr>
                <button class="danger" role="menuitem"
                        data-confirm-delete="<?= e($monitor['name']) ?>"
                        data-action="/monitors/<?= $id ?>/delete"><?= icon('trash', 'icon-sm') ?> Delete monitor</button>
            </div>
        </div>
    </div>
</div>

<section class="mon-status card <?= $tone ?>" data-reveal style="--d:1">
    <div class="mon-status-main">
        <span class="mon-orb"><span class="dot dot--lg <?= $state === 'down' ? 'dot--down' : ($state === 'maintenance' ? 'dot--warn' : (in_array($state, ['paused', 'pending'], true) ? 'dot--none' : '')) ?>"></span></span>
        <div>
            <strong>
                <?php if ($state === 'paused'): ?>Paused
                <?php elseif ($state === 'maintenance'): ?>Under maintenance
                <?php elseif ($state === 'pending'): ?>Waiting for the first check
                <?php elseif ($state === 'up'): ?>Up for <?= Time::since($since) ?>
                <?php else: ?>Down for <?= Time::since($since, false) ?>
                <?php endif; ?>
            </strong>
            <span>
                <?php if ($state === 'paused'): ?>
                    Checks are stopped. History is kept.
                <?php elseif ($state === 'maintenance'): ?>
                    <?= e($activeWindows[0]['title'] ?? '') ?> · until <?= Time::format($activeWindows[0]['ends_at'] ?? null, 'M j, g:ia T') ?>. Failures don’t count and no alerts go out.
                <?php elseif (!empty($monitor['failing_since']) && $isUp): ?>
                    Failing checks since <?= Time::format($monitor['failing_since'], 'g:i:sa') ?>. It becomes an incident after 2 minutes.
                <?php elseif ($monitor['last_check_time']): ?>
                    Last checked <?= Time::since($monitor['last_check_time']) ?><?= Time::secondsSince($monitor['last_check_time']) >= 30 ? ' ago' : '' ?> · every <?= $intervalLabel ?>
                <?php endif; ?>
            </span>
        </div>
    </div>
    <?php if ($known && $isActive): ?>
        <div class="mon-status-side">
            <?php if (!empty($monitor['last_error_message']) && (!$isUp || !empty($monitor['failing_since']))): ?>
                <span class="mono mon-error"><?= e($monitor['last_error_message']) ?></span>
            <?php endif; ?>
            <span class="mon-rt"><strong><?= $monitor['last_response_time'] !== null ? (int)$monitor['last_response_time'] : '—' ?></strong> ms</span>
        </div>
    <?php endif; ?>
</section>

<?php if ($openNotices): ?>
    <div class="notice-strip" data-reveal style="--d:2">
        <?= icon('megaphone', 'icon-sm') ?>
        <span><strong><?= e($openNotices[0]['title']) ?></strong><?= count($openNotices) > 1 ? ' and ' . (count($openNotices) - 1) . ' more' : '' ?> · shown on <?= count($statusPages) ?> status page<?= count($statusPages) === 1 ? '' : 's' ?></span>
        <a href="#notices">Manage</a>
    </div>
<?php endif; ?>

<div class="stats">
    <?php foreach (['24h' => '24 hours', '7d' => '7 days', '30d' => '30 days', '90d' => '90 days'] as $key => $label):
        $u = $stats[$key]['uptime']; ?>
        <div class="card stat" data-reveal style="--d:<?= array_search($key, ['24h', '7d', '30d', '90d']) + 2 ?>">
            <div class="stat-head">Uptime · <?= $label ?></div>
            <div class="stat-value pct--<?= uptime_tone($u) ?>">
                <?php if ($u === null): ?>—<?php else: ?><span data-count="<?= number_format($u, 2, '.', '') ?>" data-decimals="2"><?= number_format($u, 2) ?></span><small>%</small><?php endif; ?>
            </div>
            <p class="stat-foot"><?= $stats[$key]['response'] !== null ? 'Avg ' . $stats[$key]['response'] . ' ms' : ($key === '90d' ? 'Daily average' : 'No checks yet') ?></p>
        </div>
    <?php endforeach; ?>
</div>

<section class="card card-pad" data-reveal style="--d:3">
    <div class="card-title">
        <h2>Response time</h2>
        <div class="filters" role="tablist" aria-label="Chart range" data-rt-range>
            <button class="is-active" data-range="24h" aria-pressed="true">24h</button>
            <button data-range="7d" aria-pressed="false">7 days</button>
            <button data-range="30d" aria-pressed="false">30 days</button>
        </div>
    </div>
    <div class="rt-chart" data-rt-chart>
        <script type="application/json"><?= json_encode($points, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
        <p class="muted rt-empty" hidden>Response times appear here after the first hour of checks.</p>
    </div>
    <div class="rt-legend">
        <span><i class="sw sw-line"></i> Average</span>
        <span><i class="sw sw-band"></i> Min – max</span>
        <span><i class="sw sw-fail"></i> Failed checks</span>
    </div>
</section>

<section class="card card-pad" data-reveal style="--d:2;margin-top:20px">
    <div class="card-title">
        <h2>90-day history</h2>
        <span class="chip"><?= $history['average'] !== null ? number_format($history['average'], 2) . '% average' : 'No data yet' ?></span>
    </div>
    <?php
        $series = $history['series'];
        $barsClass = 'bars--90';
        $barsLabel = 'Daily uptime, last 90 days';
        $mobileDays = 45;
        require __DIR__ . '/../partials/uptime-bars.php';
    ?>
    <div class="bars-legend">
        <span><span class="full">90 days ago</span><span class="short">45 days ago</span></span>
        <span>Today</span>
    </div>
</section>

<div class="grid-2" style="margin-top:20px">
    <section class="card card-pad" data-reveal id="incidents">
        <div class="card-title">
            <h2>Incidents</h2>
            <span class="chip"><?= count($incidents) ?><?= count($incidents) >= 50 ? '+' : '' ?></span>
        </div>
        <?php if (!$incidents): ?>
            <div class="sp-empty"><span class="tl-node"><?= icon('check') ?></span><span>No incidents recorded. Nice.</span></div>
        <?php else: ?>
            <div class="timeline">
                <?php foreach ($incidents as $i => $incident): $open = empty($incident['ended_at']); ?>
                    <?php if ($i === 8): ?>
                        </div>
                        <details class="more-list">
                            <summary class="link-btn">Show <?= count($incidents) - 8 ?> older incident<?= count($incidents) - 8 === 1 ? '' : 's' ?></summary>
                            <div class="timeline">
                    <?php endif; ?>
                    <div class="tl-item">
                        <span class="tl-node <?= $open ? 'is-open' : '' ?>"><?= icon($open ? 'alert' : 'check') ?></span>
                        <div class="tl-body">
                            <div class="tl-top">
                                <strong><?= $open ? 'Ongoing outage' : 'Outage' ?></strong>
                                <time datetime="<?= e(Time::iso($incident['started_at'])) ?>"><?= Time::format($incident['started_at'], 'M j, Y · g:ia') ?></time>
                            </div>
                            <div class="tl-meta">
                                <?php if ($open): ?>
                                    <span class="pill pill--down"><span class="dot dot--down"></span><?= Time::duration($incident['duration_seconds'], false) ?> so far</span>
                                <?php else: ?>
                                    <span class="pill pill--up">Lasted <?= Time::duration($incident['duration_seconds'], false) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($incident['error_message'])): ?><span class="mono"><?= e($incident['error_message']) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($incidents) > 8): ?></details><?php endif; ?>
        <?php endif; ?>
    </section>

    <aside class="card card-pad" data-reveal style="--d:1">
        <div class="card-title"><h2>Details</h2></div>
        <dl class="kv">
            <div><dt>Checks</dt><dd><?= e($typeLabel) ?> · every <?= $intervalLabel ?></dd></div>
            <?php if ($monitor['type'] === 'http'): ?>
                <div><dt>Counts as up</dt><dd><?= $monitor['expected_status_code'] ? 'HTTP ' . (int)$monitor['expected_status_code'] : 'Any 2xx or 3xx' ?></dd></div>
                <div><dt>Keyword</dt><dd><?php if ($monitor['keyword']): ?><span class="mono">“<?= e($monitor['keyword']) ?>”</span> <?= $monitor['keyword_mode'] === 'absent' ? 'must not appear' : 'must appear' ?><?= $monitor['keyword_case_sensitive'] ? ' (case-sensitive)' : '' ?><?php else: ?><span class="muted">None</span><?php endif; ?></dd></div>
            <?php endif; ?>
            <div>
                <dt>SSL certificate</dt>
                <dd>
                    <?php if ($monitor['ssl_expires_at']): ?>
                        <span class="pill <?= $sslDays < 0 ? 'pill--down' : ($sslDays <= 7 ? 'pill--down' : ($sslDays <= 21 ? 'pill--warn' : 'pill--up')) ?>">
                            <?= $sslDays < 0 ? 'Expired' : 'Expires in ' . $sslDays . ' day' . ($sslDays === 1 ? '' : 's') ?>
                        </span>
                        <span class="muted" style="display:block;font-size:12.5px;margin-top:4px"><?= Time::format($monitor['ssl_expires_at'], 'M j, Y') ?><?= $monitor['ssl_issuer'] ? ' · ' . e($monitor['ssl_issuer']) : '' ?></span>
                    <?php elseif ($monitor['type'] === 'tcp' || stripos($monitor['url'], 'https://') !== 0 && $monitor['type'] !== 'ssl'): ?>
                        <span class="muted">Not applicable</span>
                    <?php else: ?>
                        <span class="muted">Checked within a few hours</span>
                    <?php endif; ?>
                </dd>
            </div>
            <div>
                <dt>Alerts</dt>
                <dd>
                    <?php if ($channels): ?>
                        <?php foreach ($channels as $ch): ?><span class="chip"><?= icon($ch['type'] === 'email' ? 'mail' : 'webhook', 'icon-sm') ?> <?= e($ch['name']) ?></span> <?php endforeach; ?>
                    <?php else: ?>
                        <span class="muted">No channels · <a href="/monitors/<?= $id ?>/edit">add one</a></span>
                    <?php endif; ?>
                </dd>
            </div>
            <div>
                <dt>Status pages</dt>
                <dd>
                    <?php if ($statusPages): ?>
                        <?php foreach ($statusPages as $sp): ?><a class="chip" href="/status/<?= e($sp['slug']) ?>" target="_blank" rel="noopener"><?= e($sp['name']) ?></a> <?php endforeach; ?>
                    <?php else: ?>
                        <span class="muted">Not on any status page</span>
                    <?php endif; ?>
                </dd>
            </div>
            <div><dt>Created</dt><dd><?= Time::format($monitor['created_at'], 'M j, Y') ?><?= $monitor['created_by_name'] ? ' by ' . e($monitor['created_by_name']) : '' ?></dd></div>
        </dl>
    </aside>
</div>

<section class="card card-pad" data-reveal style="margin-top:20px" id="notices">
    <div class="card-title">
        <div>
            <h2>Notices</h2>
            <p class="muted" style="font-size:13.5px;margin-top:4px">Public updates shown on <?= $statusPages ? 'every status page that lists this monitor' : 'status pages once this monitor is added to one' ?>.</p>
        </div>
    </div>

    <details class="inline-form" id="noticeForm" <?= !$notices ? '' : '' ?>>
        <summary class="btn btn--sm"><?= icon('plus', 'icon-sm') ?> Post a notice</summary>
        <form method="POST" action="/monitors/<?= $id ?>/notices" class="form-grid">
            <?= \Core\CSRF::getFormField() ?>
            <div class="seg seg--compact" role="radiogroup" aria-label="Severity">
                <?php foreach ($severity as $key => $s): ?>
                    <input type="radio" name="severity" id="sev-<?= $key ?>" value="<?= $key ?>" <?= $key === 'info' ? 'checked' : '' ?>>
                    <label for="sev-<?= $key ?>"><strong><?= $s['label'] ?></strong></label>
                <?php endforeach; ?>
            </div>
            <div class="field">
                <label class="label" for="nTitle">Headline</label>
                <input class="input" id="nTitle" name="title" maxlength="255" required placeholder="Checkout is slower than usual">
            </div>
            <div class="field">
                <label class="label" for="nBody">Details <span class="opt">(optional)</span></label>
                <textarea class="textarea" id="nBody" name="body" rows="3" maxlength="5000" placeholder="We’re looking into it and will post an update within the hour."></textarea>
            </div>
            <div class="form-actions" style="margin:0"><button class="btn btn--primary"><?= icon('megaphone', 'icon-sm') ?> Post notice</button></div>
        </form>
    </details>

    <?php if ($notices): ?>
        <div class="item-list">
            <?php foreach ($notices as $n): $resolved = $n['resolved_at'] !== null; $nid = (int)$n['id']; ?>
                <article class="item <?= $resolved ? 'is-muted' : '' ?>">
                    <div class="item-main">
                        <div class="item-top">
                            <span class="pill <?= $resolved ? 'pill--up' : $severity[$n['severity']]['class'] ?>"><?= $resolved ? 'Resolved' : $severity[$n['severity']]['label'] ?></span>
                            <strong><?= e($n['title']) ?></strong>
                        </div>
                        <?php if ($n['body']): ?><p class="item-body"><?= nl2br(e($n['body'])) ?></p><?php endif; ?>
                        <p class="item-meta">Posted <?= Time::format($n['created_at'], 'M j, g:ia') ?><?= $n['created_by_name'] ? ' by ' . e($n['created_by_name']) : '' ?><?= $resolved ? ' · resolved ' . Time::format($n['resolved_at'], 'M j, g:ia') : '' ?></p>
                        <details class="inline-form">
                            <summary class="link-btn">Edit</summary>
                            <form method="POST" action="/notices/<?= $nid ?>/edit" class="form-grid">
                                <?= \Core\CSRF::getFormField() ?>
                                <div class="seg seg--compact" role="radiogroup" aria-label="Severity">
                                    <?php foreach ($severity as $key => $s): ?>
                                        <input type="radio" name="severity" id="sev-<?= $nid ?>-<?= $key ?>" value="<?= $key ?>" <?= $n['severity'] === $key ? 'checked' : '' ?>>
                                        <label for="sev-<?= $nid ?>-<?= $key ?>"><strong><?= $s['label'] ?></strong></label>
                                    <?php endforeach; ?>
                                </div>
                                <input class="input" name="title" maxlength="255" required value="<?= e($n['title']) ?>" aria-label="Headline">
                                <textarea class="textarea" name="body" rows="3" maxlength="5000" aria-label="Details"><?= e($n['body']) ?></textarea>
                                <div class="form-actions" style="margin:0"><button class="btn btn--primary btn--sm">Save</button></div>
                            </form>
                        </details>
                    </div>
                    <div class="item-actions">
                        <form method="POST" action="/notices/<?= $nid ?>/resolve">
                            <?= \Core\CSRF::getFormField() ?>
                            <button class="btn btn--sm"><?= icon($resolved ? 'refresh' : 'check', 'icon-sm') ?> <?= $resolved ? 'Reopen' : 'Resolve' ?></button>
                        </form>
                        <button class="btn btn--ghost btn--icon btn--sm" data-confirm-delete="this notice" data-action="/notices/<?= $nid ?>/delete" aria-label="Delete notice"><?= icon('trash', 'icon-sm') ?></button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="muted" style="font-size:14px;margin-top:14px">No notices. Post one to tell visitors about a known issue or planned work.</p>
    <?php endif; ?>
</section>

<section class="card card-pad" data-reveal style="margin-top:20px" id="maintenance">
    <div class="card-title">
        <div>
            <h2>Maintenance</h2>
            <p class="muted" style="font-size:13.5px;margin-top:4px">During a window, failed checks don’t count toward uptime and no down alerts are sent. Status pages show it as maintenance.</p>
        </div>
    </div>

    <details class="inline-form" id="maintForm">
        <summary class="btn btn--sm"><?= icon('plus', 'icon-sm') ?> Schedule maintenance</summary>
        <form method="POST" action="/monitors/<?= $id ?>/maintenance" class="form-grid" data-maint-form>
            <?= \Core\CSRF::getFormField() ?>
            <div class="field">
                <label class="label" for="mTitle">What’s happening?</label>
                <input class="input" id="mTitle" name="title" maxlength="255" required placeholder="Server upgrade">
            </div>
            <div class="seg seg--compact" role="radiogroup" aria-label="Start">
                <input type="radio" name="start_mode" id="ms-now" value="now" checked>
                <label for="ms-now"><strong>Start now</strong></label>
                <input type="radio" name="start_mode" id="ms-later" value="later">
                <label for="ms-later"><strong>Schedule for later</strong></label>
            </div>
            <div class="grid-fields">
                <div class="field" data-when="later" hidden>
                    <label class="label" for="mStart">Starts (<?= Time::tzLabel() ?>)</label>
                    <input class="input" type="datetime-local" id="mStart" name="starts_at" value="<?= e((new DateTimeImmutable('+1 hour', Time::tz()))->format('Y-m-d\TH:00')) ?>">
                </div>
                <div class="field">
                    <label class="label" for="mDur">Lasts</label>
                    <select class="select" id="mDur" name="duration_minutes">
                        <?php foreach ($durations as $m => $label): ?>
                            <option value="<?= $m ?>" <?= $m === 60 ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                        <option value="0">Until a set time…</option>
                    </select>
                </div>
                <div class="field" data-when="custom" hidden>
                    <label class="label" for="mEnd">Ends (<?= Time::tzLabel() ?>)</label>
                    <input class="input" type="datetime-local" id="mEnd" name="ends_at">
                </div>
            </div>
            <div class="field">
                <label class="label" for="mNotes">Notes <span class="opt">(optional, internal)</span></label>
                <textarea class="textarea" id="mNotes" name="notes" rows="2" maxlength="2000"></textarea>
            </div>
            <div class="form-actions" style="margin:0"><button class="btn btn--primary"><?= icon('wrench', 'icon-sm') ?> Save window</button></div>
        </form>
    </details>

    <?php if ($maintenance): ?>
        <div class="item-list">
            <?php foreach (array_merge($activeWindows, $upcomingWindows, $pastWindows) as $w):
                $wid = (int)$w['id'];
                $isActiveWindow = (int)$w['is_active'] === 1;
                $isUpcoming = (int)$w['is_upcoming'] === 1; ?>
                <article class="item <?= !$isActiveWindow && !$isUpcoming ? 'is-muted' : '' ?>">
                    <div class="item-main">
                        <div class="item-top">
                            <span class="pill <?= $isActiveWindow ? 'pill--warn' : '' ?>"><?= $isActiveWindow ? 'In progress' : ($isUpcoming ? 'Upcoming' : 'Finished') ?></span>
                            <strong><?= e($w['title']) ?></strong>
                        </div>
                        <p class="item-meta"><?= icon('calendar', 'icon-sm') ?> <?= e($fmtWindow($w)) ?><?= $w['created_by_name'] ? ' · by ' . e($w['created_by_name']) : '' ?></p>
                        <?php if ($w['notes']): ?><p class="item-body"><?= nl2br(e($w['notes'])) ?></p><?php endif; ?>
                    </div>
                    <div class="item-actions">
                        <?php if ($isActiveWindow): ?>
                            <form method="POST" action="/maintenance/<?= $wid ?>/end">
                                <?= \Core\CSRF::getFormField() ?>
                                <button class="btn btn--sm"><?= icon('check', 'icon-sm') ?> End now</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($isActiveWindow || $isUpcoming): ?>
                            <button class="btn btn--ghost btn--icon btn--sm" data-confirm-delete="<?= e($w['title']) ?>" data-action="/maintenance/<?= $wid ?>/delete" aria-label="Remove window"><?= icon('trash', 'icon-sm') ?></button>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="muted" style="font-size:14px;margin-top:14px">No maintenance in the last 30 days or coming up.</p>
    <?php endif; ?>
</section>

<?php $deleteDetail = 'This can’t be undone.'; require __DIR__ . '/../partials/delete-modal.php'; ?>
