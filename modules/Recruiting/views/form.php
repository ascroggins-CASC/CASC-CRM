<?php
$schema = \App\Modules\Recruiting\DemoRecruitmentForms::forms()[$id ?: 'general'];
$editorSaveUrl = page_url('recruitment-form', $id ?: 'general');
?><a class="back-link" href="<?= e(\App\Core\FormNavigation::url('recruitment')) ?>">&larr; Recruitment forms</a><?php
$editorModule = 'Recruitment';
$editorHeading = 'Build the next conversation.';
$editorRoute = 'recruitment-form';
$editorRecords = 'inquiries';
$editorListNote = 'Use Admissions-maintained validation lists in dropdown and single-choice fields. Recruitment can use these choices but cannot change their codes, labels, or availability.';
$editorTabs = null;
$editorCore = \App\Modules\Recruiting\DemoRecruitmentForms::coreFields();
require dirname(__DIR__, 3) . '/templates/form-editor.php';
