<?php $formUsed = \App\Core\FormUsage::used($formModule, $formId); ?>
<?php if ($formId === 'general'): ?>
<?php elseif ($formUsed): ?><span class="muted small">In use</span>
<?php else: ?>
<form method="post" action="<?= e(page_url($formListRoute)) ?>" class="form-delete-action" data-delete-form-name="<?= e($form['name']) ?>">
    <input type="hidden" name="action" value="delete-form"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
    <input type="hidden" name="form_id" value="<?= e($formId) ?>"><input type="hidden" name="revision" value="<?= (int) $form['revision'] ?>">
    <button type="submit" class="btn btn-danger btn-delete-icon" aria-label="Delete <?= e($form['name']) ?>" title="Delete <?= e($form['name']) ?>"><?= icon('trash') ?></button>
</form>
<?php endif; ?>
