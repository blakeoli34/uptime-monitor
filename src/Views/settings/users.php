<?php
use Core\Time;

$settingsHeading = 'Users';
$settingsLead = 'Everyone here shares the same monitors and status pages. Admins can also manage users, alerts, email and API keys.';
require __DIR__ . '/_nav.php';
$meId = (int)$currentUser['id'];
?>
<section class="card card-pad" data-reveal style="--d:2">
    <div class="card-title">
        <h2>People</h2>
        <span class="chip"><?= count($users) ?></span>
    </div>
    <div class="item-list">
        <?php foreach ($users as $u): $uid = (int)$u['id']; ?>
            <article class="item">
                <span class="avatar"><?= e(strtoupper(substr($u['username'], 0, 1))) ?></span>
                <div class="item-main">
                    <div class="item-top">
                        <strong><?= e($u['username']) ?></strong>
                        <span class="pill <?= $u['role'] === 'admin' ? 'pill--up' : '' ?>"><?= $u['role'] === 'admin' ? 'Admin' : 'Member' ?></span>
                        <?php if ($uid === $meId): ?><span class="muted" style="font-size:12.5px">You</span><?php endif; ?>
                    </div>
                    <p class="item-meta"><?= e($u['email']) ?> · <?= $u['last_login_at'] ? 'last signed in ' . Time::since($u['last_login_at']) . ' ago' : 'hasn’t signed in yet' ?> · <?= (int)$u['monitor_count'] ?> monitor<?= (int)$u['monitor_count'] === 1 ? '' : 's' ?> created</p>
                    <details class="inline-form">
                        <summary class="link-btn">Edit</summary>
                        <form method="POST" action="/settings/users/<?= $uid ?>/edit" class="form-grid">
                            <?= \Core\CSRF::getFormField() ?>
                            <div class="grid-fields">
                                <div class="field">
                                    <label class="label" for="ue-<?= $uid ?>">Email</label>
                                    <input class="input" type="email" id="ue-<?= $uid ?>" name="email" value="<?= e($u['email']) ?>" required>
                                </div>
                                <div class="field">
                                    <label class="label" for="ur-<?= $uid ?>">Role</label>
                                    <select class="select" id="ur-<?= $uid ?>" name="role" <?= $uid === $meId ? 'disabled' : '' ?>>
                                        <option value="member" <?= $u['role'] !== 'admin' ? 'selected' : '' ?>>Member</option>
                                        <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                    </select>
                                    <?php if ($uid === $meId): ?><input type="hidden" name="role" value="admin"><?php endif; ?>
                                </div>
                            </div>
                            <div class="field">
                                <label class="label" for="up-<?= $uid ?>">Set a new password <span class="opt">(optional)</span></label>
                                <input class="input" type="password" id="up-<?= $uid ?>" name="password" minlength="10" autocomplete="new-password" placeholder="Leave blank to keep the current one">
                            </div>
                            <div class="form-actions" style="margin:0"><button class="btn btn--primary btn--sm">Save</button></div>
                        </form>
                    </details>
                </div>
                <div class="item-actions">
                    <?php if ($uid !== $meId): ?>
                        <button class="btn btn--ghost btn--icon btn--sm" data-confirm-delete="<?= e($u['username']) ?>" data-action="/settings/users/<?= $uid ?>/delete" aria-label="Remove <?= e($u['username']) ?>"><?= icon('trash', 'icon-sm') ?></button>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<form method="POST" action="/settings/users/add" class="card card-pad" data-reveal style="--d:3;margin-top:20px">
    <?= \Core\CSRF::getFormField() ?>
    <div class="card-title">
        <div>
            <h2>Add a user</h2>
            <p class="muted" style="font-size:13.5px;margin-top:4px">Pick a starting password and share it privately. They can change it under Your account.</p>
        </div>
    </div>
    <div class="form-grid">
        <div class="grid-fields">
            <div class="field">
                <label class="label" for="nuName">Username</label>
                <input class="input" id="nuName" name="username" required pattern="[A-Za-z0-9._\-]{3,50}" maxlength="50" autocomplete="off">
            </div>
            <div class="field">
                <label class="label" for="nuEmail">Email</label>
                <input class="input" type="email" id="nuEmail" name="email" required autocomplete="off">
            </div>
        </div>
        <div class="grid-fields">
            <div class="field">
                <label class="label" for="nuPass">Starting password</label>
                <div class="input-row">
                    <input class="input mono" type="text" id="nuPass" name="password" required minlength="10" autocomplete="off">
                    <button type="button" class="btn" data-generate-password="nuPass" data-tip="Generate a strong password"><?= icon('refresh', 'icon-sm') ?></button>
                </div>
            </div>
            <div class="field">
                <label class="label" for="nuRole">Role</label>
                <select class="select" id="nuRole" name="role">
                    <option value="member">Member: monitors and status pages</option>
                    <option value="admin">Admin: everything, including settings</option>
                </select>
            </div>
        </div>
    </div>
    <div class="form-actions"><button class="btn btn--primary"><?= icon('plus') ?> Add user</button></div>
</form>

<?php $deleteDetail = 'They lose access right away. Monitors and status pages they created are kept and move to you.'; require __DIR__ . '/../partials/delete-modal.php'; ?>
