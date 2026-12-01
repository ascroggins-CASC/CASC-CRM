<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark"><title>Request information | Campus Recruitment</title>
    <script src="static/js/theme-init.js"></script>
    <?php require dirname(__DIR__,3).'/templates/postal-lookup-assets.php'; ?>
    <link rel="icon" href="<?= e(\App\Modules\Theme\ThemeSettings::current()['favicon'] ?? 'static/favicon.svg') ?>">
    <link rel="stylesheet" href="static/css/app.css"><link rel="stylesheet" href="static/css/crm.css"><link rel="stylesheet" href="static/css/applications.css">
    <link rel="stylesheet" href="static/css/validation-lists.css"><script src="static/js/info-help.js" defer></script>
    <style><?= \App\Modules\Theme\ThemeSettings::css() ?></style>
    <script src="static/js/form-branching.js" defer></script>
    <script src="static/js/choice-search.js" defer></script>
    <script src="static/js/form-steps.js" defer></script>
    <script src="static/js/draft-recovery.js" defer></script>
</head>
<body class="inquirer-page">
<?= \App\Core\DraftRecovery::receipts() ?>
<a class="skip-link" href="#inquiry-content">Skip to inquiry form</a>
<header class="inquirer-header"><span class="brand-mark" aria-hidden="true">C</span><strong>Campus Recruitment</strong><span class="muted small">Your next step starts here.</span></header>
<main id="inquiry-content" class="inquirer-content" tabindex="-1">
    <div class="demo-banner"><span><strong>Preview</strong> Use fictional information. Sending saves to this browser's demo session; email is not connected.</span></div>
    <?php if ($sent): ?>
    <section class="card application-sheet" aria-labelledby="sent-heading"><p class="eyebrow">INQUIRY RECEIVED</p><h1 id="sent-heading">Thanks for reaching out.</h1><p class="muted intro">Your question has been saved for Recruitment to review.</p><p class="muted">You haven't created an account or submitted an admissions application.</p><p class="inquirer-next"><a class="btn btn-primary" href="<?= e($visitorUrl) ?>">Ask another question</a></p></section>
    <?php else: ?>
    <div class="page-head"><div><p class="eyebrow">LET'S TALK ABOUT YOUR FUTURE</p><h1><?= e($schema['name']) ?></h1><p class="muted intro"><?= e($schema['description']) ?></p></div></div>
    <?php if ($errors): ?><div class="application-errors" role="alert"><h2>Please check your information.</h2><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" action="<?= e($visitorUrl) ?>" class="card application-sheet" data-staged-form data-first-step="<?= e($schema['firstStep'] ?? 'Your details') ?>" data-draft-slot="visitor-inquiry<?= $formId === 'general' ? '' : ':' . e($formId) ?>" data-draft-key="<?= e(\App\Core\DraftRecovery::key('visitor-inquiry', $visitorDraftRecord)) ?>" data-draft-version="<?= e(\App\Core\DraftRecovery::version($schema)) ?>" data-draft-post="<?= ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? 'true' : 'false' ?>">
        <input type="hidden" name="form_id" value="<?= e($formId) ?>"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="submission" value="<?= e($_SESSION['inquirer_submissions'][$formId]) ?>">
        <input type="hidden" name="form_revision" value="<?= $schema['revision'] ?>">
        <div data-step-content>
        <h2>A little about you</h2><p class="muted small">Fields marked * are required.</p>
        <div class="admin-fields">
        <?php foreach (['first_name' => ['First name *', 'text', 100, 'given-name'], 'last_name' => ['Last name *', 'text', 100, 'family-name'], 'email' => ['Email *', 'email', 254, 'email'], 'phone' => ['Phone (optional)', 'tel', 40, 'tel'], 'school' => ['Current or most recent school (optional)', 'text', 160, 'organization']] as $key => [$label, $type, $limit, $autocomplete]): ?>
            <div class="application-field"><label for="inquirer-<?= e($key) ?>"><?= e($label) ?></label><input id="inquirer-<?= e($key) ?>" name="<?= e($key) ?>" type="<?= e($type) ?>" maxlength="<?= $limit ?>" autocomplete="<?= e($autocomplete) ?>" value="<?= e($value($key)) ?>" <?= in_array($key, ['first_name', 'last_name', 'email'], true) ? 'required' : '' ?>></div>
        <?php endforeach; ?>
        </div>
        <div class="application-field"><label for="inquirer-dob">Date of birth (optional)</label><input id="inquirer-dob" name="date_of_birth" type="date" autocomplete="bday" max="<?= e(date('Y-m-d')) ?>" value="<?= e($value('date_of_birth')) ?>" aria-describedby="dob-help"><p id="dob-help" class="muted small">This can help connect your inquiry if you choose to apply later.</p></div>
        <?php require dirname(__DIR__, 3) . '/templates/form-fields.php'; ?>
        <h2>How can we help?</h2>
        <div class="application-field"><label for="inquirer-preference">Preferred way to reach you *</label><select id="inquirer-preference" name="contact_preference" required><?php foreach (['Email', 'Phone'] as $preference): ?><option <?= $value('contact_preference') === $preference ? 'selected' : '' ?>><?= e($preference) ?></option><?php endforeach; ?></select></div>
        <div class="application-field"><label for="inquirer-subject">What is your question about? *</label><input id="inquirer-subject" name="subject" maxlength="160" value="<?= e($value('subject')) ?>" placeholder="e.g. Nursing program or a campus visit" required></div>
        <div class="application-field"><label for="inquirer-message">Your question *</label><textarea id="inquirer-message" name="message" rows="5" maxlength="4000" required><?= e($value('message')) ?></textarea></div>
        </div>
        <div class="application-save-bar"><span class="muted small">An information request only. Applying for admission is a separate step.</span><div data-step-actions><button class="btn btn-primary" type="submit" data-step-submit>Send inquiry</button></div></div>
    </form>
    <?php endif; ?>
</main>
</body>
</html>
