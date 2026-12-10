<?php
$settingsHeading = 'Email';
$settingsLead = 'The SMTP server used for email alert channels. Any provider works: Postmark, SendGrid, Mailgun, Google Workspace, Amazon SES…';
require __DIR__ . '/_nav.php';
$hasPass = ($settings['smtp_pass'] ?? '') !== '';
$secure = $settings['smtp_secure'] ?? 'tls';
?>
<form method="POST" action="/settings/email" class="form-layout">
    <?= \Core\CSRF::getFormField() ?>
    <div>
        <section class="card form-section" data-reveal style="--d:2">
            <h2>SMTP server</h2>
            <p class="muted">Leave the host empty to turn email off.</p>
            <div class="form-grid">
                <div class="grid-fields grid-fields--wide">
                    <div class="field">
                        <label class="label" for="sHost">Host</label>
                        <input class="input mono" id="sHost" name="smtp_host" value="<?= e($settings['smtp_host'] ?? '') ?>" placeholder="smtp.postmarkapp.com" autocomplete="off">
                    </div>
                    <div class="field">
                        <label class="label" for="sPort">Port</label>
                        <input class="input mono" type="number" id="sPort" name="smtp_port" value="<?= e($settings['smtp_port'] ?? '587') ?>" min="1" max="65535">
                    </div>
                </div>
                <div class="seg seg--compact" role="radiogroup" aria-label="Encryption">
                    <?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None (25)'] as $key => $label): ?>
                        <input type="radio" name="smtp_secure" id="sec-<?= $key ?>" value="<?= $key ?>" <?= $secure === $key ? 'checked' : '' ?>>
                        <label for="sec-<?= $key ?>"><strong><?= $label ?></strong></label>
                    <?php endforeach; ?>
                </div>
                <div class="grid-fields">
                    <div class="field">
                        <label class="label" for="sUser">Username</label>
                        <input class="input" id="sUser" name="smtp_user" value="<?= e($settings['smtp_user'] ?? '') ?>" autocomplete="off">
                    </div>
                    <div class="field">
                        <label class="label" for="sPass">Password</label>
                        <input class="input" type="password" id="sPass" name="smtp_pass" placeholder="<?= $hasPass ? '•••••••• (saved)' : '' ?>" autocomplete="new-password">
                        <?php if ($hasPass): ?>
                            <label class="check" style="font-size:12.5px"><input type="checkbox" name="smtp_pass_clear" value="1"> Remove the saved password</label>
                        <?php else: ?>
                            <p class="help">Stored in the app database.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <section class="card form-section" data-reveal style="--d:3">
            <h2>Sender</h2>
            <p class="muted">Use an address your SMTP provider allows you to send from.</p>
            <div class="grid-fields">
                <div class="field">
                    <label class="label" for="sFrom">From address</label>
                    <input class="input" type="email" id="sFrom" name="mail_from" value="<?= e($settings['mail_from'] ?? '') ?>" placeholder="alerts@example.com">
                </div>
                <div class="field">
                    <label class="label" for="sFromName">From name</label>
                    <input class="input" id="sFromName" name="mail_from_name" value="<?= e($settings['mail_from_name'] ?? 'Uptime') ?>" maxlength="100">
                </div>
            </div>
        </section>

        <div class="form-actions">
            <button type="submit" class="btn btn--primary"><?= icon('check') ?> Save email settings</button>
        </div>
    </div>

    <aside class="card side-card" data-reveal style="--d:2">
        <span class="eyebrow">Test it</span>
        <p class="muted" style="font-size:13.5px">Sends a sample alert to <strong><?= e($currentUser['email']) ?></strong> with the saved settings.</p>
        <button type="button" class="btn" data-test-url="/settings/email/test" <?= ($settings['smtp_host'] ?? '') === '' ? 'disabled' : '' ?>><?= icon('send', 'icon-sm') ?> Send test email</button>
    </aside>
</form>
