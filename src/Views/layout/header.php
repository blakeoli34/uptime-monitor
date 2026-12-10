<?php
$isAuthed = $auth->isLoggedIn();
$navItems = [
    ['href' => '/', 'label' => 'Dashboard', 'icon' => 'dashboard', 'match' => '#^/$#'],
    ['href' => '/monitors', 'label' => 'Monitors', 'icon' => 'monitor', 'match' => '#^/monitors#'],
    ['href' => '/status-pages', 'label' => 'Status Pages', 'icon' => 'broadcast', 'match' => '#^/status-pages#'],
    ['href' => $auth->isAdmin() ? '/settings/alerts' : '/account', 'label' => 'Settings', 'icon' => 'settings', 'match' => '#^/(settings|account)#'],
];
$down = $navSummary['down'] ?? 0;
$total = $navSummary['total'] ?? 0;
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/head.php'; ?>
    <script>
        try { var t = localStorage.getItem('uptime-theme'); if (t === 'light' || t === 'dark') document.documentElement.setAttribute('data-theme', t); } catch (e) {}
    </script>
</head>
<body>
<?php if ($flash): ?>
    <div class="toasts" role="status" aria-live="polite">
        <div class="toast toast--<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>">
            <span class="toast-icon"><?= icon($flash['type'] === 'success' ? 'check' : 'alert', 'icon-sm') ?></span>
            <div class="toast-body">
                <?= e($flash['message']) ?>
                <?php if (!empty($flash['errors']) && is_array($flash['errors'])): ?>
                    <ul>
                        <?php foreach ($flash['errors'] as $field => $messages): ?>
                            <?php foreach ((array)$messages as $msg): ?>
                                <li><?= e($msg) ?></li>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <button class="btn btn--ghost btn--icon btn--sm" data-dismiss aria-label="Dismiss"><?= icon('x', 'icon-sm') ?></button>
        </div>
    </div>
<?php endif; ?>

<?php if ($isAuthed): ?>
<div class="shell">
    <div class="scrim" data-nav-toggle></div>

    <aside class="sidebar" aria-label="Main navigation">
        <a href="/" class="brand">
            <img src="/images/uptime-logo.png" alt="">
            <strong><?= e($config['app']['name']) ?></strong>
        </a>

        <nav class="nav">
            <?php foreach ($navItems as $item):
                $active = preg_match($item['match'], $currentPath ?? '/'); ?>
                <a href="<?= $item['href'] ?>" class="<?= $active ? 'is-active' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                    <?= icon($item['icon']) ?>
                    <span><?= $item['label'] ?></span>
                    <?php if ($item['icon'] === 'monitor' && $down > 0): ?>
                        <span class="nav-count" title="<?= $down ?> down"><?= $down ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-health">
            <div class="row">
                <span class="dot <?= $down > 0 ? 'dot--down' : '' ?>"></span>
                <?= $down > 0 ? $down . ' monitor' . ($down === 1 ? '' : 's') . ' down' : 'All systems normal' ?>
            </div>
            <p><?= $total ?> active monitor<?= $total === 1 ? '' : 's' ?> · checked every minute</p>
        </div>

        <div class="sidebar-user">
            <a href="/account" class="who-link" data-tip="Your account">
                <span class="avatar"><?= e(strtoupper(substr($currentUser['username'] ?? '?', 0, 1))) ?></span>
                <span class="who"><?= e($currentUser['username'] ?? '') ?></span>
            </a>
            <button class="btn btn--ghost btn--icon" data-theme-toggle data-mode="auto" aria-label="Theme: auto" data-tip="Theme: auto" data-tip-sub="Follows your system">
                <?= icon('contrast', 'icon icon-auto') ?><?= icon('sun', 'icon icon-light') ?><?= icon('moon', 'icon icon-dark') ?>
            </button>
            <form action="/logout" method="POST">
                <?= \Core\CSRF::getFormField() ?>
                <button class="btn btn--ghost btn--icon" aria-label="Log out" data-tip="Log out"><?= icon('logout') ?></button>
            </form>
        </div>
    </aside>

    <div>
        <header class="topbar">
            <a href="/" class="brand">
                <img src="/images/uptime-logo.png" alt="">
                <strong><?= e($config['app']['name']) ?></strong>
            </a>
            <button class="btn btn--ghost btn--icon" data-nav-toggle aria-label="Open menu"><?= icon('menu') ?></button>
        </header>

        <main class="main">
            <div class="main-inner">
<?php else: ?>
<main class="guest">
<?php endif; ?>
