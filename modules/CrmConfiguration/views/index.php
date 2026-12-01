<?php $moduleSettings=\App\Core\CrmModules::current(); ?>
<div class="page-head"><div><h2><?= icon('settings') ?> Modules</h2><p class="muted intro">Choose which campus modules are available.</p></div></div>
<?php if (isset($_GET['saved'])): ?><p class="notice" role="status">CRM configuration saved.</p><?php endif; ?>
<?php if ($applicationErrors): ?><p class="notice" role="alert"><?= e(implode(' ',$applicationErrors)) ?></p><?php endif; ?>
<p class="notice">Turning a module off hides its navigation and blocks its pages and actions. Existing records and settings are retained. Staff roles still control access when a module is on. Shared tools, accounts and CRM Configuration remain available.</p>
<form method="post"><input type="hidden" name="action" value="save-crm-config"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="module_revision" value="<?= e(\App\Core\CrmModules::revision()) ?>">
<section class="card admin-form-card"><h2>Modules</h2>
<?php foreach (\App\Core\CrmModules::CATALOG as $moduleId=>$module): ?><div class="module-setting"><label><input type="checkbox" name="enabled[]" value="<?= e($moduleId) ?>" <?= $moduleSettings[$moduleId] ? 'checked' : '' ?>> <strong><?= e($module['label']) ?></strong></label><p class="muted small"><?= e($module['description']) ?></p></div><?php endforeach; ?>
</section><div class="admin-actions"><button type="submit" class="btn btn-primary">Save configuration</button></div></form>
