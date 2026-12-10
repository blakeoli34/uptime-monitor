<div class="empty" style="min-height:60vh;align-content:center">
    <div class="empty-art"><?= icon('alert', 'icon-lg') ?></div>
    <h3><?= e($message ?? 'Something went wrong') ?></h3>
    <p>The page you were looking for isn’t available.</p>
    <a href="/" class="btn btn--primary" style="margin-top:8px"><?= icon('arrow-left', 'icon-sm') ?> Back home</a>
</div>
