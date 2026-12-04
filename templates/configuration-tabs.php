<?php
$siteManagementTabs = ['theme' => 'Theme', 'crm-config' => 'Modules'];
$inSiteManagement = isset($siteManagementTabs[$page]);
$activeConfiguration = $inSiteManagement ? 'site' : ($applicantSigninSettings ? 'applicant' : $page);
$configurationTabs = [
    'site' => ['theme', 'Site Management', 'settings'],
    'email' => ['email', 'Email', 'email'],
    'signin' => ['signin', 'Google sign-in', 'signin'],
    'applicant' => ['signin', 'Applicant sign-in', 'users'],
    'api-config' => ['api-config', 'API connections', 'api-config'],
];
$configurationPanelLabel = $inSiteManagement ? $siteManagementTabs[$page] : $configurationTabs[$activeConfiguration][1];
?>
<div class="configuration-heading"><p class="eyebrow">ADMINISTRATION</p><h1>CRM Configuration</h1></div>
<nav class="configuration-tabs" aria-label="CRM Configuration">
<?php foreach ($configurationTabs as $section => [$destination, $label, $icon]): if (!$canView($destination)) { continue; }
    $url = page_url($destination) . ($section === 'applicant' ? '&tab=applicant' : '');
?>
    <a href="<?= e($url) ?>"<?= $activeConfiguration === $section ? ($inSiteManagement ? ' aria-current="true"' : ' aria-current="page"') : '' ?>><?= icon($icon) ?><span><?= e($label) ?></span></a>
<?php endforeach; ?>
</nav>
