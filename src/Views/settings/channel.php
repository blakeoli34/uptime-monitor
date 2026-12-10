<?php
use Controllers\SettingsController;
use Core\Time;

$isEmail = $channel['type'] === 'email';
$action = $isNew ? '/settings/channels/add' : '/settings/channels/' . (int)$channel['id'] . '/edit';
$settingsHeading = $isNew ? ($isEmail ? 'New email channel' : 'New webhook') : $channel['name'];
$settingsLead = $isEmail
    ? 'Alerts are emailed to everyone on this list using the SMTP server under Settings → Email.'
    : 'We send a request to this URL for every alert. Shape the payload any way the receiving service expects.';
require __DIR__ . '/_nav.php';
?>
<form method="POST" action="<?= $action ?>" class="form-layout">
    <?= \Core\CSRF::getFormField() ?>
    <input type="hidden" name="type" value="<?= e($channel['type']) ?>">

    <div>
        <section class="card form-section" data-reveal style="--d:2">
            <h2><?= $isEmail ? 'Recipients' : 'Destination' ?></h2>
            <p class="muted"><?= $isEmail ? 'Separate addresses with commas or new lines.' : 'Most chat apps give you an “incoming webhook” URL.' ?></p>
            <div class="form-grid">
                <div class="field">
                    <label class="label" for="cName">Name</label>
                    <input class="input" id="cName" name="name" maxlength="100" required value="<?= e($channel['name']) ?>" placeholder="<?= $isEmail ? 'On-call team' : 'Mattermost #alerts' ?>">
                </div>
                <?php if ($isEmail): ?>
                    <div class="field">
                        <label class="label" for="cRecipients">Email addresses</label>
                        <textarea class="textarea" id="cRecipients" name="recipients" rows="3" required placeholder="ops@example.com, you@example.com"><?= e($channel['recipients']) ?></textarea>
                    </div>
                <?php else: ?>
                    <div class="field">
                        <label class="label" for="cUrl">Webhook URL</label>
                        <input class="input mono" type="url" id="cUrl" name="url" maxlength="1000" required value="<?= e($channel['url']) ?>" placeholder="https://hooks.slack.com/services/…">
                    </div>
                <?php endif; ?>
                <label class="switch">
                    <input type="checkbox" name="is_default" value="1" <?= $channel['is_default'] ? 'checked' : '' ?>>
                    <span class="track"></span>
                    <span>
                        <strong style="display:block;font-size:14px">Default for new monitors</strong>
                        <span class="help">Pre-selected when someone adds a monitor. It can still be turned off per monitor.</span>
                    </span>
                </label>
                <label class="check"><input type="checkbox" name="apply_all" value="1"> <?= $isNew ? 'Also turn it on for all ' . $monitorCount . ' existing monitors' : 'Turn it on for every monitor (' . ($attached ?? 0) . ' of ' . $monitorCount . ' use it now)' ?></label>
            </div>
        </section>

        <?php if (!$isEmail): ?>
        <section class="card form-section" data-reveal style="--d:3">
            <h2>Payload</h2>
            <p class="muted">Start from a preset, then edit freely. <span class="mono">{{placeholders}}</span> are filled in when an alert is sent.</p>
            <div class="form-grid">
                <div class="preset-row">
                    <?php foreach (SettingsController::PRESETS as $key => $preset): ?>
                        <button type="button" class="btn btn--sm" data-preset="<?= e($preset['body']) ?>" data-preset-target="cBody"><?= e($preset['label']) ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="field">
                    <label class="label" for="cBody">Body template</label>
                    <textarea class="textarea mono code-input" id="cBody" name="body_template" rows="12" spellcheck="false" required><?= e($channel['body_template']) ?></textarea>
                </div>
                <div class="placeholder-list">
                    <?php foreach (SettingsController::PLACEHOLDERS as $ph => $desc): ?>
                        <button type="button" data-insert="{{<?= $ph ?>}}" data-insert-target="cBody" data-tip="{{<?= $ph ?>}}" data-tip-sub="<?= e($desc) ?>"><?= $ph ?></button>
                    <?php endforeach; ?>
                </div>
                <details class="advanced">
                    <summary>Advanced: method, content type and headers</summary>
                    <div class="form-grid" style="margin-top:16px">
                        <div class="grid-fields">
                            <div class="field">
                                <label class="label" for="cMethod">Method</label>
                                <select class="select" id="cMethod" name="method">
                                    <option value="POST" <?= $channel['method'] !== 'PUT' ? 'selected' : '' ?>>POST</option>
                                    <option value="PUT" <?= $channel['method'] === 'PUT' ? 'selected' : '' ?>>PUT</option>
                                </select>
                            </div>
                            <div class="field">
                                <label class="label" for="cType">Content type</label>
                                <input class="input mono" id="cType" name="content_type" value="<?= e($channel['content_type']) ?>" maxlength="100">
                            </div>
                        </div>
                        <div class="field">
                            <label class="label" for="cHeaders">Extra headers <span class="opt">(one per line)</span></label>
                            <textarea class="textarea mono code-input" id="cHeaders" name="headers" rows="3" spellcheck="false" placeholder="Authorization: Bearer abc123"><?= e($channel['headers']) ?></textarea>
                        </div>
                    </div>
                </details>
            </div>
        </section>
        <?php endif; ?>

        <div class="form-actions">
            <?php if (!$isNew): ?>
                <button type="button" class="btn btn--ghost" style="margin-right:auto;color:var(--down)" data-confirm-delete="<?= e($channel['name']) ?>" data-action="/settings/channels/<?= (int)$channel['id'] ?>/delete"><?= icon('trash', 'icon-sm') ?> Delete</button>
            <?php endif; ?>
            <a href="/settings/alerts" class="btn btn--ghost">Cancel</a>
            <button type="submit" class="btn btn--primary"><?= icon('check') ?> <?= $isNew ? 'Create channel' : 'Save changes' ?></button>
        </div>
    </div>

    <aside class="card side-card" data-reveal style="--d:2">
        <span class="eyebrow">Test it</span>
        <?php if ($isNew): ?>
            <p class="muted" style="font-size:13.5px">Save the channel first, then send a test alert from here.</p>
        <?php else: ?>
            <p class="muted" style="font-size:13.5px">Sends a sample alert using the saved settings. Save any changes first.</p>
            <button type="button" class="btn" data-test-url="/settings/channels/<?= (int)$channel['id'] ?>/test"><?= icon('send', 'icon-sm') ?> Send test alert</button>
            <?php if (!empty($channel['last_sent_at'])): ?>
                <p class="help">Last delivered <?= Time::since($channel['last_sent_at']) ?> ago.</p>
            <?php endif; ?>
            <?php if (!empty($channel['last_error'])): ?>
                <p class="help" style="color:var(--down)">Last attempt failed: <?= e($channel['last_error']) ?></p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!$isEmail): ?>
            <hr class="sep">
            <span class="eyebrow">Example message</span>
            <div class="preview-url" style="font-family:var(--font-body)">🔴 Marketing site is DOWN (HTTP 503)<br>🟢 Marketing site is back UP after 12 minutes</div>
        <?php endif; ?>
    </aside>
</form>

<?php $deleteDetail = 'Monitors that use this channel stop sending alerts to it.'; require __DIR__ . '/../partials/delete-modal.php'; ?>
