<?php // Shared module form designer. ?>
<?php
$fixedFields = $editorFixedFields ?? false;
$fieldGroupCatalog = $fixedFields ? [] : \App\Core\FormFieldGroups::catalog(\App\Modules\ValidationLists\DemoValidationLists::all());
$addressGroups=\App\Core\FormFieldGroups::ADDRESS_GROUPS;
?>
<?php if (($editorSupportsMapping ?? true) && ($_GET['tab'] ?? '') === 'mapping'): require __DIR__ . '/form-mapping.php'; return; endif; ?>
<div class="form-design-workspace form-design-inline">
<div class="designer-command-bar"><div><p class="eyebrow"><?= e(strtoupper($editorModule)) ?></p><h1<?= !empty($registrationEditorEmbedded) ? ' tabindex="-1"' : '' ?>><?= e($editorHeading ?? (($editorLibrary ?? false) ? 'Field group editor' : 'Form editor')) ?></h1></div><div class="builder-top-actions"><button class="btn" type="button" id="undo-form" disabled>Undo</button><button class="btn" type="button" id="preview-form"><?= icon('eye') ?> Preview</button><?php if (isset($editorPortalPreviewUrl)): ?><a class="btn" href="<?= e($editorPortalPreviewUrl) ?>" target="_blank" rel="noopener" title="Open the saved form in the applicant portal preview">Portal preview</a><?php endif; ?><button class="btn btn-primary" type="button" id="save-form"><?= icon('save') ?> <?= ($editorLibrary??false)?'Save group':'Save form' ?></button><?php if (!empty($registrationEditorEmbedded)): ?><button class="btn" type="button" data-applicant-close-registration>Close</button><?php endif; ?></div></div>
<?php if (!empty($registrationEditorEmbedded)): ?><p class="muted small applicant-registration-editor-intro"><?= e($editorIntro) ?></p><?php endif; ?>
<?php if ($editorTabs !== null): require $editorTabs; endif; ?>
<?php if ($editorSupportsMapping ?? true): ?><nav class="form-mapping-tabs" aria-label="Form configuration"><a href="<?= e(page_url($editorRoute,$id ?: 'general')) ?>" aria-current="page">Questions</a><a href="<?= e(page_url($editorRoute,$id ?: 'general').'&tab=mapping') ?>">Field mapping</a></nav><?php endif; ?>
<noscript><div class="notice">The visual form editor needs JavaScript.</div></noscript>
<div id="form-editor" class="form-editor" data-library-editor="<?= ($editorLibrary??false)?'true':'false' ?>" data-fixed-fields="<?= $fixedFields ? 'true' : 'false' ?>" data-max-fields="<?= $editorMaxFields ?? \App\Modules\Applications\DemoApplications::MAX_FIELDS ?>" data-inline-editor="true" data-csrf="<?= e(\App\Core\DemoAccess::token()) ?>" data-save-url="<?= e($editorSaveUrl ?? page_url($editorRoute)) ?>" data-record-label="<?= e($editorRecords) ?>" data-manage-lists="<?= $canView('validation-lists') ? 'true' : 'false' ?>">
<section class="builder-canvas-area" aria-label="Form canvas">
<div class="designer-section-bar"><span class="designer-section-current">Questions</span><span id="field-count" class="muted small"></span></div>
<div class="builder-canvas-toolbar"><span><span class="builder-status-dot" aria-hidden="true"></span> <span id="form-save-state" role="status">Saved · Version <?= $schema['revision'] ?></span></span><span class="muted small">Changes save with <?= ($editorLibrary??false)?'Save group':'Save form' ?></span></div>
<div class="designer-title-card"><div class="builder-top-name"><label for="form-name"><?= ($editorLibrary??false)?'Group name':'Form name' ?></label><input id="form-name" value="<?= e($schema['name']) ?>" maxlength="120" placeholder="<?= ($editorLibrary??false)?'Untitled group':'Untitled form' ?>" required></div><div class="builder-form-identity"><label class="sr-only" for="form-description"><?= ($editorLibrary??false)?'Group description':'Form introduction' ?></label><textarea id="form-description" maxlength="1000" rows="2" placeholder="<?= ($editorLibrary??false)?'Group description':'Form description' ?>"><?= e($schema['description']) ?></textarea></div></div>
<?php if ($fixedFields || ($editorLibrary ?? false)): ?><input type="hidden" id="first-step-title" value="<?= e($fixedFields ? ($schema['firstStep'] ?? 'Your details') : 'Group questions') ?>"><?php else: ?><details class="builder-first-step"><summary>Steps and navigation</summary><div><label for="first-step-title">First step title</label><input id="first-step-title" value="<?= e($schema['firstStep'] ?? 'Your details') ?>" maxlength="120" required><p class="muted small">Add a step to give applicants Next and Back navigation.</p></div></details><?php endif; ?>
<?php $coreGroup = $editorCore['head']; if($coreGroup !== []) require __DIR__ . '/form-editor-core.php'; ?>
<div id="builder-fields"></div><?php if (!$fixedFields): ?><button type="button" class="builder-add-bottom" data-add-field="text"><?= icon('plus') ?> Add question</button><?php endif; ?>
<?php $coreGroup = $editorCore['tail']; if ($coreGroup !== []): require __DIR__ . '/form-editor-core.php'; endif; ?>
<?php if (!$fixedFields): ?><p class="muted small builder-bottom-note">Select a question to edit it. Existing <?= e($editorRecords) ?> keep their original answers.</p>
<details class="designer-shared-help"><summary>Using shared validation lists</summary><p class="muted small"><?= e($editorListNote) ?><?php if ($canView('validation-lists')): ?> <a href="<?= e(page_url('validation-lists')) ?>">Manage validation lists</a><?php endif; ?></p></details><?php endif; ?>
</section>
<aside<?= $fixedFields ? ' hidden' : '' ?> class="designer-insert-toolbar" aria-label="Add form content">
<?php if(!($editorLibrary??false) && array_intersect_key($fieldGroupCatalog,$addressGroups)): ?><button type="button" id="add-address" title="Add an address"><span aria-hidden="true"><?= icon('home') ?></span><span>Address</span></button><?php endif; ?>
<?php if($fieldGroupCatalog!==[]): ?><button type="button" id="add-field-group" title="Add a reusable field group"><span aria-hidden="true"><?= icon('list') ?></span><span>Field Group</span></button><?php endif; ?>
<?php foreach (['text' => ['+', 'Question'], 'select' => ['☷', 'Dropdown'], 'section' => ['Tt', 'Heading'], 'step' => ['⇥', 'Step']] as $type => [$symbol, $label]): if(($editorLibrary??false)&&$type==='step')continue; ?><button type="button" data-add-field="<?= e($type) ?>" title="Add <?= e(strtolower($label)) ?>"><span aria-hidden="true"><?= e($symbol) ?></span><span><?= e($label) ?></span></button><?php endforeach; ?>
</aside>
<div class="designer-settings-parking" hidden><span id="inspector-description"></span><div id="field-settings"></div></div>
</div>
<dialog class="form-preview-dialog" id="form-preview" aria-labelledby="preview-title"><div class="preview-dialog-head"><div><span class="eyebrow">FORM PREVIEW</span><h2 id="preview-title">Form preview</h2></div><button type="button" class="btn" id="close-preview">Close preview</button></div><form id="preview-fields" class="preview-form" data-preview-navigation="true" novalidate></form><div class="preview-dialog-foot muted small">Preview only. Nothing entered here is saved.</div></dialog>
<dialog class="editor-leave-dialog" id="group-move-dialog" aria-labelledby="group-move-title" aria-describedby="group-move-description">
    <h2 id="group-move-title">Move question down</h2>
    <p id="group-move-description"></p>
    <div class="editor-leave-actions">
        <button type="button" class="btn" id="cancel-group-move" autofocus>Cancel</button>
        <button type="button" class="btn" id="move-question-out-of-group">Move out of group</button>
        <button type="button" class="btn btn-primary" id="keep-question-in-group">New row in group</button>
    </div>
</dialog>
<dialog class="editor-leave-dialog" id="leave-form-dialog" aria-labelledby="leave-form-title" aria-describedby="leave-form-description">
    <h2 id="leave-form-title">Unsaved form changes</h2>
    <p id="leave-form-description">Save your changes before leaving, or leave without saving them.</p>
    <p id="leave-form-status" class="muted small" role="status" aria-live="polite"></p>
    <div class="editor-leave-actions"><button type="button" class="btn" id="keep-editing-form" autofocus>Keep editing</button><button type="button" class="btn" id="discard-form-and-leave">Leave without saving</button><button type="button" class="btn btn-primary" id="save-form-and-leave">Save and leave</button></div>
</dialog>
<dialog id="customize-choices-dialog" class="customize-choices-dialog" aria-labelledby="customize-choices-title" aria-describedby="customize-choices-description">
<div class="customize-choices-head"><h2 id="customize-choices-title">Customize choices</h2><button type="button" class="btn" id="close-customize-choices">Close</button></div>
<p id="customize-choices-description" class="muted small">Uncheck choices you do not want to offer on this question. The shared validation list and other forms stay unchanged. New active choices added to the shared list will be included automatically.</p>
<form id="customize-choices-search-form" class="customize-choices-search"><label class="sr-only" for="customize-choices-search">Search choices</label><input type="search" id="customize-choices-search" maxlength="120" placeholder="Search by name or code"><button type="submit" class="btn">Search</button><button type="button" class="btn" id="customize-choices-all">Include all</button></form>
<p id="customize-choices-status" class="muted small" role="status"></p><p id="customize-choices-error" class="customize-choices-error" role="alert"></p>
<div id="customize-choices-rows" class="customize-choices-rows"></div>
<div class="customize-choices-paging"><button type="button" class="btn" id="customize-choices-previous">Previous</button><span id="customize-choices-page" class="muted small"></span><button type="button" class="btn" id="customize-choices-next">Next</button></div>
<p class="muted small"><?= ($editorLibrary??false)?'Save the group':'Save the form' ?> to keep your changes. Existing submissions keep their original choices.</p>
<div class="customize-choices-actions"><button type="button" class="btn" id="cancel-customize-choices">Cancel</button><button type="button" class="btn btn-primary" id="apply-customize-choices">Apply choices</button></div>
</dialog>
<?php if($fieldGroupCatalog!==[]): ?>
<dialog class="field-group-dialog" id="field-group-dialog" aria-labelledby="field-group-title" aria-describedby="field-group-intro">
<div class="field-group-dialog-head"><h2 id="field-group-title">Add a field group</h2><button type="button" class="btn" id="close-field-group">Close</button></div>
<p class="muted" id="field-group-intro">Start with a familiar set of questions. Labels, help text, required status and layout remain editable; CRM assignments stay consistent.</p>
<div class="field-group-picker"><div id="field-group-options" class="field-group-options" role="group" aria-label="Available field groups"></div><section class="field-group-detail" aria-labelledby="field-group-detail-title"><h3 id="field-group-detail-title">Choose a group</h3><p id="field-group-description" class="muted small"></p><ul id="field-group-preview"></ul></section></div>
<p id="field-group-context" class="muted small"></p><label id="field-group-replace-label" class="field-group-replace" hidden><input type="checkbox" id="field-group-replace"> Replace this empty question</label>
<p id="field-group-status" class="small" role="status" aria-live="polite"></p>
<div class="field-group-dialog-actions"><button type="button" class="btn" id="cancel-field-group">Cancel</button><button type="button" class="btn btn-primary" id="insert-field-group" disabled>Add fields</button></div>
</dialog>
<?php endif; ?>
<?php $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR; ?>
<script type="application/json" id="application-schema"><?= json_encode(\App\Modules\ValidationLists\DemoValidationLists::definitionSchema($schema), $jsonFlags) ?></script>
<script type="application/json" id="form-core-fields"><?= json_encode($editorCore, $jsonFlags) ?></script>
<script type="application/json" id="validation-list-catalog"><?= json_encode($fixedFields ? [] : \App\Modules\ValidationLists\DemoValidationLists::editorCatalog(), $jsonFlags) ?></script>
<script type="application/json" id="field-group-catalog"><?= json_encode($fieldGroupCatalog,$jsonFlags) ?></script>
<script type="application/json" id="address-group-labels"><?= json_encode($addressGroups,$jsonFlags) ?></script>
<script type="application/json" id="field-group-bindings"><?= json_encode(\App\Core\FormFieldGroups::fieldDefinitions($schema['fields']),$jsonFlags) ?></script>

</div>
