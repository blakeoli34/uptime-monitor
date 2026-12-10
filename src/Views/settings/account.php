<?php
use Core\Time;

$settingsHeading = 'Your account';
$settingsLead = 'Signed in as <strong>' . e($user['username']) . '</strong> · ' . ($user['role'] === 'admin' ? 'Admin' : 'Member') . ' since ' . Time::format($user['created_at'], 'M Y') . '.';
require __DIR__ . '/_nav.php';
?>
<form method="POST" action="/account" class="card card-pad" data-reveal style="--d:2;max-width:720px">
    <?= \Core\CSRF::getFormField() ?>
    <div class="form-grid">
        <div class="field">
            <label class="label" for="aEmail">Email</label>
            <input class="input" type="email" id="aEmail" name="email" value="<?= e($user['email']) ?>" required>
            <p class="help">Used to sign in (along with your username) and for test emails.</p>
        </div>
        <hr class="sep">
        <div>
            <h2 style="font-size:17px">Change password</h2>
            <p class="muted" style="font-size:13.5px;margin-top:4px">Changing it signs you out on other devices.</p>
        </div>
        <div class="grid-fields">
            <div class="field">
                <label class="label" for="aNew">New password</label>
                <input class="input" type="password" id="aNew" name="new_password" minlength="10" autocomplete="new-password">
            </div>
            <div class="field">
                <label class="label" for="aConfirm">Confirm new password</label>
                <input class="input" type="password" id="aConfirm" name="confirm_password" minlength="10" autocomplete="new-password">
            </div>
        </div>
        <div class="field">
            <label class="label" for="aCurrent">Current password</label>
            <input class="input" type="password" id="aCurrent" name="current_password" autocomplete="current-password">
            <p class="help">Required to change your email or password.</p>
        </div>
    </div>
    <div class="form-actions"><button class="btn btn--primary"><?= icon('check') ?> Save</button></div>
</form>
