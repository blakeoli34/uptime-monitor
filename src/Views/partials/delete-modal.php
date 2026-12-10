<div class="modal" id="deleteModal" role="dialog" aria-modal="true" aria-labelledby="deleteTitle" aria-hidden="true">
    <div class="modal-card">
        <div class="modal-icon"><?= icon('trash', 'icon-lg') ?></div>
        <h3 id="deleteTitle">Delete “<span data-name></span>”?</h3>
        <p><?= e($deleteDetail ?? "This can’t be undone.") ?></p>
        <form method="POST" class="modal-actions">
            <?= \Core\CSRF::getFormField() ?>
            <button type="button" class="btn" data-close>Cancel</button>
            <button type="submit" class="btn btn--danger"><?= icon('trash', 'icon-sm') ?> Delete</button>
        </form>
    </div>
</div>
