<?php
$appUrl = rtrim($config['app']['url'], '/');
?>
<div class="page-head" data-reveal>
    <div>
        <span class="eyebrow"><?= icon('broadcast', 'icon-sm') ?> Status pages</span>
        <h1>Share the good news</h1>
        <p>Public pages your clients can check any time, with 90 days of uptime history and incidents.</p>
    </div>
    <div class="actions">
        <a href="/status-pages/add" class="btn btn--primary"><?= icon('plus') ?> New status page</a>
    </div>
</div>

<?php if (empty($pages)): ?>
    <div class="card empty" data-reveal>
        <div class="empty-art"><?= icon('broadcast', 'icon-lg') ?></div>
        <h3>No status pages yet</h3>
        <p>Group monitors into a public page you can share with clients or put on a custom domain.</p>
        <a href="/status-pages/add" class="btn btn--primary" style="margin-top:8px"><?= icon('plus') ?> Create a status page</a>
    </div>
<?php else: ?>
    <div class="card-grid">
        <?php foreach ($pages as $i => $page):
            $count = (int)$page['monitor_count'];
            $downCount = (int)$page['down_count'];
            $tone = $downCount === 0 ? '' : ($downCount >= $count ? 'is-down' : 'is-warn');
            $slugUrl = $appUrl . '/status/' . $page['slug'];
            $domainUrl = $page['custom_domain'] ? 'https://status.' . $page['custom_domain'] : null;
            $publicUrl = $domainUrl ?: $slugUrl;
        ?>
        <article class="card card--interactive sp-card" data-reveal style="--d: <?= min($i, 8) ?>">
            <div class="sp-preview <?= $tone ?>">
                <strong><span class="dot"></span><?= $downCount === 0 ? 'All systems operational' : $downCount . ' of ' . $count . ' down' ?></strong>
                <div class="menu-wrap">
                    <button class="btn btn--ghost btn--icon btn--sm" style="color:inherit" data-menu-toggle aria-haspopup="true" aria-expanded="false" aria-label="Actions for <?= e($page['name']) ?>"><?= icon('dots') ?></button>
                    <div class="menu" role="menu" style="color:var(--ink)">
                        <a href="/status-pages/<?= (int)$page['id'] ?>/edit" role="menuitem"><?= icon('edit', 'icon-sm') ?> Edit page</a>
                        <a href="<?= e($publicUrl) ?>" target="_blank" rel="noopener" role="menuitem"><?= icon('external', 'icon-sm') ?> View live</a>
                        <hr>
                        <button class="danger" role="menuitem"
                                data-confirm-delete="<?= e($page['name']) ?>"
                                data-action="/status-pages/<?= (int)$page['id'] ?>/delete"><?= icon('trash', 'icon-sm') ?> Delete</button>
                    </div>
                </div>
            </div>

            <div>
                <h3><?= e($page['name']) ?></h3>
                <?php if (!empty($page['description'])): ?>
                    <p class="sp-desc" style="margin-top:6px"><?= e($page['description']) ?></p>
                <?php endif; ?>
            </div>

            <div class="sp-links">
                <?php foreach (array_filter([$domainUrl, $slugUrl]) as $url): ?>
                    <div class="sp-link">
                        <?= icon('link', 'icon-sm') ?>
                        <span><?= e(preg_replace('#^https?://#', '', $url)) ?></span>
                        <button type="button" data-copy="<?= e($url) ?>" data-tip="Copy link" aria-label="Copy link"><?= icon('copy', 'icon-sm') ?></button>
                        <a class="go" href="<?= e($url) ?>" target="_blank" rel="noopener" data-tip="Open" aria-label="Open"><?= icon('external', 'icon-sm') ?></a>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="sp-foot">
                <span class="chip"><?= icon('monitor', 'icon-sm') ?> <?= $count ?> monitor<?= $count === 1 ? '' : 's' ?></span>
                <span class="pill <?= $page['is_public'] ? 'pill--up' : 'pill--warn' ?>"><?= $page['is_public'] ? 'Public' : 'Private' ?></span>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php $deleteDetail = 'The page goes offline immediately. Its monitors keep running.'; require __DIR__ . '/../partials/delete-modal.php'; ?>
