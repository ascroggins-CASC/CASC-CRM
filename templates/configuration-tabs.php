<?php
$configurationTabs = ['crm-config'=>'Modules', 'theme'=>'Theme', 'email'=>'Email', 'signin'=>'Sign-in', 'api-config'=>'API connections'];
$configurationIcons = ['crm-config'=>'settings', 'theme'=>'palette', 'email'=>'email', 'signin'=>'signin', 'api-config'=>'api-config'];
?>
<div class="configuration-heading"><p class="eyebrow">ADMINISTRATION</p><h1>CRM Configuration</h1></div>
<nav class="configuration-tabs" aria-label="CRM Configuration">
<?php foreach ($configurationTabs as $destination => $label): if (!$canView($destination)) { continue; } ?>
    <a href="<?= e(page_url($destination)) ?>"<?= $page === $destination ? ' aria-current="page"' : '' ?>><?= icon($configurationIcons[$destination]) ?><span><?= e($label) ?></span></a>
<?php endforeach; ?>
</nav>
