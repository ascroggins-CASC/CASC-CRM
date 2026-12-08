<?php
$formExample = $formId === 'general' && match ($formModule) {
    'admissions' => \App\Modules\Applications\DemoApplications::isStarterForm($form),
    'recruitment' => \App\Modules\Recruiting\DemoRecruitmentForms::isStarterForm($form),
    default => false,
};
$formUsed = $formExample
    ? ($formModule === 'admissions'
        ? \App\Modules\Applications\DemoApplications::starterInUse()
        : \App\Core\FormUsage::starterUsed($formModule))
    : \App\Core\FormUsage::used($formModule, $formId);
?>
<?php if ($formExample): ?><span class="preview-label">Example</span><?php endif; ?>
<?php if ($formId === 'general' && !$formExample): ?>
<?php elseif ($formUsed): ?><span class="muted small">In use</span>
<?php else: ?>
<form method="post" action="<?= e(page_url($formListRoute)) ?>" class="form-delete-action" data-delete-form-name="<?= e($form['name']) ?>">
    <input type="hidden" name="action" value="delete-form"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
    <input type="hidden" name="form_id" value="<?= e($formId) ?>"><input type="hidden" name="revision" value="<?= (int) $form['revision'] ?>">
    <button type="submit" class="btn btn-danger btn-delete-icon" aria-label="Delete <?= e($form['name']) ?>" title="Delete <?= e($form['name']) ?>"><?= icon('trash') ?></button>
</form>
<?php endif; ?>
