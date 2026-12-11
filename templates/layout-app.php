<?php $siteTheme = \App\Modules\Theme\ThemeSettings::current(); $campusName = $siteTheme['name'] ?: \App\Modules\Theme\ThemeSettings::WORKSPACE_LABEL; $signedInUser = \App\Core\StaffAuth::enabled() ? \App\Core\StaffAuth::user() : null; ?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($title) ?> | <?= e($campusName) ?></title>
    <?php $initialPalette = \App\Modules\Theme\ThemeSettings::paletteColors($siteTheme); ?>
    <style id="initial-theme">
        :root { --bg: <?= e($initialPalette['light']['bg']) ?>; background: var(--bg); color-scheme: light; }
        :root[data-theme="dark"] { --bg: <?= e($initialPalette['dark']['bg']) ?>; color-scheme: dark; }
    </style>
    <script><?php readfile(dirname(__DIR__) . '/public/static/js/theme-init.js'); ?></script>
    <?php if ($page === 'theme'): ?>
        <link rel="stylesheet" href="static/css/validation-lists.css">
        <script src="static/js/info-help.js" defer></script>
        <script src="static/js/image-upload.js" defer></script>
        <script src="static/js/theme-icons.js" defer></script>
    <?php endif; ?>
    <link rel="icon" href="<?= e($siteTheme['favicon'] ?? 'static/favicon.svg') ?>">
    <link rel="stylesheet" href="static/css/app.css">
    <?php $useVersionedCrmStyles = in_array($page, ['validation-list-edit', 'application-form', 'recruitment-form', 'scholarship-form', 'employment-form', 'field-group'], true) || ($page === 'signin' && ($_GET['tab'] ?? '') === 'applicant'); ?>
    <link rel="stylesheet" href="static/css/crm.css<?= $useVersionedCrmStyles ? '?v=' . filemtime(dirname(__DIR__) . '/public/static/css/crm.css') : '' ?>">
    <style id="saved-site-theme"><?= \App\Modules\Theme\ThemeSettings::css() ?></style>
    <?php if ($page === 'api-config'): ?><link rel="stylesheet" href="static/css/applications.css"><?php endif; ?>
    <script src="static/js/app.js" defer></script>
    <script src="static/js/demo.js" defer></script>
    <?php require __DIR__.'/postal-lookup-assets.php'; ?>
    <?php if($page==='field-groups'): ?><script src="static/js/field-group-list.js" defer></script><?php endif; ?>
    <?php if (in_array($page, ['validation-lists', 'validation-list-edit'], true)): ?><script src="static/js/validation-list-table.js?v=<?= filemtime(dirname(__DIR__) . '/public/static/js/validation-list-table.js') ?>" defer></script><?php endif; ?>
    <?php if (in_array($page,['admissions','recruiting'],true)): ?><script src="static/js/application-chooser.js" defer></script><?php endif; ?>
    <?php if($page==='recruiting'): ?><script src="static/js/recruitment-tabs.js" defer></script><?php endif; ?>
    <?php if (in_array($page, ['application-form-preview', 'recruitment-form-preview','scholarship-form-preview','employment-form-preview','field-group-preview'], true)): ?><script src="static/js/form-preview.js" defer></script><?php endif; ?>
    <?php if (in_array($page, ['form-editor','application-forms', 'recruitment-forms','scholarship-forms','employment-forms'], true)): ?><script src="static/js/form-list.js" defer></script><?php endif; ?>
    <?php if ($signedInUser): ?><link rel="stylesheet" href="static/css/session-warning.css"><?php endif; ?>
    <?php if ($signedInUser && $page !== 'profile'): ?><script src="static/js/profile.js" defer></script><?php endif; ?>
    <?php if ($applicationPage || $recruitmentPage || $additionalFormModule !== null): ?>
        <link rel="stylesheet" href="static/css/applications.css">
        <link rel="stylesheet" href="static/css/validation-lists.css">
        <script src="static/js/info-help.js" defer></script>
        <script src="static/js/form-branching.js" defer></script>
        <script src="static/js/choice-search.js" defer></script>
        <script src="static/js/form-steps.js" defer></script>
        <?php if (in_array($page, ['application-form', 'recruitment-form','scholarship-form','employment-form','field-group'], true)): ?><script src="static/js/choice-customizer.js" defer></script><script src="static/js/field-groups.js" defer></script><script src="static/js/form-editor.js?v=<?= filemtime(dirname(__DIR__) . '/public/static/js/form-editor.js') ?>" defer></script><script src="static/js/form-mapping.js" defer></script><?php endif; ?>
        <?php if ($page === 'validation-list-edit'): ?><script src="static/js/validation-lists.js?v=<?= filemtime(dirname(__DIR__) . '/public/static/js/validation-lists.js') ?>" defer></script><script src="static/js/api-resource-explorer.js?v=<?= filemtime(dirname(__DIR__) . '/public/static/js/api-resource-explorer.js') ?>" defer></script><?php endif; ?>
    <?php endif; ?>
    <script src="static/js/draft-recovery.js" defer></script>
    <?php if ($page === 'api-config'): ?><script src="static/js/api-config.js" defer></script><?php endif; ?>
    <?php if ($isAdmin && isset($adminPages[$page]) && $page !== 'api-config'): ?><script src="static/js/admin-demo.js" defer></script><?php endif; ?>
</head>
<?php if ($applicantSigninSettings && $registrationEditorRequested && ($_GET['embed'] ?? '') === '1'): ?>
<body class="applicant-registration-embedded">
    <main id="main-content"><?php
        $registrationEditorEmbedded = true;
        require_once dirname(__DIR__) . '/modules/Signin/ApplicantRegistrationForm.php';
        require dirname(__DIR__) . '/modules/Signin/views/applicant-registration-editor.php';
    ?></main>
<?php if ($signedInUser && ($sessionWarning = \App\Core\StaffAuth::sessionStatus()) !== null): ?>
    <?php $sessionStatusUrl = page_url('session-status'); $sessionSignIn = './login.php'; $sessionCsrf = \App\Core\StaffAuth::csrf(); ?>
    <?php require __DIR__ . '/session-warning.php'; ?>
<?php endif; ?>
</body>
</html>
<?php return; endif; ?>
<body>
<?= \App\Core\DraftRecovery::receipts() ?>
<a class="skip-link" href="#main-content">Skip to content</a>
<div class="shell">
    <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <a class="brand<?= !empty($siteTheme['brand_icon']) ? ' brand-with-logo' : '' ?>" href="./"><span class="brand-mark" aria-hidden="true"><?php if (!empty($siteTheme['brand_icon'])): ?><img src="<?= e($siteTheme['brand_icon']) ?>" alt=""><?php else: ?><?= icon('home') ?><?php endif; ?></span><span class="brand-name" data-campus-name data-default-label="<?= e(\App\Modules\Theme\ThemeSettings::WORKSPACE_LABEL) ?>"><?= e($campusName) ?></span></a>
        <nav class="nav" aria-label="Workspace">
            <span class="nav-caption">WORKSPACE</span>
            <?php foreach (['admissions' => 'Admissions', 'recruiting' => 'Recruitment', 'scholarships' => 'Scholarships'] as $key => $label): if (!$canView($key)) { continue; } ?>
                <?php $active = $page === $key || ($page === 'person' && $key === 'people') || ($page === 'application-edit' && $key === 'admissions') || (in_array($page, ['inquiry-new', 'inquiry', 'prospect-link-preview'], true) && $key === 'recruiting'); ?>
                <a class="nav-link<?= $active ? ' is-active' : '' ?>" href="<?= e(page_url($key)) ?>" <?= $active ? 'aria-current="page"' : '' ?>><?= icon($key) ?><span><?= e($label) ?></span></a>
            <?php endforeach; ?>
            <?php $employmentWorkspaceActive = str_starts_with($page,'employment') && $additionalFormModule !== 'employment'; ?>
            <?php if ($canView('employment')): ?><a class="nav-link<?= $employmentWorkspaceActive ? ' is-active' : '' ?>" href="<?= e(page_url('employment')) ?>" <?= $employmentWorkspaceActive ? 'aria-current="page"' : '' ?>><?= icon('work') ?><span>Employment Outcomes</span></a><?php endif; ?>
        </nav>
        <?php if($canView('people')||$canView('prospects')): ?><nav class="nav" aria-label="Search and records">
            <?php if ($canView('people') || $canView('prospects')): ?><span class="nav-caption">SEARCH &amp; RECORDS</span><?php endif; ?>
            <?php if ($canView('people')): ?><a class="nav-link<?= in_array($page,['people','person'],true) ? ' is-active' : '' ?>" href="<?= e(page_url('people')) ?>" <?= in_array($page,['people','person'],true) ? 'aria-current="page"' : '' ?>><?= icon('people') ?><span>People</span></a><?php endif; ?>
            <?php if ($canView('prospects')): ?><a class="nav-link<?= in_array($page, ['prospects', 'prospect'], true) ? ' is-active' : '' ?>" href="<?= e(page_url('prospects')) ?>" <?= in_array($page,['prospects','prospect'],true) ? 'aria-current="page"' : '' ?>><?= icon('people') ?><span>Prospects</span></a><?php endif; ?>
        </nav><?php endif; ?>
        <?php require __DIR__.'/sidebar-configuration.php'; ?>
        <?php if ($isAdmin && ($localPreview || $signedInUser !== null)): ?>
            <nav class="nav admin-nav" aria-label="Administration">
                <span class="nav-caption">ADMINISTRATION</span>
                <?php foreach ($adminPages as $key => [$label]): if (!$canView($key) || in_array($key,['theme','email','signin','api-config'],true)) { continue; } $active = $page === $key || ($key === 'crm-config' && in_array($page,['theme','email','signin','api-config'],true)); ?>
                    <a class="nav-link<?= $active ? ' is-active' : '' ?>" href="<?= e(page_url($key)) ?>" <?= $active ? 'aria-current="page"' : '' ?>><?= icon($key) ?><span><?= e($label) ?></span></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <div class="sidebar-note"><?php if ($signedInUser): ?><a class="staff-identity staff-profile-link" href="<?= e(page_url('profile')) ?>" data-profile-open aria-label="Edit my profile"<?= $page !== 'profile' ? ' aria-haspopup="dialog" aria-controls="profile-dialog"' : '' ?>><?php else: ?><div class="staff-identity"><?php endif; ?><span class="avatar"><?= $signedInUser ? e(strtoupper(substr($signedInUser['first_name'], 0, 1) . substr($signedInUser['last_name'], 0, 1))) : 'JR' ?></span><div><strong><?= $signedInUser ? e($signedInUser['first_name'] . ' ' . $signedInUser['last_name']) : 'Jamie Reed' ?></strong><p><?= e($roleLabel) ?><?= $signedInUser ? '' : ' preview' ?></p></div><?php if ($signedInUser): ?></a><?php else: ?></div><?php endif; ?>
            <?php if ($signedInUser): ?><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?= e(\App\Core\StaffAuth::csrf()) ?>"><button class="btn" type="submit">Sign out</button></form><?php endif; ?>
        </div>
    </aside>
    <div class="scrim" data-nav-close aria-hidden="true"></div>
    <div class="main">
        <header class="topbar">
            <button type="button" class="icon-btn menu-btn" data-nav-toggle aria-label="Open menu" aria-controls="sidebar" aria-expanded="false"><?= icon('menu') ?></button>
            <div class="topbar-title">Workspace <span class="breadcrumb">/ <?= e($title) ?></span></div>
            <div class="topbar-actions">
            <?php if ($signedInUser !== null || \App\Core\DemoAccess::hasPreviewSession()): ?>
                <form method="post" action="./" class="demo-role-form">
                    <input type="hidden" name="action" value="demo-role"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
                    <label for="demo-role"><?= $signedInUser ? 'Workspace role' : 'Preview access as' ?></label><div><select id="demo-role" name="role"><?php foreach (\App\Core\WorkspaceAccess::ROLES as $key => $label): if ($signedInUser && !in_array($key, \App\Core\StaffAuth::roles($signedInUser), true)) { continue; } ?><option value="<?= e($key) ?>" <?= $role === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select><button type="submit" class="btn">View</button></div>
                    <p class="small"><?= $signedInUser ? 'Assigned roles only' : 'Local demo only' ?></p>
                </form>
            <?php endif; ?>

                <button type="button" class="icon-btn" data-theme-toggle aria-label="Switch to dark mode" title="Switch theme"><span class="only-light" aria-hidden="true"><?= icon('moon') ?></span><span class="only-dark" aria-hidden="true"><?= icon('sun') ?></span></button>
                
            </div>
        </header>
        <main class="content" id="main-content" tabindex="-1">

            <?php if ($localPreview && !$signedInUser): ?>
            <div class="demo-banner"><span><strong>Demo</strong> <?= in_array($page, ['theme', 'api-config'], true) ? 'Local TEST workspace. Settings on this page are saved privately on this computer.' : ($recruitmentPage ? 'Fictional prospects and inquiries save in this demo session. Public intake, accounts, and email are not connected.' : ($applicationPage ? 'Forms and applications save in this demo session. Colleague reference lists can be imported separately.' : 'Fictional records · Nov 6, 2026 · Task completion and check-in reset when you reload.')) ?></span></div>
            <?php endif; ?>
            <?php if ($isAdmin && isset($adminPages[$page]) && !in_array($page, ['api-config', 'theme', 'users'], true)): ?><noscript><p class="notice">Enable JavaScript to use the admin previews.</p></noscript><?php endif; ?>
            <?php if ($page === 'forbidden'): ?>
                <div class="empty-state"><h1>Access denied</h1><p class="muted">This section is not available for your current role.</p><a href="<?= e(page_url('work')) ?>">Choose a workspace</a></div>
            <?php elseif ($page === 'not-found'): ?>
                <div class="empty-state"><h1>Page not found</h1><a href="<?= e(page_url('work')) ?>">Return to My Work</a></div>
            <?php else: ?>
                <?php $configurationPage = in_array($page,['crm-config','theme','email','signin','api-config'],true); ?>
                <?php if ($configurationPage): require __DIR__.'/configuration-tabs.php'; ?>
                    <section class="configuration-panel" aria-label="<?= e($configurationPanelLabel) ?> settings">
                        <?php if ($inSiteManagement): ?>
                            <nav class="form-mapping-tabs" aria-label="Site Management">
                                <?php foreach ($siteManagementTabs as $key => [$destination, $tab, $label]): if (!$canView($destination)) { continue; } ?>
                                    <a href="<?= e(page_url($destination) . ($tab !== '' ? '&tab=' . $tab : '')) ?>"<?= $siteTab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                                <?php endforeach; ?>
                            </nav>
                        <?php endif; ?>
                <?php endif; ?>
                <?php require dirname(__DIR__) . '/modules/' . $pages[$page][1] . '/views/' . $viewName . '.php'; ?>
                <?php if ($configurationPage): ?></section><?php endif; ?>
            <?php endif; ?>
            <p class="demo-feedback" role="status" id="demo-feedback" aria-live="polite"></p>
        </main>
        <?php require __DIR__ . '/staff-attribution.php'; ?>
    </div>
</div>
<?php if ($signedInUser && $page !== 'profile'): ?>
<dialog id="profile-dialog" class="profile-dialog" aria-labelledby="profile-dialog-title">
    <div class="profile-dialog-head"><h2 id="profile-dialog-title">Edit profile</h2><button type="button" class="icon-btn" data-profile-close aria-label="Close profile editor"><?= icon('close') ?></button></div>
    <?php require __DIR__ . '/profile-fields.php'; ?>
</dialog>
<?php endif; ?>
<?php if ($signedInUser && ($sessionWarning = \App\Core\StaffAuth::sessionStatus()) !== null): ?>
    <?php $sessionStatusUrl = page_url('session-status'); $sessionSignIn = './login.php'; $sessionCsrf = \App\Core\StaffAuth::csrf(); ?>
    <?php require __DIR__ . '/session-warning.php'; ?>
<?php endif; ?>
</body>
</html>
