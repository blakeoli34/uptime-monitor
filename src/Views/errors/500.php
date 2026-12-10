<?php $pageTitle = 'Something went wrong'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../layout/head.php'; ?>
</head>
<body>
    <main class="empty" style="min-height:100vh;align-content:center">
        <div class="empty-art" style="font-family:var(--font-display);font-weight:800;font-size:22px">500</div>
        <h3 style="font-size:clamp(28px,5vw,44px)">Something went wrong</h3>
        <p>We hit an error loading this page. Please try again in a moment.</p>
        <a href="/" class="btn btn--primary" style="margin-top:8px">Back home</a>
    </main>
</body>
</html>
