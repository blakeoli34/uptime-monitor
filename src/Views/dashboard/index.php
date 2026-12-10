<?php
use Core\Time;

$total = $stats['total'];
$up = $stats['up'];
$down = $stats['down'];
$pctUp = $total > 0 ? round($up / $total * 100) : 100;
$heroTone = $down === 0 ? '' : ($down >= max(1, ceil($total / 2)) ? 'is-down' : 'is-warn');
$firstName = $currentUser['username'] ?? '';
?>
<section class="hero-card <?= $heroTone ?>" data-reveal>
    <span class="blob blob-a"></span>
    <span class="blob blob-b"></span>

    <div class="ring" aria-hidden="true">
        <svg viewBox="0 0 120 120" data-ring="<?= $pctUp ?>">
            <defs>
                <linearGradient id="ringGrad" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%" stop-color="#ffffff"/>
                    <stop offset="100%" stop-color="<?= $down === 0 ? '#9ff0bd' : '#ffd1d5' ?>"/>
                </linearGradient>
            </defs>
            <circle class="ring-track" cx="60" cy="60" r="50" fill="none" stroke-width="11"/>
            <circle class="ring-fill" cx="60" cy="60" r="50" fill="none" stroke-width="11"/>
        </svg>
        <div class="ring-label">
            <strong data-count="<?= $up ?>"><?= $up ?></strong>
            <span>of <?= $total ?> up</span>
        </div>
    </div>

    <div class="hero-copy">
        <span class="eyebrow"><?= e($greeting) ?>, <?= e($firstName) ?></span>
        <?php if ($down === 0): ?>
            <h2 style="margin-top:10px">Everything is up and running smoothly.</h2>
            <p>All <?= $total ?> monitors passed their latest checks. We’ll ping your webhooks the moment that changes.</p>
        <?php else: ?>
            <h2 style="margin-top:10px"><?= $down ?> monitor<?= $down === 1 ? ' is' : 's are' ?> down right now.</h2>
            <p>
                <?php foreach (array_slice($downMonitors, 0, 3) as $i => $m): ?>
                    <?= $i > 0 ? ' · ' : '' ?><strong><?= e($m['name']) ?></strong> for <?= Time::since($m['status_since'], false) ?>
                <?php endforeach; ?>
            </p>
        <?php endif; ?>
        <div class="hero-actions">
            <a href="/monitors/add" class="btn btn--primary"><?= icon('plus') ?> Add monitor</a>
            <a href="/monitors" class="btn">View monitors <?= icon('arrow-right', 'icon-sm') ?></a>
        </div>
    </div>
</section>

<div class="stats">
    <div class="card stat" data-reveal style="--d:1">
        <div class="stat-head">Active monitors <span class="stat-icon"><?= icon('monitor', 'icon-sm') ?></span></div>
        <div class="stat-value" data-count="<?= $total ?>"><?= $total ?></div>
    </div>
    <div class="card stat" data-reveal style="--d:2">
        <div class="stat-head">Operational <span class="stat-icon up"><?= icon('check', 'icon-sm') ?></span></div>
        <div class="stat-value" data-count="<?= $up ?>"><?= $up ?></div>
    </div>
    <div class="card stat" data-reveal style="--d:3">
        <div class="stat-head">Down <span class="stat-icon <?= $down ? 'down' : '' ?>"><?= icon('alert', 'icon-sm') ?></span></div>
        <div class="stat-value" data-count="<?= $down ?>"><?= $down ?></div>
    </div>
    <div class="card stat" data-reveal style="--d:4">
        <div class="stat-head">24h uptime <span class="stat-icon"><?= icon('zap', 'icon-sm') ?></span></div>
        <div class="stat-value"><span data-count="<?= number_format($avgUptime, 2, '.', '') ?>" data-decimals="2"><?= number_format($avgUptime, 2) ?></span><small>%</small></div>
    </div>
</div>

<div class="grid-2">
    <section class="card card-pad" data-reveal style="--d:2">
        <div class="card-title">
            <h2>24-hour uptime</h2>
            <span class="chip">Worst first</span>
        </div>
        <?php if (empty($uptimeOverview)): ?>
            <p class="muted">No uptime data yet. Checks start as soon as you add a monitor.</p>
        <?php else: ?>
            <div class="uptime-list">
                <?php foreach ($uptimeOverview as $i => $row):
                    $pct = (float)$row['uptime_percentage'];
                    $tone = uptime_tone($pct); ?>
                    <div class="uptime-row">
                        <div class="top">
                            <span class="name"><span class="dot dot--<?= $tone ?>" style="width:8px;height:8px"></span><span><?= e($row['name']) ?></span></span>
                            <span class="pct pct--<?= $tone ?>"><?= number_format($pct, 2) ?>%</span>
                        </div>
                        <?php
                            $down = $row['timeline']['down'];
                            $downSeconds = array_sum(array_column($down, 'seconds'));
                            $isLive = (bool)array_filter($down, fn($d) => $d['open']);
                            if ($down) {
                                $tip = count($down) . ' incident' . (count($down) === 1 ? '' : 's') . ' · ' . \Core\Time::duration($downSeconds, false) . ' down';
                                $tipSub = implode(', ', array_slice(array_column($down, 'label'), 0, 3)) . (count($down) > 3 ? ', …' : '');
                            } else {
                                $tip = 'No outages in the last 24 hours';
                                $tipSub = $row['timeline']['before'] > 0 ? 'Monitoring started ' . \Core\Time::format($row['created_at'], 'M j, g:ia') : '';
                            }
                        ?>
                        <div class="ribbon <?= $isLive ? 'is-live' : '' ?>"
                             style="--g: <?= e(ribbon_gradient($row['timeline'])) ?>; --i: <?= $i ?>"
                             data-tip="<?= e($tip) ?>" <?= $tipSub ? 'data-tip-sub="' . e($tipSub) . '"' : '' ?>></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="bars-legend"><span>24 hours ago</span><span>Now</span></div>
        <?php endif; ?>
    </section>

    <section class="card card-pad" data-reveal style="--d:3">
        <div class="card-title">
            <h2>Recent incidents</h2>
            <span class="chip">Last 7 days</span>
        </div>
        <?php if (empty($recentIncidents)): ?>
            <div class="empty" style="padding:32px 12px">
                <div class="empty-art"><?= icon('shield', 'icon-lg') ?></div>
                <h3>Clean week</h3>
                <p>No incidents in the last 7 days. Nice.</p>
            </div>
        <?php else: ?>
            <div class="timeline">
                <?php foreach ($recentIncidents as $incident):
                    $open = empty($incident['ended_at']); ?>
                    <div class="tl-item">
                        <span class="tl-node <?= $open ? 'is-open' : '' ?>"><?= icon($open ? 'alert' : 'check') ?></span>
                        <div class="tl-body">
                            <div class="tl-top">
                                <strong><?= e($incident['name']) ?></strong>
                                <time datetime="<?= e(Time::iso($incident['started_at'])) ?>"><?= Time::format($incident['started_at'], 'M j · g:ia') ?></time>
                            </div>
                            <div class="tl-meta">
                                <?php if ($open): ?>
                                    <span class="pill pill--down"><span class="dot dot--down"></span>Ongoing · <?= Time::duration($incident['duration_seconds'], false) ?></span>
                                <?php else: ?>
                                    <span class="pill pill--up">Resolved after <?= Time::duration($incident['duration_seconds'], false) ?></span>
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
    </section>
</div>
