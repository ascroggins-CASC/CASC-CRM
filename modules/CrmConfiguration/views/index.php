<?php $moduleSettings=\App\Core\CrmModules::current(); ?>
<div class="page-head"><div><h2><?= icon('settings') ?> Modules</h2><p class="muted intro">Choose which campus modules are available.</p></div></div>
<?php if (isset($_GET['saved'])): ?><p class="notice" role="status">CRM configuration saved.</p><?php endif; ?>
<?php if ($applicationErrors): ?><p class="notice" role="alert"><?= e(implode(' ',$applicationErrors)) ?></p><?php endif; ?>
<p class="notice">Turning a module off hides its navigation and blocks its pages and actions. Existing records and settings are retained. Staff roles still control access when a module is on. Shared tools, accounts and CRM Configuration remain available.</p>
<form method="post"><input type="hidden" name="action" value="save-crm-config"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="module_revision" value="<?= e(\App\Core\CrmModules::revision()) ?>">
<section class="card admin-form-card"><h2>Modules</h2>
<?php foreach (\App\Core\CrmModules::CATALOG as $moduleId=>$module): ?><div class="module-setting"><label><input type="checkbox" name="enabled[]" value="<?= e($moduleId) ?>" <?= $moduleSettings[$moduleId] ? 'checked' : '' ?>> <strong><?= e($module['label']) ?></strong></label><p class="muted small"><?= e($module['description']) ?></p></div><?php endforeach; ?>
</section><div class="admin-actions"><button type="submit" class="btn btn-primary">Save configuration</button></div></form>
<?php if (!\App\Core\SampleData::disabled() || $localPreview || isset($_SESSION['sample_cleanup_notice'])): ?>
<section class="card admin-form-card" id="sample-records">
    <h2>Sample records</h2>
    <?php if (isset($_SESSION['sample_cleanup_notice'])): ?>
        <p role="status"><?= e($_SESSION['sample_cleanup_notice']) ?></p>
        <?php unset($_SESSION['sample_cleanup_notice']); ?>
    <?php elseif (\App\Core\SampleData::disabled()): ?>
        <p class="muted">Built-in sample records are turned off for this workspace.</p>
    <?php endif; ?>
    <p class="muted">Delete unused example forms and lists from Form Editor and Validation lists. Archive starter field groups from Field groups.</p>
    <?php if (!\App\Core\SampleData::disabled()): ?>
        <p class="muted">Remove the fictional records that came with the workspace, including sample applications, inquiries, events, tasks, and preview users.</p>
        <form method="post" action="<?= e(page_url('crm-config') . '&tab=modules#sample-records') ?>">
            <input type="hidden" name="action" value="clear-sample-records">
            <input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
            <label class="check"><input type="checkbox" name="confirm_remove" value="1" required> Remove built-in sample records</label>
            <div class="admin-actions"><button type="submit" class="btn btn-danger">Remove sample records</button></div>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>
