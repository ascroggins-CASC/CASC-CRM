<?php $campusName = $siteTheme['name'] ?: \App\Modules\Theme\ThemeSettings::WORKSPACE_LABEL; ?>
<!doctype html>
<html lang="en" data-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light dark"><link rel="icon" href="<?= e($siteTheme['favicon'] ?? 'static/favicon.svg') ?>"><title>Sign in | <?= e($campusName) ?></title><script src="static/js/theme-init.js"></script><link rel="stylesheet" href="static/css/app.css"><link rel="stylesheet" href="static/css/applications.css"><link rel="stylesheet" href="static/css/crm.css"><style><?= \App\Modules\Theme\ThemeSettings::css() ?></style></head>
<body class="staff-login-page"><main class="staff-login"><form method="post" class="card admin-form-card" action="login.php"><p class="eyebrow"><?= e($campusName) ?></p><h1>Staff sign in</h1><p class="muted">Use your CRM username and password.</p>
<?php if ($error !== ''): ?><div class="application-errors" role="alert"><?= e($error) ?></div><?php endif; ?>
<input type="hidden" name="csrf" value="<?= e(\App\Core\StaffAuth::csrf()) ?>">
<div class="field"><label for="login-username">Username</label><input id="login-username" name="username" maxlength="64" autocomplete="username" required autofocus></div>
<div class="field"><label for="login-password">Password</label><input id="login-password" type="password" name="password" maxlength="128" autocomplete="current-password" required></div>
<div class="admin-actions"><button class="btn btn-primary" type="submit">Sign in</button></div><p class="muted small">Forgot your password? Contact your CRM administrator.</p></form></main><?php require dirname(__DIR__, 3) . '/templates/staff-attribution.php'; ?></body></html>
