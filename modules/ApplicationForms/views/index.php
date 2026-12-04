<?php
$schema = \App\Modules\Applications\DemoApplications::forms()[$id ?: 'general'];
$schema = \App\Modules\Applications\DemoApplicantProfile::withoutOptionalNameFields($schema);
$editorSaveUrl = page_url('application-form', $id ?: 'general');
?><a class="back-link" href="<?= e(\App\Core\FormNavigation::url('admissions')) ?>">&larr; Admissions forms</a><?php
$editorModule = 'Admissions';
$editorNameAtTop = true;
$editorHeading = 'Build a better first step.';
$editorRoute = 'application-form';
$editorPortalPreviewUrl = page_url('application-form-preview', $id ?: 'general') . '&portal=1';
$editorRecords = 'applications';
$editorListNote = 'Shared choices are maintained by Admissions Admin. Select a validation list in a dropdown or single-choice field.';
$editorTabs = null;
$editorCore = \App\Modules\Applications\DemoApplicantProfile::coreFields(true);
$editorCoreText = true;
require dirname(__DIR__, 3) . '/templates/form-editor.php';
