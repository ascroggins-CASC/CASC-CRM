<?php $list = $id !== '' ? \App\Modules\ValidationLists\DemoValidationLists::get($id) : ['id' => '', 'name' => '', 'description' => '', 'source' => 'local', 'resource' => '', 'revision' => 0, 'items' => []]; ?>
<?php if(!empty($list['disabled'])): ?><p class="notice">This list is disabled for new selections. Existing forms and saved submissions keep working. Enable it from Validation lists to use it on new questions.</p><?php endif; ?>
<a class="back-link" data-list-leave href="<?= e(page_url('validation-lists')) ?>">&larr; Validation lists</a>
<?php
$importedApiList = $list['source'] === 'api' && isset($list['syncedAt']);
$discardableImport = $importedApiList && \App\Modules\ValidationLists\DemoValidationLists::deletionBlocker($id) === null;
$savedApiConnection = $list['connection'] ?? 'ethos-default';
$savedApiResource = $list['source'] === 'api' ? \App\Modules\ValidationLists\EthosReferenceData::resourceFor($list) : null;
?>
<?php $list['usedCodes'] = $id !== '' ? \App\Modules\ValidationLists\DemoValidationLists::usedCodes($id) : []; ?>
<p class="eyebrow">REUSABLE CHOICES</p>
<div class="validation-list-editor-heading">
    <h1><?= $id !== '' ? e($list['name']) : 'Create a validation list.' ?></h1>
    <div class="list-editor-save-actions">
        <span class="muted small" id="list-save-state" role="status"><?= $id === '' ? 'Not saved' : 'Saved · Version ' . $list['revision'] ?></span>
        <div class="list-editor-buttons">
            <a class="btn" data-list-leave href="<?= e(page_url('validation-lists')) ?>">Cancel</a>
            <button type="submit" form="validation-list-form" class="btn btn-primary" id="save-list"><?= icon('save') ?> Save list</button>
        </div>
    </div>
</div>
<p class="muted intro validation-list-editor-intro">Give each choice a clear label and a helpful explanation.</p>
<?php if (isset($_GET['saved'])): ?><div class="application-success" role="status">List saved. Linked fields use these choices for new applications and inquiries; saved records keep their original choices and descriptions.</div><?php endif; ?>
<?php if (!empty($applicationErrors)): ?><div class="application-errors" role="alert"><?= e(implode(' ', $applicationErrors)) ?></div><?php endif; ?>
<?php if (isset($_GET['imported'])): ?><div class="application-success" role="status">Colleague choices imported. Review which choices should appear on forms.</div><?php endif; ?>

<noscript><p class="notice">Enable JavaScript to create and edit validation lists.</p></noscript>
<div id="list-error" class="application-errors" role="alert" hidden></div>
<form id="validation-list-form" method="post" data-save-url="<?= e(page_url('validation-list-edit', $id)) ?>" data-csrf="<?= e(\App\Core\DemoAccess::token()) ?>">
<section class="card list-settings"><div class="application-field"><label for="list-module-scope">Module grouping</label><select id="list-module-scope"><?php foreach (['shared'=>'Shared across modules','admissions'=>'Admissions','recruitment'=>'Recruitment','scholarships'=>'Scholarships','employment'=>'Employment Outcomes'] as $scopeKey=>$scopeLabel): ?><option value="<?= e($scopeKey) ?>" <?= ($list['moduleScope'] ?? 'shared')===$scopeKey ? 'selected' : '' ?>><?= e($scopeLabel) ?></option><?php endforeach; ?></select><p class="muted small">Groups reference lists for module configuration. Existing list permissions and form links remain in effect.</p></div></section>
<section class="card list-settings"><div class="admin-fields"><div class="application-field"><label for="list-name">List name</label><input id="list-name" value="<?= e($list['name']) ?>" maxlength="120" placeholder="e.g. Student Type" required></div><div class="application-field"><label for="list-source">Source</label><select id="list-source" aria-describedby="list-source-help"><option value="local" <?= $list['source'] === 'local' ? 'selected' : '' ?>>Custom · managed in this CRM</option><option value="api" <?= $list['source'] === 'api' ? 'selected' : '' ?>>API · Colleague reference data</option></select><p class="muted small" id="list-source-help">Custom choices are maintained here. Imported Colleague codes and labels stay read-only; Admissions controls visibility. Unconnected API samples remain read-only.</p></div></div><div class="application-field"><label for="list-description">List description</label><textarea id="list-description" maxlength="1000" rows="2" placeholder="Explain what this list means and when to use it."><?= e($list['description']) ?></textarea><p class="muted small">Shown through the information icon beside fields that use this list.</p></div><div class="application-field" id="api-connection-field" <?= $list['source'] === 'local' ? 'hidden' : '' ?>><label for="api-connection">API connection</label><select id="api-connection"><?php foreach (\App\Modules\ApiConfig\ApiConnections::all() as $connection): ?><option data-sis="<?= e($connection['sis']) ?>" value="<?= e($connection['id']) ?>" <?= ($list['connection'] ?? 'ethos-default') === $connection['id'] ? 'selected' : '' ?>><?= e($connection['name']) ?> (<?= $connection['sis'] === 'banner' ? 'Banner — previews' : 'Colleague' ?>)</option><?php endforeach; ?></select><p class="muted small" id="api-connection-help">Choose the campus connection. Imported lists keep their source connection.</p></div><div class="application-field" id="api-resource-field" <?= $list['source'] === 'local' ? 'hidden' : '' ?>><div class="api-resource-heading"><label for="api-resource">API resource</label><div class="api-resource-search-control"><label class="sr-only" for="api-resource-search">Search API resources</label><input type="search" id="api-resource-search" maxlength="120" autocomplete="off" placeholder="Search resources…" aria-describedby="api-resource-search-status" disabled></div><button type="button" class="btn" id="load-api-resources" aria-describedby="api-resource-search-status" hidden>Retry loading resources</button><p class="muted small" id="api-resource-search-status" role="status" aria-live="polite">If API resources do not load, reload the page.</p></div><select id="api-resource"><option value="">Choose an API resource</option><?php if ($savedApiResource !== null): ?><option value="<?= e($savedApiResource) ?>" selected><?= e($savedApiResource) ?> (saved resource)</option><?php endif; ?></select><p class="muted small">Choose the reference data, then save its mapping below to populate the choices. Imported lists keep their resource mapping.</p></div></section>
<?php if ($id === \App\Core\FormFieldGroups::TERMS_LIST_ID): ?>
<fieldset class="card list-settings" id="term-date-settings" hidden>
    <legend>Term dates</legend>
    <p id="term-date-setup" class="muted small">Choose API as the source and Academic periods as the resource to filter imported terms by start date.</p>
    <div id="term-date-bounds" hidden>
        <div class="admin-fields">
            <div class="application-field">
                <label for="term-start-from">Starts on or after</label>
                <input type="date" id="term-start-from" aria-describedby="term-date-help">
            </div>
            <div class="application-field">
                <label for="term-start-through">Starts on or before</label>
                <input type="date" id="term-start-through" aria-describedby="term-date-help">
            </div>
        </div>
        <p id="term-date-help" class="muted small">Both dates are optional. The range applies when you load choices.</p>
    </div>
</fieldset>
<?php endif; ?>
<section class="card list-values-card" id="api-preview-panel" hidden aria-labelledby="api-field-mapping-heading">
    <section class="api-mapping-controls" id="api-field-mapping" hidden aria-labelledby="api-field-mapping-heading">
        <div class="api-mapping-header">
            <div class="api-mapping-title">
                <h2 id="api-field-mapping-heading">Map API fields</h2>
                <?= information_icon('Field mapping', 'Use Show all columns to include nested fields. To filter choices, map an availability field and choose the value that means available. Once choices are imported, the code mapping is fixed. Refreshing keeps your descriptions and visibility choices. Terms must be current or future and academic programs must be active.', 'help') ?>
            </div>
            <button type="button" class="btn" id="reload-api-resources">Load API sample</button>
        </div>
    </section>
    <div class="api-sample" id="api-sample">
        <p class="small api-mapping-instructions">Use the dropdowns above the sample columns to assign a choice code and display label.</p>
        <p id="api-preview-status" class="muted small api-preview-status" role="status" aria-live="polite"></p>
        <div class="table-wrap api-preview-scroll" id="api-preview-table" tabindex="0" aria-label="API preview rows"></div>
        <div class="api-preview-column-options"><label class="check"><input type="checkbox" id="api-show-all-columns" aria-describedby="api-column-summary"><span>Show all columns</span></label><p id="api-column-summary" class="muted small" role="status"></p></div>
    </div>
    <div class="api-mapping-controls" id="api-mapping-actions">
        <div class="application-field" id="api-availability-value" hidden>
            <label for="map-active-value">Value that means available</label>
            <select id="map-active-value"><option value="">Choose an availability field first</option></select>
        </div>
        <div class="admin-actions">
            <button type="submit" class="btn btn-primary" id="load-api-choices" value="load-list-choices" data-import-allowed="<?= $canImportEthos ? 'true' : 'false' ?>" <?= $canImportEthos ? '' : 'disabled' ?> <?= $list['source'] !== 'api' ? 'hidden' : '' ?>><?= $importedApiList ? 'Save mapping &amp; reload choices' : 'Save mapping &amp; load choices' ?></button>
            <?php if (isset($list['syncedAt'])): ?><span class="muted small">Last imported <?= e($list['syncedAt']) ?></span><?php endif; ?>
        </div>
        <p class="muted small" id="api-import-status" role="status" aria-live="polite"></p>
    </div>
</section>
<section class="card list-values-card" id="validation-list-choices"><div class="card-head"><div><h2>Choices</h2><p class="muted small">Codes stay stable. Labels and descriptions explain what people see.</p></div><div class="list-choice-actions"><span class="muted small" id="list-choice-count" hidden></span>
<?php if ($discardableImport): ?>
    <button type="button" class="btn" id="discard-imported-list" data-delete-list="<?= e($id) ?>" data-discard-list data-list-name="<?= e($list['name']) ?>" data-revision="<?= $list['revision'] ?>" aria-haspopup="dialog">Discard list</button>
<?php endif; ?>
<button type="button" class="btn" id="open-list-csv" aria-haspopup="dialog"<?= $list['source'] === 'api' ? ' hidden' : '' ?>>Import CSV</button><button type="button" class="btn" id="add-list-choice" <?= $list['source'] === 'api' ? 'hidden' : '' ?>><?= icon('plus') ?> Add choice</button></div></div>
<div class="list-choice-pager" id="list-choice-pager" hidden>
    <div class="list-choice-search-field">
        <label for="list-choice-search">Search choices by name or code</label>
        <input id="list-choice-search" type="search" maxlength="120" autocomplete="off" aria-describedby="list-choice-page-status">
    </div>
    <div class="list-choice-page-actions">
        <button type="button" class="btn" id="list-choice-previous">Previous</button>
        <button type="button" class="btn" id="list-choice-next">Next</button>
    </div>
    <p class="muted small" id="list-choice-page-status" role="status" aria-live="polite"></p>
</div>
<div class="notice api-managed-note" id="api-readonly-note" <?= $list['source'] === 'local' ? 'hidden' : '' ?>>Codes and labels come from your API mapping above. Edit the descriptions and visibility here, then use Save list to keep those changes.</div><div class="table-wrap"><table class="table list-values-table"><thead><tr><th scope="col">Code</th><th scope="col">Display label</th><th scope="col">Description / help</th><th scope="col">Visible on forms</th><th scope="col"><span class="sr-only">Remove</span></th></tr></thead><tbody id="validation-list-items"></tbody></table></div><p class="filter-empty" id="no-list-choices">No choices yet. Add a custom choice or connect an API later.</p></section>
<div class="list-editor-footer"><p class="muted small">Remove unused Custom choices. Codes selected in a saved application or inquiry must be deactivated instead. A linked list needs at least one active choice. Unimported API sample codes are placeholders. Imported visibility is separate from Colleague status.</p></div>
</form>
<dialog id="validation-list-leave" class="editor-leave-dialog" aria-labelledby="leave-list-title" aria-describedby="leave-list-description">
    <h2 id="leave-list-title">Leave without saving?</h2>
    <p id="leave-list-description">Save your changes before leaving, or leave without saving them.</p>
    <form method="dialog" class="editor-leave-actions">
        <button type="submit" class="btn" value="keep" autofocus>Keep editing</button>
        <button type="submit" class="btn" value="discard">Leave without saving</button>
        <button type="submit" class="btn btn-primary" value="save">Save and leave</button>
    </form>
</dialog>
<?php if ($discardableImport) { require __DIR__ . '/delete-dialog.php'; } ?>
<dialog id="list-csv-import" class="list-history-dialog list-csv-dialog" aria-labelledby="list-csv-title">
    <h2 id="list-csv-title">Import CSV choices</h2>
    <p class="muted small">Choose a CSV with column headings in the first row.
        <a href="data:text/csv;charset=utf-8,code%2Clabel%2Cdescription%0D%0AEXAMPLE%2CExample%20choice%2COptional%20help%20text%0D%0A" download="validation-list-template.csv">Download CSV template</a>.
    </p>
    <div class="field">
        <label for="list-csv-file">CSV file</label>
        <input type="file" id="list-csv-file" accept=".csv,text/csv" autofocus>
    </div>
    <fieldset id="list-csv-mapping" hidden>
        <legend>Match columns to choices</legend>
        <p class="muted small">Choose a column for Choice code and Display label. Help text is optional.</p>
        <div class="table-wrap list-csv-preview" tabindex="0" role="region" aria-label="CSV preview">
            <table class="table">
                <caption class="sr-only">First five CSV rows and their column mappings</caption>
                <thead><tr id="list-csv-columns"></tr></thead>
                <tbody id="list-csv-rows"></tbody>
            </table>
        </div>
    </fieldset>
    <p class="muted small" id="list-csv-status" role="status" aria-live="polite"></p>
    <div class="user-row-actions">
        <button type="button" class="btn" id="cancel-list-csv">Cancel</button>
        <button type="button" class="btn btn-primary" id="list-csv-add" disabled>Add choices</button>
    </div>
</dialog>
<script type="application/json" id="validation-list-data"><?= json_encode(\App\Modules\ValidationLists\DemoValidationLists::listEditorData($list), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
<script type="application/json" id="api-resource-bootstrap"><?= json_encode(['liveEnabled' => $canReadApi, 'savedConnection' => $savedApiConnection, 'previewResource' => $savedApiResource, 'preview' => $list['source'] === 'api' ? \App\Modules\ValidationLists\ApiResourceExplorer::cachedPreview($savedApiResource ?? '', $savedApiConnection) : null], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
