<?php
require_once dirname(__DIR__).'/PostalLookup.php';
require_once dirname(__DIR__).'/CustomPostalProviders.php';
try{$postal=\App\Modules\ApiConfig\PostalLookup::settings();}catch(\RuntimeException $error){echo '<p class="notice">'.e($error->getMessage()).'</p>';return;}
?>
<section class="card admin-form-card" id="postal-settings">
<div class="postal-settings-head">
    <div><h2>Postal lookup</h2><p class="muted small">City and state suggestions from a ZIP code.</p></div>
    <div class="postal-settings-actions">
        <button type="button" class="btn" id="open-postal-test" aria-haspopup="dialog" aria-controls="postal-test-dialog">Test lookup</button>
        <?php if($localPreview): ?><button type="button" class="btn btn-primary" id="add-postal-provider" aria-label="Add New lookup provider" aria-haspopup="dialog" aria-controls="postal-provider-dialog"><?= icon('plus') ?> Add New</button><?php endif; ?>
    </div>
</div>
<?php if(isset($_GET['postal-provider-saved'])): ?><p class="notice" role="status">Lookup provider saved. To switch providers, select it and save settings.</p><?php endif; ?>
<?php if(isset($_GET['postal-saved'])): ?><p class="notice" role="status">Postal lookup settings saved.</p><?php endif; ?>
<?php if(isset($postalError)): ?><p class="notice" role="alert"><?= e($postalError) ?></p><?php endif; ?>
<form method="post" action="<?= e(page_url('api-config')) ?>#postal-settings"><input type="hidden" name="action" value="save-postal-settings"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="postal_revision" value="<?= (int)$postal['revision'] ?>">
<label class="application-check postal-enable"><input type="checkbox" name="enabled" value="1" <?= $postal['enabled']?'checked':'' ?>> Enable postal lookup</label>
<div class="postal-settings-grid">
    <div class="postal-settings-field">
        <label for="postal-provider-select">Provider</label>
        <select name="provider" id="postal-provider-select">
            <option value="zippopotamus" <?= $postal['provider']==='zippopotamus'?'selected':'' ?>>Zippopotam.us</option>
            <?php foreach($postal['providers']??[] as $providerId=>$provider): ?>
                <option value="<?= e($providerId) ?>" <?= $postal['provider']===$providerId?'selected':'' ?>><?= e($provider['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if($localPreview): ?><button type="button" class="postal-text-button" id="edit-postal-provider" aria-haspopup="dialog" aria-controls="postal-provider-dialog" hidden>Edit selected</button><?php endif; ?>
    </div>
    <div class="postal-settings-field">
        <label for="postal-country-select">Country</label>
        <select name="country" id="postal-country-select"><option value="US">United States</option></select>
    </div>
    <div class="postal-settings-field">
        <label for="postal-autofill-select">Autofill</label>
        <select name="behavior" id="postal-autofill-select">
            <option value="suggest" <?= $postal['behavior']==='suggest'?'selected':'' ?>>Suggest only</option>
            <option value="fill_blank" <?= $postal['behavior']==='fill_blank'?'selected':'' ?>>Fill blank fields</option>
        </select>
    </div>
</div>
<div class="postal-settings-foot"><button class="btn btn-primary" type="submit">Save settings</button><span class="muted small">Manual entry stays available.</span></div></form>
<details class="postal-about"><summary>How it works</summary><p class="muted small">Form editors turn on postal lookup for each Address block that needs it. Suggest only requires Apply. Fill blank fields fills empty city and state fields when one result is found. Only ZIP and country are sent to the provider. Street address verification is separate.</p></details>
</section>
<dialog id="postal-test-dialog" class="postal-test-dialog" aria-labelledby="postal-test-title"><div class="postal-settings-head"><h2 id="postal-test-title">Test postal lookup</h2><button type="button" class="btn" id="close-postal-test">Close</button></div><p class="muted small">Test the selected provider without saving an address or enabling lookup.</p><label for="postal-test-zip">U.S. ZIP code</label><div class="postal-test-controls"><input id="postal-test-zip" type="text" inputmode="numeric" maxlength="10" value="10001"><button type="button" class="btn btn-primary" id="postal-test-button">Look up ZIP</button></div><div id="postal-test-result" role="status" aria-live="polite"></div></dialog>
<?php if($localPreview): ?>
<?php $providerDisplay=[];foreach($postal['providers']??[] as $providerId=>$provider)$providerDisplay[$providerId]=\App\Modules\ApiConfig\CustomPostalProviders::display($provider); ?>
<script type="application/json" id="postal-provider-data"><?= json_encode(['revision'=>$postal['revision'],'csrf'=>\App\Core\DemoAccess::token(),'providers'=>$providerDisplay],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_THROW_ON_ERROR) ?></script>
<script src="static/js/postal-providers.js" defer></script>
<dialog id="postal-provider-dialog" class="postal-provider-dialog" aria-labelledby="postal-provider-title"><form id="postal-provider-form" method="post" autocomplete="off"><div class="postal-settings-head"><h2 id="postal-provider-title">Add lookup provider</h2><button type="button" class="btn" id="close-postal-provider">Close</button></div><p class="muted small">Connect a public HTTPS service that returns JSON for a U.S. ZIP. Your key stays private on the CRM server.</p>
<label>Provider name<input name="name" maxlength="120" required placeholder="School postal service"></label><label>Lookup URL<input name="url" maxlength="2000" required placeholder="https://api.service.com/lookup?zip={zip}&amp;country={country}"></label><p class="muted small">Use {zip} and optional {country} in the path or query. Use the authentication fields for credentials.</p>
<div class="postal-provider-grid"><label>Authentication<select name="auth"><option value="none">None</option><option value="bearer">Bearer token</option><option value="header">API-key header</option></select></label><label data-provider-header hidden>Header name<input name="header" maxlength="80" placeholder="X-API-Key"></label></div><label data-provider-secret hidden>Token / API key<input name="secret" type="password" maxlength="4000" autocomplete="new-password" placeholder="Enter key"><span id="postal-provider-key-status" class="muted small"></span></label>
<fieldset><legend>Response mappings</legend><p class="muted small">Use JSON paths beginning with /, relative to each result. For example, /address/city reads a nested city. Leave Results path blank for a single object or a root array.</p><div class="postal-provider-grid"><label>Results path<input name="results" maxlength="240" placeholder="/places"></label><label>City path<input name="city" maxlength="240" required placeholder="/city"></label><label>State code path<input name="state" maxlength="240" required placeholder="/stateCode"></label><label>State name path (optional)<input name="stateName" maxlength="240" placeholder="/stateName"></label></div></fieldset>
<label>Test ZIP<input name="zip" maxlength="10" value="10001" inputmode="numeric" pattern="[0-9]{5}(-[0-9]{4})?" required></label><p id="postal-provider-feedback" role="status" aria-live="polite"></p><div id="postal-provider-results"></div><div class="postal-settings-foot"><button type="submit" class="btn" id="test-postal-provider">Test settings</button><button type="button" class="btn btn-primary" id="save-postal-provider" disabled>Save provider</button></div></form></dialog>
<?php endif; ?>
