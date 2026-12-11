<?php
use Core\Time;

$total = count($monitors);
$downList = array_values(array_filter($monitors, fn($m) => !$m['current_status'] && !$m['maintenance']));
$maintCount = count(array_filter($monitors, fn($m) => $m['maintenance']));
$openNotices = array_values(array_filter($notices, fn($n) => $n['resolved_at'] === null));
$resolvedNotices = array_values(array_filter($notices, fn($n) => $n['resolved_at'] !== null));
$upcoming = array_values(array_filter($maintenance, fn($w) => !(int)$w['is_active']));
$activeMaint = array_values(array_filter($maintenance, fn($w) => (int)$w['is_active']));
$fmtWindow = function (array $w): string {
    $start = Time::fromDb($w['starts_at'])->setTimezone(Time::tz());
    $end = Time::fromDb($w['ends_at'])->setTimezone(Time::tz());
    $sameDay = $start->format('Y-m-d') === $end->format('Y-m-d');
    return $start->format('M j, g:ia') . ' – ' . $end->format($sameDay ? 'g:ia T' : 'M j, g:ia T');
};
$sevIcon = ['info' => 'info', 'minor' => 'alert', 'major' => 'alert'];
$downCount = count($downList);
$tone = $allUp ? '' : ($partialOutage ? 'is-warn' : 'is-down');
$overall = $total ? array_sum(array_column($monitors, 'total_uptime')) / $total : 100;
$openIncidents = count(array_filter($incidents, fn($i) => empty($i['ended_at'])));

if ($allUp && $maintCount > 0) {
    $headline = 'Scheduled maintenance';
    $lead = 'Planned work is underway on ' . implode(', ', array_map(fn($m) => $m['name'], array_slice(array_values(array_filter($monitors, fn($m) => $m['maintenance'])), 0, 3)))
        . ($maintCount > 3 ? ' and ' . ($maintCount - 3) . ' more' : '') . '. Everything else is running normally.';
} elseif ($allUp) {
    $headline = 'All systems operational';
    $lead = 'Every service is up and responding normally.';
} elseif ($partialOutage) {
    $headline = $downCount === 1 ? 'Partial outage' : 'Some systems are down';
    $lead = 'We’re aware of an issue affecting ' . implode(', ', array_map(fn($m) => $m['name'], array_slice($downList, 0, 3)))
        . ($downCount > 3 ? ' and ' . ($downCount - 3) . ' more' : '') . '.';
} else {
    $headline = 'Major outage';
    $lead = 'All monitored services are currently unavailable. We’re on it.';
}
$appName = \Core\Config::get('app.name') ?: 'Uptime';
$showUptime = !empty($page['show_uptime']);
$showBars = !empty($page['show_bars']);
$showResponse = !empty($page['show_response_time']);
$showIncidents = !empty($page['show_incidents']);
$showErrors = !empty($page['show_error_details']);
$responses = array_filter(array_column($monitors, 'avg_response'), fn($v) => $v !== null);
$avgResponse = $responses ? (int)round(array_sum($responses) / count($responses)) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../layout/head.php'; ?>
    <meta name="description" content="<?= e($page['description'] ?: $headline) ?>">
</head>
<body>
<div class="sp">
    <header class="sp-top">
        <a class="brand" href="/status/<?= e($page['slug']) ?>">
            <img src="/images/uptime-logo.png" alt="">
            <strong><?= e($page['name']) ?></strong>
        </a>
        <div class="refresh" data-refresh="60" title="This page updates automatically">
            <svg viewBox="0 0 36 36" aria-hidden="true">
                <circle class="track" cx="18" cy="18" r="14" fill="none" stroke-width="4"/>
                <circle class="prog" cx="18" cy="18" r="14" fill="none" stroke-width="4"/>
            </svg>
            <span><span class="refresh-word">Live · </span><span data-refresh-label>60s</span></span>
        </div>
    </header>

    <div id="live">
        <section class="sp-hero <?= $tone ?>" data-reveal>
            <span class="blob blob-a"></span>
            <span class="blob blob-b"></span>
            <span class="grid-lines"></span>

            <div class="sp-hero-inner">
                <div class="orb" aria-hidden="true">
                    <span class="wave"></span><span class="wave"></span><span class="wave"></span>
                    <span class="core">
                        <?php if ($allUp): ?>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                        <?php else: ?>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v6"/><path d="M12 17h.01"/></svg>
                        <?php endif; ?>
                    </span>
                </div>
                <div>
                    <h1><?= e($headline) ?></h1>
                    <p class="lead"><?= e($lead) ?></p>
                </div>
            </div>

            <div class="sp-hero-stats">
                <?php if ($showUptime): ?>
                    <div>
                        <strong><span data-count="<?= number_format($overall, 2, '.', '') ?>" data-decimals="2"><?= number_format($overall, 2) ?></span>%</strong>
                        <span>Uptime · 90 days</span>
                    </div>
                <?php endif; ?>
                <div>
                    <strong><span data-count="<?= $total - $downCount ?>"><?= $total - $downCount ?></span>/<?= $total ?></strong>
                    <span>Services up</span>
                </div>
                <?php if ($showResponse && $avgResponse !== null): ?>
                    <div>
                        <strong><span data-count="<?= $avgResponse ?>"><?= $avgResponse ?></span><small>ms</small></strong>
                        <span>Avg response · 24h</span>
                    </div>
                <?php endif; ?>
                <?php if ($showIncidents): ?>
                    <div>
                        <strong data-count="<?= count($incidents) ?>"><?= count($incidents) ?></strong>
                        <span>Incidents · 30 days</span>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!empty($page['description'])): ?>
            <p class="sp-desc" data-reveal style="--d:1"><?= e($page['description']) ?></p>
        <?php endif; ?>

        <?php if ($openNotices || $activeMaint || $upcoming || $resolvedNotices): ?>
            <div class="sp-notices" data-reveal style="--d:1">
                <?php foreach ($openNotices as $n): ?>
                    <article class="sp-notice is-<?= e($n['severity']) ?>">
                        <span class="ic"><?= icon($sevIcon[$n['severity']] ?? 'info', 'icon-sm') ?></span>
                        <div>
                            <h3><?= e($n['title']) ?></h3>
                            <?php if ($n['body']): ?><p><?= nl2br(e($n['body'])) ?></p><?php endif; ?>
                            <small><?= e($n['monitor_name']) ?> · posted <?= Time::format($n['created_at'], 'M j, g:ia T') ?><?= $n['updated_at'] ? ' · updated ' . Time::format($n['updated_at'], 'g:ia') : '' ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php foreach (array_merge($activeMaint, $upcoming) as $w): $now = (int)$w['is_active'] === 1; ?>
                    <article class="sp-notice is-maint">
                        <span class="ic"><?= icon($now ? 'wrench' : 'calendar', 'icon-sm') ?></span>
                        <div>
                            <h3><?= $now ? 'Maintenance in progress' : 'Scheduled maintenance' ?>: <?= e($w['title']) ?></h3>
                            <p><?= e($w['monitor_name']) ?> · <?= e($fmtWindow($w)) ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php foreach ($resolvedNotices as $n): ?>
                    <article class="sp-notice is-resolved">
                        <span class="ic"><?= icon('check', 'icon-sm') ?></span>
                        <div>
                            <h3><?= e($n['title']) ?></h3>
                            <small><?= e($n['monitor_name']) ?> · resolved <?= Time::format($n['resolved_at'], 'M j, g:ia T') ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <section class="sp-section">
            <div class="sp-section-head" data-reveal style="--d:1">
                <h2>Services</h2>
                <span>Updated <?= e((new \DateTimeImmutable('now', Time::tz()))->format('g:i:s a T')) ?></span>
            </div>

            <div class="card sp-monitors" data-reveal style="--d:2">
                <?php foreach ($monitors as $monitor):
                    $isUp = (bool)$monitor['current_status'];
                    $isMaint = (bool)$monitor['maintenance'];
                    $uptime = (float)$monitor['total_uptime'];
                    $tracked = count(array_filter($monitor['daily_status'], fn($d) => $d['state'] !== 'before'));
                ?>
                <div class="sp-row">
                    <a class="sp-row-link" href="<?= e($base) ?>/monitors/<?= (int)$monitor['id'] ?>" aria-label="Details for <?= e($monitor['name']) ?>"></a>
                    <div class="sp-row-head">
                        <span class="dot dot--lg <?= $isMaint ? 'dot--warn' : ($isUp ? '' : 'dot--down') ?>"></span>
                        <div class="title">
                            <?php if (!empty($monitor['show_link']) && $monitor['type'] === 'http' && preg_match('#^https?://#i', (string)$monitor['url'])): ?>
                                <h3><a class="sp-link" href="<?= e($monitor['url']) ?>" target="_blank" rel="noopener"><?= e($monitor['name']) ?><?= icon('external', 'icon-sm') ?></a></h3>
                            <?php else: ?>
                                <h3><?= e($monitor['name']) ?></h3>
                            <?php endif; ?>
                            <?php if (!empty($monitor['public_description'])): ?>
                                <p class="sp-row-desc"><?= e($monitor['public_description']) ?></p>
                            <?php endif; ?>
                            <?php if ($isMaint): ?>
                                <p class="since">Under maintenance · until <?= Time::format($monitor['maintenance']['ends_at'], 'g:ia T') ?></p>
                            <?php else: ?>
                                <p class="since"><?= $isUp ? 'Operational' : 'Down' ?> · for <?= Time::since($monitor['status_since']) ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if ($showResponse && ($monitor['avg_response'] ?? null) !== null): ?>
                            <div class="uptime sp-rt">
                                <strong><?= number_format($monitor['avg_response']) ?><small>ms</small></strong>
                                <span>avg · 24h</span>
                            </div>
                        <?php endif; ?>
                        <?php if ($showUptime): ?>
                            <div class="uptime">
                                <strong class="pct--<?= uptime_tone($uptime) ?>"><?= number_format($uptime, 2) ?>%</strong>
                                <span><?= $tracked < 90 ? 'uptime · ' . $tracked . ($tracked === 1 ? ' day' : ' days') : 'uptime' ?></span>
                            </div>
                        <?php endif; ?>
                        <span class="sp-row-go" aria-hidden="true"><?= icon('chevron-right', 'icon-sm') ?></span>
                    </div>
                    <?php if ($showBars):
                        $series = $monitor['daily_status'];
                        $barsClass = 'bars--90';
                        $barsLabel = $monitor['name'] . ': ' . number_format($uptime, 2) . '% uptime over ' . ($tracked < 90 ? $tracked . ' days' : '90 days');
                        $mobileDays = 45;
                        require __DIR__ . '/../partials/uptime-bars.php';
                    ?>
                    <div class="bars-legend">
                        <span><span class="full">90 days ago</span><span class="short">45 days ago</span></span>
                        <span>Today</span>
                    </div>
                    <?php endif; ?>
                    <?php if ($monitor['notice']): ?>
                        <p class="row-note"><?= icon('megaphone', 'icon-sm') ?> <?= e($monitor['notice']['title']) ?></p>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <?php if ($showIncidents): ?>
        <section class="sp-section">
            <div class="sp-section-head" data-reveal>
                <h2>Incident history</h2>
                <span><?= $openIncidents ? $openIncidents . ' ongoing · ' : '' ?>Last 30 days</span>
            </div>
            <div class="card" data-reveal style="--d:1">
                <?php if (empty($incidents)): ?>
                    <div class="sp-empty">
                        <span class="tl-node"><?= icon('check') ?></span>
                        <span>No incidents in the last 30 days.</span>
                    </div>
                <?php else: ?>
                    <div class="timeline sp-incidents">
                        <?php foreach ($incidents as $incident):
                            $open = empty($incident['ended_at']); ?>
                            <div class="tl-item">
                                <span class="tl-node <?= $open ? 'is-open' : '' ?>"><?= icon($open ? 'alert' : 'check') ?></span>
                                <div class="tl-body">
                                    <div class="tl-top">
                                        <strong><?= e($incident['monitor_name']) ?></strong>
                                        <time datetime="<?= e(Time::iso($incident['started_at'])) ?>"><?= Time::format($incident['started_at'], 'M j, Y · g:ia T') ?></time>
                                    </div>
                                    <div class="tl-meta">
                                        <?php if ($open): ?>
                                            <span class="pill pill--down"><span class="dot dot--down"></span>Ongoing · <?= Time::duration($incident['duration_seconds'], false) ?></span>
                                        <?php else: ?>
                                            <span class="pill pill--up">Resolved · lasted <?= Time::duration($incident['duration_seconds'], false) ?></span>
                                        <?php endif; ?>
                                        <?php if ($showErrors && !empty($incident['error_message'])): ?>
                                            <span class="mono"><?= e($incident['error_message']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>
    </div>

    <footer class="sp-footer">
        <img src="/images/uptime-logo.png" alt="">
        <span>Powered by <?= e($appName) ?> · Built by <a href="https://jointlystudios.com/" target="_blank" rel="noopener">Jointly Studios</a></span>
    </footer>
</div>
<script src="<?= asset('assets/app.js') ?>" defer></script>
</body>
</html>
