<?php $showSessionWarning = $liveApplicant && $applicant !== null; ?>
<?php $fullPageCover = ($screen === 'register' || $settings['appearance'] === 'panorama') && $settings['background'] !== ''; ?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($settings['title']) ?> | <?= e($siteTheme['name'] ?: \App\Modules\Theme\ThemeSettings::PRODUCT_NAME) ?></title>
    <link rel="icon" href="<?= e($siteTheme['favicon'] ?? 'static/favicon.svg') ?>">
    <link rel="stylesheet" href="static/css/app.css">
    <link rel="stylesheet" href="static/css/crm.css">
    <style><?= \App\Modules\Theme\ThemeSettings::css() ?></style>
    <?php if ($screen === 'register') { require dirname(__DIR__, 3) . '/templates/postal-lookup-assets.php'; } ?>
    <?php if ($showSessionWarning): ?><link rel="stylesheet" href="static/css/session-warning.css"><?php endif; ?>
    <script src="static/js/applicant-signin.js" defer></script>
</head>
<body class="applicant-portal-page<?= $fullPageCover ? ' has-panoramic-cover' : '' ?>"<?php if ($fullPageCover): ?> style="--applicant-background-lighting:<?= $settings['background_lighting'] ?>"<?= $settings['background_lighting'] >= 65 ? ' data-light-photo' : '' ?><?php endif; ?>>
<?php if ($fullPageCover): ?><img class="applicant-page-cover" src="<?= e($settings['background']) ?>" alt=""><?php endif; ?>
<a class="skip-link" href="#applicant-entry">Skip to applicant portal</a>
<main id="applicant-entry" class="applicant-entry">
    <?php require __DIR__ . '/applicant-card.php'; ?>
</main>
<?php require __DIR__ . '/applicant-attribution.php'; ?>
<?php if ($showSessionWarning): ?>
    <?php $sessionWarning = \App\Modules\Signin\ApplicantAccounts::sessionStatus(); ?>
    <?php $sessionStatusUrl = $sessionCsrf = ''; $sessionSignIn = './applicant.php'; ?>
    <?php require dirname(__DIR__, 3) . '/templates/session-warning.php'; ?>
<?php endif; ?>
</body>
</html>
