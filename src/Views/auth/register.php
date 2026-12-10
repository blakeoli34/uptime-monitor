<div class="auth">
    <?php require __DIR__ . '/_art.php'; ?>
    <div class="auth-form">
        <div class="auth-card" data-reveal>
            <h2>Create your account</h2>
            <p>For Jointly Studios team members and clients.</p>
            <?php if (isset($_GET['invite']) && $_GET['invite'] === 'jointly'): ?>
                <form method="POST" action="/register" class="form-grid">
                    <?= \Core\CSRF::getFormField() ?>
                    <div class="field">
                        <label class="label" for="username">Username</label>
                        <div class="input-icon"><?= icon('user') ?><input class="input" type="text" id="username" name="username" autocomplete="username" required autofocus></div>
                    </div>
                    <div class="field">
                        <label class="label" for="email">Email</label>
                        <input class="input" type="email" id="email" name="email" autocomplete="email" required>
                    </div>
                    <div class="field">
                        <label class="label" for="password">Password</label>
                        <div class="input-icon"><?= icon('lock') ?><input class="input" type="password" id="password" name="password" autocomplete="new-password" required minlength="6"></div>
                    </div>
                    <div class="field">
                        <label class="label" for="password_confirmation">Confirm password</label>
                        <div class="input-icon"><?= icon('lock') ?><input class="input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required></div>
                    </div>
                    <button class="btn btn--primary btn--block" style="height:48px">Create account <?= icon('arrow-right', 'icon-sm') ?></button>
                    <p class="muted" style="text-align:center;font-size:14px">Already have an account? <a href="/login" style="color:var(--brand-deep);font-weight:600">Sign in</a></p>
                </form>
            <?php else: ?>
                <div class="card card-pad" style="text-align:center">
                    <p class="muted" style="margin-bottom:16px">Registration is by invite only.</p>
                    <a href="/login" class="btn btn--primary">Go to sign in</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
