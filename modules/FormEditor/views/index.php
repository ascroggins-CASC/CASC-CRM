<?php
use App\Core\FormNavigation;
use App\Modules\Applications\DemoApplications;
use App\Modules\Recruiting\DemoRecruitmentForms;
use App\Modules\ModuleForms\ModuleForms;

$moduleLibraries = [];
foreach (FormNavigation::allowed($role) as $moduleId => $navigation) {
    $moduleLibraries[$moduleId] = $navigation + ['forms' => match ($moduleId) {
        'admissions' => DemoApplications::forms(),
        'recruitment' => DemoRecruitmentForms::forms(),
        default => ModuleForms::forms($moduleId),
    }];
}
$selectedLibrary = $moduleLibraries[$formHubModule];
$forms = $selectedLibrary['forms'];
$formModule = $formHubModule;
$formListRoute = $selectedLibrary['list'];
$formEditorRoute = $selectedLibrary['editor'];
$showModulePicker = count($moduleLibraries) > 1;
?>
<div class="page-head"><div><p class="eyebrow">CONFIGURATION</p><h1>Form Editor</h1><p class="muted intro"><?= $showModulePicker ? 'Choose a module to create and manage its forms.' : 'Create and manage forms for ' . e($selectedLibrary['label']) . '.' ?></p></div></div>
<?php if ($showModulePicker): ?>
<nav class="stat-grid overview-stats form-module-cards" aria-label="Form modules">
<?php foreach ($moduleLibraries as $moduleId => $library): $selected = $moduleId === $formHubModule; ?>
    <a class="card stat stat-link<?= $selected ? ' is-selected' : '' ?>" href="<?= e(FormNavigation::url($moduleId)) ?>" data-form-module="<?= e($moduleId) ?>"<?= $selected ? ' aria-current="page"' : '' ?>>
        <span class="stat-label"><?= e($library['label']) ?></span><strong class="stat-value"><?= count($library['forms']) ?></strong><p><?= $selected ? 'Viewing forms' : 'View forms' ?></p>
    </a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
<div class="page-head"><div><h2><?= e($selectedLibrary['label']) ?> forms</h2><p class="muted small">Questions, shared choices, and steps for this module.</p></div>
<form method="post" action="<?= e(page_url($formListRoute)) ?>"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="action" value="create-form"><button class="btn btn-primary" type="submit"><?= icon('plus') ?> Create form</button></form></div>
<?php if (in_array($formModule, ['scholarships','employment'], true)): ?><p class="notice">Form definitions are saved with the workspace. Submission collection and module reporting will be connected in a later phase.</p><?php endif; ?>
<?php $formNotice = $_SESSION['form_list_notice'] ?? ''; unset($_SESSION['form_list_notice']); if ($formNotice !== ''): ?><div class="application-success" role="status"><?= e($formNotice) ?></div><?php endif; ?>
<?php if ($applicationErrors): ?><div class="application-errors" role="alert"><?= e(implode(' ', $applicationErrors)) ?></div><?php endif; ?>
<section class="card" aria-labelledby="module-forms-heading"><div class="card-head"><h2 id="module-forms-heading">Forms <span class="count-pill"><?= count($forms) ?></span></h2><span class="muted small"><?= \App\Core\StaffAuth::enabled() ? 'Shared workspace forms' : 'Saved in this private session' ?></span></div>
<div class="list-toolbar"><div class="search-field"><label class="sr-only" for="record-search">Search <?= e($selectedLibrary['label']) ?> forms</label><input type="search" id="record-search" data-record-search placeholder="Search forms by name or description"></div><span class="muted small" data-result-count role="status"></span></div>
<noscript><p class="notice">Enable JavaScript to filter the forms list.</p></noscript>
<div class="table-wrap"><table class="table form-list-table"><thead><tr><th scope="col">Form</th><th scope="col">Questions</th><th scope="col">Version</th><th scope="col">Actions</th></tr></thead><tbody>
<?php foreach ($forms as $formId => $form): ?>
<tr data-record><td><a class="person-link" href="<?= e(page_url($formEditorRoute, $formId)) ?>"><?= e($form['name']) ?></a><?php if ($formId === 'general'): ?> <span class="muted small">(default)</span><?php endif; ?><?php if ($form['description'] !== ''): ?><span class="muted small block form-list-description" title="<?= e($form['description']) ?>"><?= e($form['description']) ?></span><?php endif; ?></td><td><?= count(array_filter($form['fields'], static fn($field) => !in_array($field['type'], ['section','step'], true))) ?></td><td><?= (int) $form['revision'] ?></td><td><div class="user-row-actions"><a class="btn" href="<?= e(page_url($formEditorRoute, $formId)) ?>" aria-label="Edit <?= e($form['name']) ?>"><?= icon('edit') ?> Edit</a><a class="btn" href="<?= e(page_url($formEditorRoute . '-preview', $formId)) ?>" aria-label="Preview <?= e($form['name']) ?>"><?= icon('eye') ?> Preview</a><?php require dirname(__DIR__, 3) . '/templates/form-delete-action.php'; ?></div></td></tr>
<?php endforeach; ?>
<?php if (!$forms): ?><tr><td colspan="4" class="record-detail muted">No forms yet. Create a form to get started.</td></tr><?php endif; ?>
</tbody></table></div><p class="filter-empty" data-filter-empty hidden>No forms match your search.</p></section>
