<div class="auth">
    <?php require __DIR__ . '/_art.php'; ?>
    <div class="auth-form">
        <div class="auth-card" data-reveal>
            <h2>Welcome back</h2>
            <p>Sign in to see how everything’s running.</p>
            <form method="POST" action="/login" class="form-grid">
                <?= \Core\CSRF::getFormField() ?>
                <div class="field">
                    <label class="label" for="username">Username</label>
                    <div class="input-icon">
                        <?= icon('user') ?>
                        <input class="input" type="text" id="username" name="username" autocomplete="username" required autofocus>
                    </div>
                </div>
                <div class="field">
                    <label class="label" for="password">Password</label>
                    <div class="input-icon">
                        <?= icon('lock') ?>
                        <input class="input" type="password" id="password" name="password" autocomplete="current-password" required>
                    </div>
                </div>
                <label class="check"><input type="checkbox" name="remember"> Keep me signed in</label>
                <button class="btn btn--primary btn--block" style="height:48px">Sign in <?= icon('arrow-right', 'icon-sm') ?></button>
            </form>
        </div>
    </div>
</div>
