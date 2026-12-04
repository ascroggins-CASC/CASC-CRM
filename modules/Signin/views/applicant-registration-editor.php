<?php
use App\Modules\Signin\ApplicantPage;
use App\Modules\Signin\ApplicantRegistrationForm;

$schema = ApplicantRegistrationForm::schema(ApplicantPage::current());
$editorModule = 'Applicant sign-in';
$editorHeading = 'Create account form editor';
$editorSaveUrl = ApplicantRegistrationForm::url() . (!empty($registrationEditorEmbedded) ? '&embed=1' : '');
$editorRecords = 'applicants';
$editorTabs = null;
$editorCore = ['head' => [], 'tail' => []];
$editorSupportsMapping = false;
$editorFixedFields = true;
$editorIntro = 'Edit labels, help text, and field layout. Account fields keep their built-in validation.';
?>
<link rel="stylesheet" href="static/css/applications.css">
<script src="static/js/form-steps.js" defer></script>
<script src="static/js/form-editor.js" defer></script>
<?php if (empty($registrationEditorEmbedded)): ?>
    <a class="back-link" href="<?= e(page_url('signin') . '&tab=applicant&screen=register') ?>">&larr; Applicant sign-in</a>
    <p class="muted small"><?= e($editorIntro) ?></p>
<?php endif; ?>
<?php require dirname(__DIR__, 3) . '/templates/form-editor.php'; ?>
