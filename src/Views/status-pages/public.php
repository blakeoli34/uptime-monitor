<?php
use Core\Time;

$total = count($monitors);
$downList = array_values(array_filter($monitors, fn($m) => !$m['current_status']));
$downCount = count($downList);
$tone = $allUp ? '' : ($partialOutage ? 'is-warn' : 'is-down');
$overall = $total ? array_sum(array_column($monitors, 'total_uptime')) / $total : 100;
$openIncidents = count(array_filter($incidents, fn($i) => empty($i['ended_at'])));

if ($allUp) {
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
                <div>
                    <strong><span data-count="<?= number_format($overall, 2, '.', '') ?>" data-decimals="2"><?= number_format($overall, 2) ?></span>%</strong>
                    <span>Uptime · 90 days</span>
                </div>
                <div>
                    <strong><span data-count="<?= $total - $downCount ?>"><?= $total - $downCount ?></span>/<?= $total ?></strong>
                    <span>Services up</span>
                </div>
                <div>
                    <strong data-count="<?= count($incidents) ?>"><?= count($incidents) ?></strong>
                    <span>Incidents · 30 days</span>
                </div>
            </div>
        </section>

        <?php if (!empty($page['description'])): ?>
            <p class="sp-desc" data-reveal style="--d:1"><?= e($page['description']) ?></p>
        <?php endif; ?>

        <section class="sp-section">
            <div class="sp-section-head" data-reveal style="--d:1">
                <h2>Services</h2>
                <span>Updated <?= e((new \DateTimeImmutable('now', Time::tz()))->format('g:i:s a T')) ?></span>
            </div>

            <div class="card sp-monitors" data-reveal style="--d:2">
                <?php foreach ($monitors as $monitor):
                    $isUp = (bool)$monitor['current_status'];
                    $uptime = (float)$monitor['total_uptime'];
                ?>
                <div class="sp-row">
                    <div class="sp-row-head">
                        <span class="dot dot--lg <?= $isUp ? '' : 'dot--down' ?>"></span>
                        <div class="title">
                            <h3><?= e($monitor['name']) ?></h3>
                            <p class="since"><?= $isUp ? 'Operational' : 'Down' ?> · for <?= Time::since($monitor['status_since']) ?></p>
                        </div>
                        <div class="uptime">
                            <strong class="pct--<?= uptime_tone($uptime) ?>"><?= number_format($uptime, 2) ?>%</strong>
                            <span>uptime</span>
                        </div>
                    </div>
                    <div class="bars bars--90" role="img" aria-label="<?= e($monitor['name']) ?>: <?= number_format($uptime, 2) ?>% uptime over 90 days">
                        <?php foreach ($monitor['daily_status'] as $j => $day):
                            $label = date('M j, Y', strtotime($day['date']));
                            if ($day['state'] === 'before') { $cls = 'bar--before'; $sub = 'Not monitored yet'; }
                            elseif ($day['state'] === 'nodata') { $cls = ''; $sub = 'No data'; }
                            else {
                                $cls = 'bar--' . uptime_tone($day['uptime']);
                                $sub = number_format($day['uptime'], 2) . '% uptime';
                            }
                        ?><span class="bar <?= $cls ?>" style="--i: <?= $j ?>" data-tip="<?= e($label) ?>" data-tip-sub="<?= e($sub) ?>"></span><?php endforeach; ?>
                    </div>
                    <div class="bars-legend">
                        <span><span class="full">90 days ago</span><span class="short">45 days ago</span></span>
                        <span>Today</span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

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
                                        <?php if (!empty($incident['error_message'])): ?>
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
    </div>

    <footer class="sp-footer">
        <img src="/images/uptime-logo.png" alt="">
        <span>Powered by <?= e($appName) ?> · Built by <a href="https://jointlystudios.com/" target="_blank" rel="noopener">Jointly Studios</a></span>
    </footer>
</div>
<script src="<?= asset('assets/app.js') ?>" defer></script>
</body>
</html>
