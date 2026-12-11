<?php
/** Shared <head> contents. Expects $pageTitle (optional). */
$appName = \Core\Config::get('app.name') ?: 'Uptime';
$fullTitle = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' · ' . $appName : $appName;
?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($fullTitle) ?></title>
    <meta name="theme-color" content="#0b3019">
    <script>document.documentElement.classList.add('js');</script>
    <link rel="apple-touch-icon" sizes="180x180" href="/images/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/favicon-16x16.png">
    <link rel="manifest" href="/images/site.webmanifest">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700;12..96,800&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap">
    <link rel="stylesheet" href="<?= asset('assets/app.css') ?>">
<?php if (!empty($_SESSION['user_id'])): ?>
    <meta name="csrf-token" content="<?= e(\Core\CSRF::generateToken()) ?>">
<?php endif; ?>
