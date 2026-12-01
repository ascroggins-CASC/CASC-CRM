<?php
use App\Modules\ModuleForms\ModuleForms;
$formModule=ModuleForms::module($page);$formLabel=ModuleForms::LABELS[$formModule];$formPrefix=ModuleForms::prefix($formModule);$formListRoute=$formPrefix.'-forms';
if($page===$formPrefix.'-form') {
    $schema=ModuleForms::get($formModule,$id);$editorModule=$formLabel;$editorRoute=$formPrefix.'-form';$editorSaveUrl=page_url($editorRoute,$id);
    $editorRecords='submissions';$editorListNote='Use shared validation lists for consistent choices. Existing list ownership rules apply.';
    $editorTabs=null;$editorCore=['head'=>[],'tail'=>[]];$editorSupportsMapping=false;
    ?><a class="back-link" href="<?= e(\App\Core\FormNavigation::url($formModule)) ?>">&larr; <?= e($formLabel) ?> forms</a><p class="notice">Form configuration and previews are available. Submission collection and module reporting are not connected yet.</p><?php
    require dirname(__DIR__,3).'/templates/form-editor.php';return;
}
if($page===$formPrefix.'-form-preview') {
    $schema=ModuleForms::schema($formModule,$id);$previewBack=$formListRoute;$previewCore=['head'=>[],'tail'=>[]];
    require dirname(__DIR__,3).'/templates/form-preview.php';return;
}
$forms=ModuleForms::forms($formModule);
?>
<div class="page-head"><div><p class="eyebrow"><?= e(strtoupper($formLabel)) ?> CONFIGURATION</p><h1><?= e($formLabel) ?> forms</h1><p class="muted intro">Create and preview forms using the shared form builder.</p></div><form method="post"><input type="hidden" name="action" value="create-form"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><button class="btn btn-primary" type="submit"><?= icon('plus') ?> Create form</button></form></div>
<p class="notice">Form definitions are saved with the workspace. Submission collection and module reporting will be connected in a later phase.</p>
<?php if($applicationErrors): ?><p class="application-errors" role="alert"><?= e(implode(' ',$applicationErrors)) ?></p><?php endif; ?>
<?php $formNotice=$_SESSION['form_list_notice'] ?? '';unset($_SESSION['form_list_notice']);if($formNotice): ?><p class="application-success" role="status"><?= e($formNotice) ?></p><?php endif; ?>
<section class="card"><div class="card-head"><h2>Forms <span class="count-pill"><?= count($forms) ?></span></h2></div>
<div class="list-toolbar"><div class="search-field"><label class="sr-only" for="record-search">Search forms</label><input id="record-search" type="search" data-record-search placeholder="Search forms by name or description"></div><span class="muted small" data-result-count role="status"><?= count($forms) ?> shown</span></div>
<div class="table-wrap"><table class="table form-list-table"><thead><tr><th>Form</th><th>Questions</th><th>Version</th><th>Actions</th></tr></thead><tbody>
<?php foreach($forms as $formId=>$form): ?><tr data-record><td><a class="person-link" href="<?= e(page_url($formPrefix.'-form',$formId)) ?>"><?= e($form['name']) ?></a><span class="muted small block form-list-description"><?= e($form['description']) ?></span></td><td><?= count(array_filter($form['fields'],static fn($field)=>!in_array($field['type'],['step','section'],true))) ?></td><td><?= $form['revision'] ?></td><td><div class="user-row-actions"><a class="btn" href="<?= e(page_url($formPrefix.'-form',$formId)) ?>"><?= icon('edit') ?> Edit</a><a class="btn" href="<?= e(page_url($formPrefix.'-form-preview',$formId)) ?>"><?= icon('eye') ?> Preview</a><?php require dirname(__DIR__,3).'/templates/form-delete-action.php'; ?></div></td></tr><?php endforeach; ?>
<?php if(!$forms): ?><tr><td colspan="4" class="record-detail muted">No forms yet. Create a form to get started.</td></tr><?php endif; ?>
</tbody></table></div><p class="filter-empty" data-filter-empty hidden>No forms match your search.</p></section>
