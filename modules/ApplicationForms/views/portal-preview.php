<?php
$siteTheme = \App\Modules\Theme\ThemeSettings::current();
$portalPreview = true;
$portalUrl = page_url('application-form-preview', $id ?: 'general') . '&portal=1';
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Admissions | <?= e($siteTheme['name'] ?: \App\Modules\Theme\ThemeSettings::PRODUCT_NAME) ?></title>
    <link rel="icon" href="<?= e($siteTheme['favicon'] ?? 'static/favicon.svg') ?>">
    <link rel="stylesheet" href="static/css/app.css">
    <link rel="stylesheet" href="static/css/crm.css">
    <link rel="stylesheet" href="static/css/applications.css">
    <link rel="stylesheet" href="static/css/validation-lists.css">
    <style><?= \App\Modules\Theme\ThemeSettings::css() ?></style>
    <script src="static/js/info-help.js" defer></script>
    <script src="static/js/form-branching.js" defer></script>
    <script src="static/js/choice-search.js" defer></script>
    <script src="static/js/form-preview.js" defer></script>
    <script src="static/js/form-steps.js" defer></script>
    <?php require dirname(__DIR__, 3) . '/templates/postal-lookup-assets.php'; ?>
</head>
<body>
<a class="skip-link" href="#applicant-content">Skip to application</a>
<header class="inquirer-header">
    <span class="brand-mark" aria-hidden="true"><?php if (!empty($siteTheme['brand_icon'])): ?><img src="<?= e($siteTheme['brand_icon']) ?>" alt=""><?php else: ?>C<?php endif; ?></span>
    <strong><?= e($siteTheme['name'] ?: 'Campus') ?></strong>
    <span class="muted small">Applicant portal preview</span>
    <?php if ($localPreview): ?><a class="btn" href="./applicant.php">Preview applicant sign-in</a><?php endif; ?>
</header>
<main id="applicant-content" class="inquirer-content" tabindex="-1">
    <div class="notice" role="note">Use fictional information. This preview uses the saved form and does not submit or save answers.</div>
    <?php require __DIR__ . '/preview.php'; ?>
    <section class="card application-sheet" id="portal-preview-confirmation" hidden>
        <h2 tabindex="-1">Sample application complete</h2>
        <p class="muted">This is the confirmation applicants would see after submitting. No application was created.</p>
        <p class="inquirer-next"><a class="btn" href="<?= e($portalUrl) ?>">Try the form again</a></p>
    </section>
</main>
</body>
</html>
