<?php
/**
 * Public detail page for one monitor on a status page.
 * Expects: $page, $monitor, $history, $points, $stats, $incidents, $maintenance,
 * $notices, $activeMaintenance, $base, $pageTitle.
 */
use Core\Time;

$showUptime = !empty($page['show_uptime']);
$showBars = !empty($page['show_bars']);
$showResponse = !empty($page['show_response_time']);
$showIncidents = !empty($page['show_incidents']);
$showErrors = !empty($page['show_error_details']);

$known = $monitor['current_status'] !== null;
$isUp = (bool)$monitor['current_status'];
$state = $activeMaintenance ? 'maintenance' : (!$known ? 'pending' : ($isUp ? 'up' : 'down'));
$tone = ['down' => 'is-down', 'maintenance' => 'is-maint', 'pending' => 'is-paused'][$state] ?? '';
$hasLink = !empty($monitor['show_link']) && $monitor['type'] === 'http' && preg_match('#^https?://#i', (string)$monitor['url']);
$openNotices = array_values(array_filter($notices, fn($n) => $n['resolved_at'] === null));
$resolvedNotices = array_values(array_filter($notices, fn($n) => $n['resolved_at'] !== null));
$upcoming = array_values(array_filter($maintenance, fn($w) => !(int)$w['is_active']));
$sevIcon = ['info' => 'info', 'minor' => 'alert', 'major' => 'alert'];
$fmtWindow = function (array $w): string {
    $start = Time::fromDb($w['starts_at'])->setTimezone(Time::tz());
    $end = Time::fromDb($w['ends_at'])->setTimezone(Time::tz());
    $sameDay = $start->format('Y-m-d') === $end->format('Y-m-d');
    return $start->format('M j, g:ia') . ' – ' . $end->format($sameDay ? 'g:ia T' : 'M j, g:ia T');
};
$home = $base === '' ? '/' : $base;
$appName = \Core\Config::get('app.name') ?: 'Uptime';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../layout/head.php'; ?>
    <meta name="description" content="<?= e($monitor['public_description'] ?: 'Live status and uptime history for ' . $monitor['name'] . '.') ?>">
</head>
<body>
<div class="sp sp--detail">
    <header class="sp-top">
        <a class="brand" href="<?= e($home) ?>">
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
        <div class="sp-detail-head" data-reveal>
            <a href="<?= e($home) ?>" class="back-link"><?= icon('arrow-left', 'icon-sm') ?> All services</a>
            <h1><?= e($monitor['name']) ?></h1>
            <?php if (!empty($monitor['public_description'])): ?>
                <p class="lead"><?= e($monitor['public_description']) ?></p>
            <?php endif; ?>
            <?php if ($hasLink): ?>
                <a class="sp-visit mono" href="<?= e($monitor['url']) ?>" target="_blank" rel="noopener"><?= e(preg_replace('#^https?://#i', '', rtrim($monitor['url'], '/'))) ?> <?= icon('external', 'icon-sm') ?></a>
            <?php endif; ?>
        </div>

        <section class="mon-status card <?= $tone ?>" data-reveal style="--d:1">
            <div class="mon-status-main">
                <span class="mon-orb"><span class="dot dot--lg <?= $state === 'down' ? 'dot--down' : ($state === 'maintenance' ? 'dot--warn' : ($state === 'pending' ? 'dot--none' : '')) ?>"></span></span>
                <div>
                    <strong>
                        <?php if ($state === 'maintenance'): ?>Under maintenance
                        <?php elseif ($state === 'pending'): ?>Checking for the first time
                        <?php elseif ($state === 'up'): ?>Operational for <?= Time::since($monitor['status_since']) ?>
                        <?php else: ?>Down for <?= Time::since($monitor['status_since'], false) ?>
                        <?php endif; ?>
                    </strong>
                    <span>
                        <?php if ($state === 'maintenance'): ?>
                            <?= e($activeMaintenance['title']) ?> · until <?= Time::format($activeMaintenance['ends_at'], 'M j, g:ia T') ?>
                        <?php elseif ($state === 'down'): ?>
                            We’re aware of the problem and working on it.
                        <?php elseif ($monitor['last_check_time']): ?>
                            Last checked <?= Time::since($monitor['last_check_time']) ?><?= Time::secondsSince($monitor['last_check_time']) >= 30 ? ' ago' : '' ?>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
            <?php if ($showResponse && $known && $monitor['last_response_time'] !== null && $state !== 'down'): ?>
                <div class="mon-status-side">
                    <span class="mon-rt"><strong><?= (int)$monitor['last_response_time'] ?></strong> ms</span>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($openNotices || $upcoming || $resolvedNotices): ?>
            <div class="sp-notices" data-reveal style="--d:2">
                <?php foreach ($openNotices as $n): ?>
                    <article class="sp-notice is-<?= e($n['severity']) ?>">
                        <span class="ic"><?= icon($sevIcon[$n['severity']] ?? 'info', 'icon-sm') ?></span>
                        <div>
                            <h3><?= e($n['title']) ?></h3>
                            <?php if ($n['body']): ?><p><?= nl2br(e($n['body'])) ?></p><?php endif; ?>
                            <small>Posted <?= Time::format($n['created_at'], 'M j, g:ia T') ?><?= $n['updated_at'] ? ' · updated ' . Time::format($n['updated_at'], 'g:ia') : '' ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php foreach ($upcoming as $w): ?>
                    <article class="sp-notice is-maint">
                        <span class="ic"><?= icon('calendar', 'icon-sm') ?></span>
                        <div>
                            <h3>Scheduled maintenance: <?= e($w['title']) ?></h3>
                            <p><?= e($fmtWindow($w)) ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php foreach ($resolvedNotices as $n): ?>
                    <article class="sp-notice is-resolved">
                        <span class="ic"><?= icon('check', 'icon-sm') ?></span>
                        <div>
                            <h3><?= e($n['title']) ?></h3>
                            <?php if ($n['body']): ?><p><?= nl2br(e($n['body'])) ?></p><?php endif; ?>
                            <small>Resolved <?= Time::format($n['resolved_at'], 'M j, g:ia T') ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($showUptime): ?>
            <div class="stats sp-stats">
                <?php $i = 0; foreach (['24h' => '24 hours', '7d' => '7 days', '30d' => '30 days', '90d' => '90 days'] as $key => $label):
                    $u = $stats[$key]['uptime']; ?>
                    <div class="card stat" data-reveal style="--d:<?= 2 + $i++ ?>">
                        <div class="stat-head">Uptime · <?= $label ?></div>
                        <div class="stat-value pct--<?= uptime_tone($u) ?>">
                            <?php if ($u === null): ?>—<?php else: ?><span data-count="<?= number_format($u, 2, '.', '') ?>" data-decimals="2"><?= number_format($u, 2) ?></span><small>%</small><?php endif; ?>
                        </div>
                        <?php if ($showResponse && $stats[$key]['response'] !== null): ?>
                            <p class="stat-foot">Avg <?= number_format($stats[$key]['response']) ?> ms</p>
                        <?php elseif ($key === '90d'): ?>
                            <p class="stat-foot">Daily average</p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($showResponse): ?>
            <section class="card card-pad sp-block" data-reveal>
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
        <?php endif; ?>

        <?php if ($showBars): ?>
            <section class="card card-pad sp-block" data-reveal>
                <div class="card-title">
                    <h2>90-day history</h2>
                    <?php if ($showUptime): ?>
                        <span class="chip"><?= $history['average'] !== null ? number_format($history['average'], 2) . '% average' : 'No data yet' ?></span>
                    <?php endif; ?>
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
        <?php endif; ?>

        <?php if ($showIncidents): ?>
            <section class="sp-section">
                <div class="sp-section-head" data-reveal>
                    <h2>Incident history</h2>
                    <span>Last 90 days</span>
                </div>
                <div class="card" data-reveal style="--d:1">
                    <?php if (!$incidents): ?>
                        <div class="sp-empty">
                            <span class="tl-node"><?= icon('check') ?></span>
                            <span>No incidents in the last 90 days.</span>
                        </div>
                    <?php else: ?>
                        <div class="timeline sp-incidents">
                            <?php foreach ($incidents as $i => $incident): $open = empty($incident['ended_at']); ?>
                                <?php if ($i === 10): ?>
                                    </div>
                                    <details class="more-list sp-more">
                                        <summary class="link-btn">Show <?= count($incidents) - 10 ?> older incident<?= count($incidents) - 10 === 1 ? '' : 's' ?></summary>
                                        <div class="timeline sp-incidents">
                                <?php endif; ?>
                                <div class="tl-item">
                                    <span class="tl-node <?= $open ? 'is-open' : '' ?>"><?= icon($open ? 'alert' : 'check') ?></span>
                                    <div class="tl-body">
                                        <div class="tl-top">
                                            <strong><?= $open ? 'Ongoing outage' : 'Outage' ?></strong>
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
                        <?php if (count($incidents) > 10): ?></details><?php endif; ?>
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
