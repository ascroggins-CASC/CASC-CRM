<?php
use App\Modules\ApiConfig\ApiConnections;
use App\Modules\ApiConfig\EthosConfiguration;
$connectionId = is_string($_GET['connection'] ?? null) ? $_GET['connection'] : ApiConnections::DEFAULT;
$isNewConnection = $connectionId === 'new';
$showConnectionEditor = isset($_GET['connection']) || (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !isset($postalError));
try {
    $connections = ApiConnections::all();
    if ($isNewConnection) {
        $settings = ['connection_name' => '', 'provider' => 'ethos', 'sis' => 'colleague', 'environment' => 'CoCampus TEST', 'keyConfigured' => false, 'versions' => ['academic-periods' => '16', 'academic-programs' => '15']];
    } elseif ($showConnectionEditor) { ApiConnections::get($connectionId); $settings = EthosConfiguration::display($connectionId); }
} catch (\RuntimeException $error) {
    $connections = []; $settings = ['keyConfigured' => false]; $isNewConnection = true;
    http_response_code($error->getCode() === 404 ? 404 : 500);
    $apiResult = ['success' => false, 'message' => $error->getMessage()];
}
?>
<?php if ($showConnectionEditor): ?><a class="back-link" href="<?= e(page_url('api-config')) ?>">&larr; API connections</a><?php endif; ?>
<div class="page-head"><div><h2><?= icon('api-config') ?> <?= $showConnectionEditor ? ($isNewConnection ? 'Add connection' : 'Edit connection') : 'API connections' ?></h2><p class="muted intro">Manage integrations and choose the student information system each connection serves.</p></div><?php if (!$showConnectionEditor): ?><a class="btn btn-primary" href="<?= e(page_url('api-config') . '&connection=new') ?>"><?= icon('plus') ?> Add connection</a><?php endif; ?></div>
<?php if (!empty($apiResult)): ?><div class="<?= $apiResult['success'] ? 'application-success' : 'application-errors' ?> notice" role="status"><?= e($apiResult['message']) ?></div><?php endif; ?>
<?php if (!$localPreview): ?><div class="notice">Connection settings are visible here. Signed-in Administrators can test connections here. Saving credentials and importing reference data currently require opening the CRM on the host at <a href="http://127.0.0.1:8000/?page=api-config">localhost</a>.</div><?php endif; ?>
<?php if (!$showConnectionEditor): ?>
<section class="card admin-form-card"><h2>Connections</h2><div class="table-wrap"><table class="table"><thead><tr><th scope="col">Connection</th><th scope="col">Connector</th><th scope="col">SIS profile</th><th scope="col">Credentials</th><th scope="col">Actions</th></tr></thead><tbody>
<?php foreach ($connections as $connection): ?><tr><td><?= e($connection['name']) ?></td><td>Ellucian Ethos</td><td><?= $connection['sis'] === 'banner' ? 'Banner - setup / previews' : 'Colleague' ?></td><td><?= $connection['configured'] ? 'Key configured' : 'Key needed' ?></td><td><a class="btn" href="<?= e(page_url('api-config') . '&connection=' . rawurlencode($connection['id'])) ?>" aria-label="Edit <?= e($connection['name']) ?>">Edit connection</a></td></tr><?php endforeach; ?>
<?php if ($connections === []): ?><tr><td colspan="5" class="muted">No API connections have been added.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php require __DIR__.'/postal.php'; ?>
<?php else: ?>
<form method="post" class="card admin-form-card">
<input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
<input type="hidden" name="config_revision" value="<?= e($isNewConnection ? 'new' : EthosConfiguration::revision($connectionId)) ?>">
<h2><?= $isNewConnection ? 'Add a connection' : e($settings['connection_name'] ?? 'Connection') ?></h2><p class="muted">Settings and keys are stored privately. These connections are limited to the U.S. TEST environment. The API key's Ethos routing selects the actual campus system.</p>
<div class="admin-fields">
<div class="field"><label for="api-connection-name">Connection name</label><input id="api-connection-name" name="connection_name" maxlength="120" required value="<?= e($settings['connection_name'] ?? '') ?>" placeholder="e.g. Campus TEST"></div>
<div class="field"><label for="api-provider">Connector</label><select id="api-provider" name="provider"><option value="ethos">Ellucian Ethos</option></select></div>
<div class="field"><label for="api-sis">SIS profile</label><select id="api-sis" name="sis" aria-describedby="api-sis-help"><option value="colleague" <?= ($settings['sis'] ?? '') === 'colleague' ? 'selected' : '' ?>>Colleague</option><option value="banner" <?= ($settings['sis'] ?? '') === 'banner' ? 'selected' : '' ?>>Banner — setup and previews</option></select><small id="api-sis-help" class="muted">Banner can use the shared Ethos connection test and resource previews. Banner-specific import rules still require verification.</small></div>
<div class="field"><label for="api-environment">Environment name</label><input id="api-environment" name="environment" maxlength="120" required value="<?= e($settings['environment'] ?? 'CoCampus TEST') ?>"></div>
<div class="field"><label for="api-region">Region</label><input id="api-region" readonly value="United States"></div>
<div class="field"><label for="api-url">Ethos address</label><input id="api-url" readonly value="https://integrate.elluciancloud.com"></div>
<div class="field"><label for="api-key">API key</label><input id="api-key" type="password" name="api_key" maxlength="200" autocomplete="new-password" aria-describedby="api-key-help" placeholder="<?= $settings['keyConfigured'] ? '********' : '' ?>"><small id="api-key-help" class="muted"><?= $settings['keyConfigured'] ? 'A key is configured. Leave blank to keep it, or enter a replacement.' : 'Enter this TEST application key. It stays hidden after saving.' ?></small></div>
</div>
<details class="api-mapping-help"><summary>Legacy diagnostic versions</summary><p class="muted small">Used by the standalone connection diagnostic; resource previews and imports use the API default version.</p><div class="admin-fields">
<?php foreach (['academic-periods' => 'Academic periods version', 'academic-programs' => 'Academic programs version'] as $resource => $label): ?><div class="field"><label for="<?= e($resource) ?>"><?= e($label) ?></label><input id="<?= e($resource) ?>" name="<?= e($resource) ?>" maxlength="20" value="<?= e($settings['versions'][$resource] ?? '') ?>"></div><?php endforeach; ?>
</div></details>
<div class="admin-actions"><button class="btn btn-primary" name="action" value="save-api" type="submit" <?= !$localPreview ? 'disabled' : '' ?>>Save connection</button><a class="btn" href="<?= e(page_url('api-config')) ?>">Cancel</a></div>
</form>
<?php if (!$isNewConnection): ?>
<section class="card admin-form-card"><h2>Test connection</h2><p class="muted">Check authentication and resource discovery using this connection's saved settings. Save changes before testing.</p>
<form method="post" data-api-check><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><div class="admin-actions"><button class="btn" name="action" value="test-api" type="submit" <?= !$canReadApi ? 'disabled' : '' ?>>Test connection</button></div><p id="api-check-status" class="muted small" role="status"></p></form>
<p class="muted small">After testing, choose this connection in <a href="<?= e(page_url('validation-lists')) ?>">Validation lists</a>. Imported lists keep their original connection to protect saved answers.</p></section>
<?php endif; ?>
<?php endif; ?>
