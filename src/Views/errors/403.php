<?php $pageTitle = 'Not allowed'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../layout/head.php'; ?>
</head>
<body>
    <main class="empty" style="min-height:100vh;align-content:center">
        <div class="empty-art" style="font-family:var(--font-display);font-weight:800;font-size:22px">403</div>
        <h3 style="font-size:clamp(28px,5vw,44px)">Not allowed</h3>
        <p><?= e($message ?? 'You don’t have access to this page.') ?></p>
        <a href="/" class="btn btn--primary" style="margin-top:8px">Back home</a>
    </main>
</body>
</html>
