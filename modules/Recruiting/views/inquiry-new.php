<?php
$p = $existingProspectId !== '' ? \App\Modules\Recruiting\DemoRecruitment::prospect($existingProspectId) : null;
$v = static fn ($key) => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$schema = \App\Modules\Recruiting\DemoRecruitmentForms::schema($inquiryFormId);
$inquiryDraftSlot = ($existingProspectId ?: 'new') . ($inquiryFormId === 'general' ? '' : ':' . $inquiryFormId);
$values = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
?>
<div class="page-head"><div><p class="eyebrow">RECRUITMENT · INQUIRY FORM</p><h1><?= e($schema['name']) ?></h1><p class="muted intro"><?= e($schema['description']) ?></p></div></div>

<?php if (count(\App\Modules\Recruiting\DemoRecruitmentForms::forms()) > 1): ?>
<form method="get" class="card list-settings"><input type="hidden" name="page" value="inquiry-new"><?php if ($existingProspectId !== ''): ?><input type="hidden" name="prospect" value="<?= e($existingProspectId) ?>"><?php endif; ?><label for="inquiry-form-choice">Recruitment form</label><div class="user-row-actions"><select id="inquiry-form-choice" name="form"><?php foreach (\App\Modules\Recruiting\DemoRecruitmentForms::forms() as $formKey => $formChoice): ?><option value="<?= e($formKey) ?>" <?= $inquiryFormId === $formKey ? 'selected' : '' ?>><?= e($formChoice['name']) ?></option><?php endforeach; ?></select><button class="btn" type="submit">Use form</button></div></form>
<?php endif; ?>
<div class="notice">Record the inquiry on behalf of the prospective student. It will be linked to their Recruitment prospect record.</div>
<?php if ($recruitmentErrors): ?><div class="application-errors" role="alert"><ul><?php foreach ($recruitmentErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" action="<?= e(page_url('inquiry-new') . ($inquiryFormId === 'general' ? '' : '&form=' . rawurlencode($inquiryFormId)) . ($existingProspectId !== '' ? '&prospect=' . rawurlencode($existingProspectId) : '')) ?>" class="card application-sheet inquiry-sheet" data-staged-form data-first-step="<?= e($schema['firstStep'] ?? 'Your details') ?>" data-draft-slot="staff-inquiry:<?= e($inquiryDraftSlot) ?>" data-draft-key="<?= e(\App\Core\DraftRecovery::key('staff-inquiry', $inquiryDraftSlot)) ?>" data-draft-version="<?= e(\App\Core\DraftRecovery::version($schema)) ?>" data-draft-post="<?= ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? 'true' : 'false' ?>">
<input type="hidden" name="form_id" value="<?= e($inquiryFormId) ?>"><input type="hidden" name="action" value="record-inquiry"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="prospect_id" value="<?= e($existingProspectId) ?>"><input type="hidden" name="form_revision" value="<?= $schema['revision'] ?>">
<div data-step-content>
<?php if ($p): ?><div class="notice">Another inquiry for <?= e($p['first_name'] . ' ' . $p['last_name']) ?> · <?= e($p['email']) ?></div><?php else: ?>
<div class="admin-fields"><?php foreach (['first_name' => ['First name', 'text', 100], 'last_name' => ['Last name', 'text', 100], 'email' => ['Email', 'email', 254], 'phone' => ['Phone (optional)', 'tel', 40], 'school' => ['School (optional)', 'text', 160], 'date_of_birth' => ['Date of birth (optional)', 'date', 10]] as $key => [$label, $type, $length]): ?><div class="application-field"><label for="<?= e($key) ?>"><?= e($label) ?></label><input id="<?= e($key) ?>" name="<?= e($key) ?>" type="<?= e($type) ?>" maxlength="<?= $length ?>" value="<?= e($v($key)) ?>" <?= in_array($key, ['first_name', 'last_name', 'email'], true) ? 'required' : '' ?>></div><?php endforeach; ?></div><?php endif; ?>
<?php require dirname(__DIR__, 3) . '/templates/form-fields.php'; ?>
<div class="application-field"><label for="contact-preference">How should Recruitment reach out?</label><select id="contact-preference" name="contact_preference"><?php foreach (['Email', 'Phone'] as $preference): ?><option <?= $v('contact_preference') === $preference ? 'selected' : '' ?>><?= e($preference) ?></option><?php endforeach; ?></select></div>
<div class="application-field"><label for="subject">What is your question about?</label><input id="subject" name="subject" maxlength="160" value="<?= e($v('subject')) ?>" placeholder="e.g. Program information or a campus visit" required></div>
<div class="application-field"><label for="message">How can we help?</label><textarea id="message" name="message" maxlength="4000" rows="5" required><?= e($v('message')) ?></textarea></div>
</div>
<div class="application-save-bar"><span class="muted small">Saves a prospect and inquiry only. No account, application, or email is created.</span><div data-step-actions><button type="submit" class="btn btn-primary" data-step-submit>Record inquiry</button></div></div></form>
