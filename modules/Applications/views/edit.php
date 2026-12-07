<?php
$existing = $id !== '' ? \App\Modules\Applications\DemoApplications::record($id) : null;
$formId = $existing['form_id'] ?? ($existing !== null ? 'general' : $applicationFormId);
$schema = $existing['schema'] ?? \App\Modules\Applications\DemoApplications::schema($formId);
$draftSlot = $id ?: ($formId === 'general' ? 'new' : 'new-' . $formId);
$recoverySchema = $schema + ['identityFields' => 3];
if ($existing === null && \App\Core\SampleData::disabled()) { $recoverySchema['fixtureDataRemoved'] = true; }
$canOpenFormEditor = $canView('application-form') && isset(\App\Modules\Applications\DemoApplications::forms()[$formId]);
$scalar = static fn ($value): string => is_string($value) ? $value : '';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$profile = \App\Modules\Applications\DemoApplicantProfile::current();
$names = $existing !== null ? \App\Modules\Applications\DemoApplicantProfile::names($existing) : $profile;
$postedNames = \App\Modules\Applications\DemoApplicantProfile::names(['name' => $scalar($_POST['applicant_name'] ?? '')]);
$applicantFirst = $isPost ? $scalar($_POST['applicant_first_name'] ?? $postedNames['first_name']) : $names['first_name'];
$applicantLast = $isPost ? $scalar($_POST['applicant_last_name'] ?? $postedNames['last_name']) : $names['last_name'];
$optionalNames = \App\Modules\Applications\DemoApplicantProfile::optionalNames($existing ?? $profile);
$applicantMiddle = $isPost ? $scalar($_POST['applicant_middle_name'] ?? $optionalNames['middle_name']) : $optionalNames['middle_name'];
$applicantSuffix = $isPost ? $scalar($_POST['applicant_suffix'] ?? $optionalNames['suffix']) : $optionalNames['suffix'];
$applicantEmail = $isPost ? $scalar($_POST['applicant_email'] ?? '') : ($existing['email'] ?? $profile['email']);
$values = $isPost ? (is_array($_POST['answers'] ?? null) ? $_POST['answers'] : []) : ($existing['values'] ?? []);
$revision = $isPost ? $scalar($_POST['revision'] ?? '') : (string) ($existing['revision'] ?? $schema['revision']);
$schema = \App\Modules\Applications\DemoApplicantProfile::withoutOptionalNameFields($schema);
$coreFields = \App\Modules\Applications\DemoApplicantProfile::visibleCoreFields($schema)['head'];
$identityInputs = [
    'core_first_name' => ['first_name', $applicantFirst, 100, 'given-name'],
    'core_last_name' => ['last_name', $applicantLast, 100, 'family-name'],
    'core_middle_name' => ['middle_name', $applicantMiddle, 100, 'additional-name'],
    'core_suffix' => ['suffix', $applicantSuffix, 100, 'honorific-suffix'],
    'core_email' => ['email', $applicantEmail, 254, 'email'],
];
?>
<a class="back-link" href="<?= e(page_url('admissions')) ?>">&larr; Admissions</a>
<?php if($existing && isset($existing['workflow'])): $applicationWorkflow=$existing['workflow'];require dirname(__DIR__,2).'/Workflows/views/application.php';endif; ?>
<?php if($existing && $canView('application-import')): ?><p><a class="btn" href="<?= e(page_url('application-import',$id)) ?>">Review Colleague import</a></p><?php endif; ?>
<div class="page-head"><div><p class="eyebrow">ADMISSIONS APPLICATION</p><h1><?= $existing ? 'Edit application' : 'Start a new application.' ?></h1><p class="muted intro">Save a little now. Come back when you have the rest.</p></div><?= badge($existing['status'] ?? 'Draft') ?></div>
<?php if (isset($_GET['saved']) && !$isPost): ?><div class="application-success" role="status">Application saved in your current session. Nothing has been sent to Colleague.</div><?php endif; ?>
<?php if ($applicationErrors !== []): ?><div class="application-errors" role="alert"><h2>Check these details</h2><ul><?php foreach ($applicationErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="application-entry-layout">
<form method="post" action="<?= e(page_url('application-edit', $id) . ($existing === null ? '&form=' . rawurlencode($formId) : '')) ?>" class="application-entry" data-staged-form data-first-step="<?= e($schema['firstStep'] ?? 'Your details') ?>" data-draft-slot="application:<?= e($draftSlot) ?>" data-draft-key="<?= e(\App\Core\DraftRecovery::key('application', $draftSlot)) ?>" data-draft-version="<?= e(\App\Core\DraftRecovery::version($recoverySchema, $id !== '' ? $revision : 0)) ?>" data-draft-post="<?= $isPost ? 'true' : 'false' ?>">
    <input type="hidden" name="form_id" value="<?= e($formId) ?>"><input type="hidden" name="action" value="save-application"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="revision" value="<?= e($revision) ?>">
    <section class="card application-sheet"><div class="application-sheet-heading"><span class="eyebrow">APPLICATION FORM · VERSION <?= $schema['revision'] ?></span><h2><?= e($schema['name']) ?></h2><p class="muted"><?= e($schema['description']) ?></p></div>
        <div data-step-content>
        <div class="application-section"><h2>Applicant details</h2><p class="muted small"><?= $existing ? 'These details belong to this application and can be edited.' : 'Enter the legal name and email for this applicant.' ?></p></div>
        <div class="application-core-fields">
        <?php foreach ($coreFields as $core):
            [$key, $value, $maxLength, $autocomplete] = $identityInputs[$core['id']];
            $inputId = 'applicant-' . str_replace('_', '-', $key);
            $help = $core['help'];
        ?>
            <div class="application-field">
                <label for="<?= e($inputId) ?>"><?= e($core['label']) ?>
                    <?php if ($core['required']): ?><span class="required-mark">*</span>
                    <?php else: ?><span class="muted small">(optional)</span><?php endif; ?>
                </label>
                <input type="<?= e($core['type']) ?>" id="<?= e($inputId) ?>" name="applicant_<?= e($key) ?>" value="<?= e($value) ?>" maxlength="<?= $maxLength ?>" <?= $core['required'] ? 'required' : '' ?> autocomplete="<?= e($autocomplete) ?>" <?= $help !== '' ? 'aria-describedby="' . e($inputId . '-help') . '"' : '' ?>>
                <?php if ($help !== ''): ?><p class="muted small" id="<?= e($inputId . '-help') ?>"><?= e($help) ?></p><?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
        <?php require dirname(__DIR__, 3) . '/templates/form-fields.php'; ?>
        </div>
        <div class="application-save-bar"><span class="muted small">* Required before review. Drafts can be incomplete.</span><div data-step-actions><button type="submit" class="btn" name="status" value="Draft" data-step-draft formnovalidate>Save draft</button><button type="submit" class="btn btn-primary" name="status" value="Ready for review" data-step-submit>Save as ready for review</button></div></div>
    </section>
</form>
<aside class="application-entry-note"><h2>A little at a time.</h2><p class="muted">A draft only needs an applicant name. Required fields are checked when you mark the application ready for review.</p><div class="notice">Fictional data only. Saved forms and records belong to this browser’s demo session.</div><p class="muted small">Each application keeps the version of the form it started with, so later form edits won’t remove existing answers.</p><?php if ($canOpenFormEditor): ?><a class="small" href="<?= e(page_url('application-form', $formId)) ?>">Open the form editor &rarr;</a><?php endif; ?></aside>
</div>
