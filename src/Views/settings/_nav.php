<?php
$tabs = $auth->isAdmin()
    ? ['alerts' => ['/settings/alerts', 'Alerts', 'zap'], 'email' => ['/settings/email', 'Email', 'mail'], 'users' => ['/settings/users', 'Users', 'users'], 'api-keys' => ['/settings/api-keys', 'API keys', 'key'], 'account' => ['/account', 'Your account', 'user']]
    : ['account' => ['/account', 'Your account', 'user']];
?>
<div class="page-head" data-reveal>
    <div>
        <span class="eyebrow"><?= icon('settings', 'icon-sm') ?> Settings</span>
        <h1><?= e($settingsHeading ?? $pageTitle) ?></h1>
        <?php if (!empty($settingsLead)): ?><p><?= $settingsLead ?></p><?php endif; ?>
    </div>
    <?php if (!empty($settingsActions)): ?><div class="actions"><?= $settingsActions ?></div><?php endif; ?>
</div>
<?php if (count($tabs) > 1): ?>
<nav class="tabs" aria-label="Settings sections" data-reveal style="--d:1">
    <?php foreach ($tabs as $key => [$href, $label, $ic]): ?>
        <a href="<?= $href ?>" class="<?= ($settingsTab ?? '') === $key ? 'is-active' : '' ?>" <?= ($settingsTab ?? '') === $key ? 'aria-current="page"' : '' ?>><?= icon($ic, 'icon-sm') ?> <?= $label ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
