<?php
require_once dirname(__DIR__) . '/modules/ApiConfig/PostalLookup.php';
$publicPostalSettings = \App\Modules\ApiConfig\PostalLookup::publicSettings();
$publicPostalSettings['csrf'] = $applicantCsrf ?? \App\Core\DemoAccess::token();
if (isset($applicantCsrf)) {
    $publicPostalSettings['applicantRegistration'] = true;
}
?>
<script type="application/json" id="postal-service-settings"><?= json_encode($publicPostalSettings,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_THROW_ON_ERROR) ?></script>
<script src="static/js/postal-lookup.js" defer></script>
