<?php
use Core\Time;

$settingsHeading = 'Alerts';
$settingsLead = 'Where alerts go, and when they’re sent. Each monitor picks its own channels; defaults are pre-selected for new monitors.';
$settingsActions = '<a class="btn" href="/settings/channels/add?type=email">' . icon('mail', 'icon-sm') . ' Add email</a>'
    . '<a class="btn btn--primary" href="/settings/channels/add">' . icon('plus') . ' Add webhook</a>';
require __DIR__ . '/_nav.php';
$stillDownMinutes = (int)($settings['still_down_minutes'] ?? 60);
$minuteOptions = [15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 480 => '8 hours'];
?>

<section class="card card-pad" data-reveal style="--d:2">
    <div class="card-title">
        <h2>Channels</h2>
        <span class="chip"><?= count($channels) ?></span>
    </div>
    <?php if (!$channels): ?>
        <div class="empty" style="padding:28px 12px">
            <div class="empty-art"><?= icon('webhook', 'icon-lg') ?></div>
            <h3>No alert channels yet</h3>
            <p>Add a webhook for Slack, Mattermost, Discord or anything that accepts JSON, or an email list.</p>
        </div>
    <?php else: ?>
        <div class="item-list">
            <?php foreach ($channels as $c): $cid = (int)$c['id']; ?>
                <article class="item">
                    <span class="item-icon"><?= icon($c['type'] === 'email' ? 'mail' : 'webhook') ?></span>
                    <div class="item-main">
                        <div class="item-top">
                            <a href="/settings/channels/<?= $cid ?>/edit"><strong><?= e($c['name']) ?></strong></a>
                            <?php if ($c['is_default']): ?><span class="pill pill--up">Default</span><?php endif; ?>
                            <?php if ($c['last_error']): ?><span class="pill pill--down" data-tip="Last delivery failed" data-tip-sub="<?= e($c['last_error']) ?>">Failing</span><?php endif; ?>
                        </div>
                        <p class="item-meta">
                            <?php if ($c['type'] === 'email'): ?>
                                <?= e(\mb_strimwidth($c['recipients'], 0, 80, '…')) ?>
                            <?php else: ?>
                                <span class="mono"><?= e(preg_replace('#^(https?://[^/]+).*$#', '$1/…', $c['url'])) ?></span>
                            <?php endif; ?>
                            · <?= (int)$c['monitor_count'] ?> of <?= $monitorCount ?> monitors
                            · <?= $c['last_sent_at'] ? 'last sent ' . Time::since($c['last_sent_at']) . ' ago' : 'never sent' ?>
                        </p>
                    </div>
                    <div class="item-actions">
                        <button class="btn btn--sm" data-test-url="/settings/channels/<?= $cid ?>/test"><?= icon('send', 'icon-sm') ?> Test</button>
                        <a class="btn btn--sm" href="/settings/channels/<?= $cid ?>/edit"><?= icon('edit', 'icon-sm') ?> Edit</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!$emailReady): ?>
        <p class="help" style="margin-top:16px"><?= icon('info', 'icon-sm') ?> Email channels need an SMTP server. <a href="/settings/email" style="color:var(--brand-deep);font-weight:600">Set up email</a></p>
    <?php endif; ?>
</section>

<form method="POST" action="/settings/alerts" class="card card-pad" data-reveal style="--d:3;margin-top:20px">
    <?= \Core\CSRF::getFormField() ?>
    <div class="card-title"><h2>Rules</h2></div>
    <div class="form-grid">
        <div class="rule">
            <label class="switch">
                <input type="checkbox" name="still_down_enabled" value="1" <?= ($settings['still_down_enabled'] ?? '0') === '1' ? 'checked' : '' ?> data-toggles="stillDownOpts">
                <span class="track"></span>
                <span>
                    <strong style="display:block;font-size:14px">“Still down” reminders</strong>
                    <span class="help">Send another alert while an outage keeps going, so it doesn’t get forgotten.</span>
                </span>
            </label>
            <div class="rule-opts" id="stillDownOpts">
                <div class="field">
                    <label class="label" for="sdMinutes">Remind after</label>
                    <select class="select" id="sdMinutes" name="still_down_minutes">
                        <?php foreach ($minuteOptions as $m => $label): ?>
                            <option value="<?= $m ?>" <?= $stillDownMinutes === $m ? 'selected' : '' ?>><?= $label ?> down</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label class="check"><input type="checkbox" name="still_down_repeat" value="1" <?= ($settings['still_down_repeat'] ?? '1') === '1' ? 'checked' : '' ?>> Keep repeating at that interval until it recovers</label>
            </div>
        </div>
        <div class="rule">
            <label class="switch">
                <input type="checkbox" name="ssl_alerts_enabled" value="1" <?= ($settings['ssl_alerts_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span class="track"></span>
                <span>
                    <strong style="display:block;font-size:14px">SSL expiry warnings</strong>
                    <span class="help">Alerts at 7 days, 2 days and 1 day before a certificate expires, and when it has expired. Covers SSL monitors and every https:// website monitor.</span>
                </span>
            </label>
        </div>
    </div>
    <div class="form-actions"><button class="btn btn--primary"><?= icon('check') ?> Save rules</button></div>
</form>
