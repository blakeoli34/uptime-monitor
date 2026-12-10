<?php
use Core\Time;

$typeIcon = ['http' => 'globe', 'tcp' => 'plug', 'ssl' => 'lock'];
$counts = ['all' => count($monitors), 'up' => 0, 'down' => 0];
$activeCount = count(array_filter($monitors, fn($m) => $m['active']));
foreach ($monitors as $m) {
    if ($m['current_status'] === null || !$m['active']) continue;
    $counts[$m['current_status'] ? 'up' : 'down']++;
}
$intervalLabel = function ($s) {
    $s = (int)$s;
    return $s % 60 === 0 ? ($s / 60) . ' min' : $s . 's';
};
?>
<div class="page-head" data-reveal>
    <div>
        <span class="eyebrow"><?= icon('monitor', 'icon-sm') ?> Monitors</span>
        <h1>Everything you watch</h1>
        <p><?= $activeCount ?> active monitor<?= $activeCount === 1 ? '' : 's' ?><?= $activeCount < $counts['all'] ? ' (' . ($counts['all'] - $activeCount) . ' paused)' : '' ?>, <?= $counts['down'] ? '<strong style="color:var(--down)">' . $counts['down'] . ' down</strong>' : 'all operational' ?>.</p>
    </div>
    <div class="actions">
        <a href="/monitors/add" class="btn btn--primary"><?= icon('plus') ?> Add monitor</a>
    </div>
</div>

<?php if (empty($monitors)): ?>
    <div class="card empty" data-reveal>
        <div class="empty-art"><?= icon('monitor', 'icon-lg') ?></div>
        <h3>No monitors yet</h3>
        <p>Add a website, TCP port or SSL certificate and we’ll start checking it right away.</p>
        <a href="/monitors/add" class="btn btn--primary" style="margin-top:8px"><?= icon('plus') ?> Create your first monitor</a>
    </div>
<?php else: ?>
    <div class="toolbar" data-reveal style="--d:1">
        <label class="input-icon">
            <span class="sr-only">Search monitors</span>
            <?= icon('search') ?>
            <input class="input" type="search" placeholder="Search by name or URL…" data-filter-search>
        </label>
        <div class="filters" role="group" aria-label="Filter by status">
            <button class="is-active" data-filter="all" aria-pressed="true">All <span class="count"><?= $counts['all'] ?></span></button>
            <button data-filter="up" aria-pressed="false"><span class="dot" style="width:7px;height:7px;box-shadow:none"></span>Up <span class="count"><?= $counts['up'] ?></span></button>
            <button data-filter="down" aria-pressed="false"><span class="dot dot--down" style="width:7px;height:7px;box-shadow:none"></span>Down <span class="count"><?= $counts['down'] ?></span></button>
        </div>
    </div>

    <div class="card-grid" data-filter-root>
        <?php foreach ($monitors as $i => $monitor):
            $known = $monitor['current_status'] !== null;
            $isUp = (bool)$monitor['current_status'];
            $inMaint = $monitor['active'] && $monitor['in_maintenance'];
            $statusKey = !$monitor['active'] ? 'paused' : ($inMaint ? 'up' : (!$known ? 'pending' : ($isUp ? 'up' : 'down')));
            $known = $known && $monitor['active']; // paused monitors show no live state
            $since = $monitor['status_since'] ?: $monitor['created_at'];
            $isHttp = $monitor['type'] === 'http';
            $display = $monitor['type'] === 'tcp' ? $monitor['url'] . ':' . $monitor['port'] : $monitor['url'];
        ?>
        <article class="card card--interactive m-card <?= $inMaint ? 'is-maint' : ($known && !$isUp ? 'is-down' : '') ?>"
                 data-status="<?= $statusKey ?>"
                 data-search="<?= e(mb_strtolower($monitor['name'] . ' ' . $display)) ?>"
                 data-reveal style="--d: <?= min($i, 10) ?>">
            <div class="m-head">
                <span class="m-status-icon <?= $known && !$isUp ? 'is-down' : '' ?>">
                    <span class="dot dot--lg <?= !$known ? 'dot--none' : ($isUp ? '' : 'dot--down') ?>"></span>
                </span>
                <div class="m-title">
                    <h3><a href="/monitors/<?= (int)$monitor['id'] ?>" class="m-link"><?= e($monitor['name']) ?></a></h3>
                    <?php if ($isHttp): ?>
                        <a class="m-url" href="<?= e($monitor['url']) ?>" target="_blank" rel="noopener"><span><?= e(preg_replace('#^https?://#', '', $display)) ?></span><?= icon('external', 'icon-sm') ?></a>
                    <?php else: ?>
                        <span class="m-url"><span><?= e($display) ?></span></span>
                    <?php endif; ?>
                </div>
                <div class="menu-wrap">
                    <button class="btn btn--ghost btn--icon" data-menu-toggle aria-haspopup="true" aria-expanded="false" aria-label="Actions for <?= e($monitor['name']) ?>"><?= icon('dots') ?></button>
                    <div class="menu" role="menu">
                        <a href="/monitors/<?= (int)$monitor['id'] ?>" role="menuitem"><?= icon('monitor', 'icon-sm') ?> View details</a>
                        <a href="/monitors/<?= (int)$monitor['id'] ?>/edit" role="menuitem"><?= icon('edit', 'icon-sm') ?> Edit monitor</a>
                        <?php if ($isHttp): ?>
                            <a href="<?= e($monitor['url']) ?>" target="_blank" rel="noopener" role="menuitem"><?= icon('external', 'icon-sm') ?> Open site</a>
                        <?php endif; ?>
                        <hr>
                        <button class="danger" role="menuitem"
                                data-confirm-delete="<?= e($monitor['name']) ?>"
                                data-action="/monitors/<?= (int)$monitor['id'] ?>/delete"><?= icon('trash', 'icon-sm') ?> Delete</button>
                    </div>
                </div>
            </div>

            <div>
                <?php if (!$monitor['active']): ?>
                    <span class="pill"><span class="dot dot--none"></span>Paused</span>
                <?php elseif ($inMaint): ?>
                    <span class="pill pill--warn"><span class="dot dot--warn"></span>Under maintenance</span>
                <?php elseif (!$known): ?>
                    <span class="pill"><span class="dot dot--none"></span>Waiting for first check</span>
                <?php elseif ($isUp): ?>
                    <span class="pill pill--up"><span class="dot"></span>Up for <?= Time::since($since) ?></span>
                <?php else: ?>
                    <span class="pill pill--down"><span class="dot dot--down"></span>Down for <?= Time::since($since, false) ?></span>
                <?php endif; ?>
                <?php if ($known && !$isUp && !empty($monitor['latest_error'])): ?>
                    <p class="mono muted" style="margin-top:8px;font-size:12px"><?= e($monitor['latest_error']) ?></p>
                <?php endif; ?>
            </div>

            <div class="m-metrics">
                <div>
                    <small>Response</small>
                    <strong><?= $monitor['last_response_time'] !== null ? (int)$monitor['last_response_time'] . 'ms' : '—' ?></strong>
                </div>
                <div>
                    <?php $tracked = count(array_filter($monitor['history'], fn($d) => $d['state'] !== 'before')); ?>
                    <small><?= $tracked < 30 ? $tracked . ($tracked === 1 ? ' day' : ' days') : '30 days' ?></small>
                    <strong class="pct--<?= uptime_tone($monitor['uptime_30d']) ?>"><?= $monitor['uptime_30d'] !== null ? number_format($monitor['uptime_30d'], 2) . '%' : '—' ?></strong>
                </div>
                <div>
                    <small>Every</small>
                    <strong><?= $intervalLabel($monitor['interval_seconds']) ?></strong>
                </div>
            </div>

            <div>
                <?php
                    $series = $monitor['history'];
                    $barsClass = 'bars--sm';
                    $barsLabel = 'Daily uptime, last 30 days';
                    $mobileDays = null;
                    require __DIR__ . '/../partials/uptime-bars.php';
                ?>
            </div>

            <div class="m-foot">
                <span class="chip"><?= icon($typeIcon[$monitor['type']] ?? 'globe', 'icon-sm') ?> <?= strtoupper(e($monitor['type'])) ?></span>
                <span>
                    <?php if ((int)$monitor['channel_count'] > 0): ?><span data-tip="Alerts on" data-tip-sub="<?= (int)$monitor['channel_count'] ?> channel<?= (int)$monitor['channel_count'] === 1 ? '' : 's' ?>" style="display:inline-flex;vertical-align:middle;margin-right:8px"><?= icon('webhook', 'icon-sm') ?></span><?php endif; ?>
                    <?= $monitor['last_checked'] ? 'Checked ' . Time::since($monitor['last_checked']) . ($monitor['last_checked'] && Time::secondsSince($monitor['last_checked']) >= 30 ? ' ago' : '') : 'Never checked' ?>
                </span>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <div class="card empty" data-filter-empty hidden style="margin-top:18px">
        <div class="empty-art"><?= icon('search', 'icon-lg') ?></div>
        <h3>No matches</h3>
        <p>No monitors match that search or filter.</p>
    </div>
<?php endif; ?>

<?php $deleteDetail = 'Its check history and incidents are removed too. This can’t be undone.'; require __DIR__ . '/../partials/delete-modal.php'; ?>
