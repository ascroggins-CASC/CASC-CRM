<div class="page-head"><div><p class="eyebrow">SHARED FORM TOOLS</p><h1>One list. Every application.</h1><p class="muted intro">Keep choices consistent, give them context, and reuse them wherever they belong.</p></div><a class="btn btn-primary" href="<?= e(page_url('validation-list-edit')) ?>"><?= icon('plus') ?> New validation list</a></div>
<?php $sortedLists = \App\Modules\ValidationLists\DemoValidationLists::all(); ?>
<?php if ($sortedLists !== []): ?>
<div class="notice">Create custom lists here or import reference choices from a configured Colleague TEST connection. Lists marked “Not imported” have not loaded choices from Colleague.<?php if (array_filter($sortedLists, \App\Modules\ValidationLists\DemoValidationLists::isStarterExample(...))): ?> Removing a starter example keeps its choices on the starter form.<?php endif; ?> Lists used by other forms or saved records are protected.</div>
<?php endif; ?>
<?php $statusNotice=$_SESSION['list_status_notice']??'';unset($_SESSION['list_status_notice']);if($statusNotice!==''): ?><p class="application-success" role="status"><?= e($statusNotice) ?></p><?php endif; ?>
<?php if(!empty($applicationErrors)): ?><p class="application-errors" role="alert"><?= e(implode(' ',$applicationErrors)) ?></p><?php endif; ?>
<?php if ($sortedLists === []): ?>
<section class="card admin-form-card"><p class="muted">No validation lists yet. Create a custom list or import reference choices from a configured connection.</p></section>
<?php return; endif; ?>
<section class="card"><div class="card-head"><h2>Validation lists</h2></div>
<?php $filterLabel = 'sources'; $filterOptions = ['Custom', 'API']; require dirname(__DIR__, 3) . '/templates/partials-filters.php'; ?>
<?php $formatAuditDate = static function ($value): string {
    if (!is_string($value) || $value === '') { return 'Not recorded'; }
    try { return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('America/Chicago'))->format('M j, Y g:i:s a T'); }
    catch (\Exception) { return 'Not recorded'; }
}; ?>
<p id="validation-sort-status" class="sr-only" role="status" aria-live="polite"></p>
<div class="table-wrap"><table class="table" id="validation-lists-table"><thead><tr>
<?php foreach ([['sortName','List','text'],['sortSource','Source','text'],['sortActive','Active choices','number'],['sortUsed','Used by current form','number'],['sortModified','Last modified','text']] as [$sortKey,$sortLabel,$sortKind]): ?>
<th scope="col" aria-sort="<?= $sortKey==='sortName'?'ascending':'none' ?>"><button type="button" class="table-sort-button" data-sort-column="<?= e($sortKey) ?>" data-sort-kind="<?= e($sortKind) ?>" data-sort-label="<?= e($sortLabel) ?>"><?= e($sortLabel) ?> <span data-sort-indicator aria-hidden="true"><?= $sortKey==='sortName'?'&#8593;':'&#8597;' ?></span></button></th>
<?php endforeach; ?><th scope="col">Manage</th></tr></thead><tbody>
<?php uasort($sortedLists, static fn ($a, $b) => strnatcasecmp($a['name'], $b['name']) ?: strcmp($a['id'], $b['id']));
foreach ($sortedLists as $list):
    $used = count(array_filter(\App\Modules\Applications\DemoApplications::forms()['general']['fields'] ?? [], static fn ($field) => ($field['listId'] ?? '') === $list['id']));
    $activeCount = count(\App\Modules\ValidationLists\DemoValidationLists::active($list));
    $sourceLabel = $list['source'] === 'local' ? 'Custom' : 'API';
    $example = \App\Modules\ValidationLists\DemoValidationLists::isStarterExample($list);
    $deleteBlocker = \App\Modules\ValidationLists\DemoValidationLists::deletionBlocker($list['id']);
    $modified = null;
    if (!empty($list['modifiedAt'])) { try { $modified = (new \DateTimeImmutable($list['modifiedAt']))->setTimezone(new \DateTimeZone('America/Chicago')); } catch (\Exception) {} }
    $history = ['name'=>$list['name'], 'createdAt'=>$formatAuditDate($list['createdAt'] ?? null), 'createdBy'=>$list['createdBy']['name'] ?? 'Not recorded',
        'modifiedAt'=>$formatAuditDate($list['modifiedAt'] ?? null), 'modifiedBy'=>$list['modifiedBy']['name'] ?? 'Not recorded'];
?>
<tr data-record data-status="<?= e($sourceLabel) ?>" data-sort-name="<?= e($list['name']) ?>" data-sort-source="<?= e($sourceLabel) ?>" data-sort-active="<?= $activeCount ?>" data-sort-used="<?= $used ?>" data-sort-modified="<?= e($modified ? $modified->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') : '') ?>">
<td><a class="person-link" href="<?= e(page_url('validation-list-edit', $list['id'])) ?>"><?= e($list['name']) ?></a><?php if ($example): ?> <span class="preview-label">Example</span><?php endif; ?><?php if(!empty($list['disabled'])): ?> <span class="list-disabled-badge">Disabled</span><?php endif; ?><p class="muted small list-summary"><?= e($list['description']) ?></p></td>
<td><?= badge($sourceLabel) ?><span class="muted small block"><?= $list['source'] === 'api' ? (isset($list['syncedAt']) ? 'Colleague snapshot imported' : 'Not imported') : 'Managed in CRM' ?></span></td>
<td><?= $activeCount ?> <span class="muted small">of <?= count($list['items']) ?></span></td>
<td><?= $used ? e($used) . ' field(s)' : '<span class="muted">Not yet used</span>' ?></td>
<td><?php if ($modified): ?><time datetime="<?= e($list['modifiedAt']) ?>" title="<?= e($formatAuditDate($list['modifiedAt'])) ?>"><?= e($modified->format('M j, Y')) ?></time><?php else: ?><span class="muted">Not recorded</span><?php endif; ?></td>
<td class="validation-list-manage"><div class="user-row-actions validation-list-actions" title="<?= e($deleteBlocker ?? 'Manage validation list') ?>"><a class="btn" href="<?= e(page_url('validation-list-edit', $list['id'])) ?>" aria-label="<?= e('Edit ' . $list['name']) ?>" title="Edit list"><?= icon('edit') ?></a><button type="button" class="btn" data-list-history="<?= e(json_encode($history, JSON_THROW_ON_ERROR)) ?>" aria-label="<?= e('View history for ' . $list['name']) ?>" title="View history"><?= icon('info') ?></button><form method="post" action="<?= e(page_url('validation-lists')) ?>" class="list-state-action"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="action" value="set-list-status"><input type="hidden" name="list_id" value="<?= e($list['id']) ?>"><input type="hidden" name="revision" value="<?= $list['revision'] ?>"><input type="hidden" name="disabled" value="<?= empty($list['disabled'])?'1':'0' ?>"><button type="submit" class="btn" aria-label="<?= e((empty($list['disabled'])?'Disable ':'Enable ').$list['name']) ?>" title="<?= empty($list['disabled'])?'Disable for new use; existing forms keep working':'Enable for new selections' ?>"><?= icon(empty($list['disabled'])?'disable':'enable') ?></button></form><button type="button" class="btn btn-danger btn-delete-icon" data-delete-list="<?= e($list['id']) ?>"<?= $example ? ' data-delete-example' : '' ?> data-list-name="<?= e($list['name']) ?>" data-revision="<?= $list['revision'] ?>" <?= $deleteBlocker ? 'disabled' : '' ?> aria-label="<?= e('Delete ' . $list['name'] . ($example ? ' example' : '')) ?>" title="<?= e($deleteBlocker ?? 'Delete unused validation list') ?>"><?= icon('trash') ?></button></div><?php if ($deleteBlocker): ?><span class="sr-only">In use; deletion unavailable.</span><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></div><p class="filter-empty" data-filter-empty hidden>No validation lists match your search or source.</p></section>
<dialog id="validation-list-history" class="list-history-dialog" aria-labelledby="list-history-title">
<div class="list-history-heading"><h2 id="list-history-title">Validation list history</h2><button type="button" class="btn" id="close-list-history">Close</button></div>
<p id="list-history-name"></p><dl>
<dt>Date created</dt><dd id="list-history-createdAt"></dd>
<dt>Created by</dt><dd id="list-history-createdBy"></dd>
<dt>Last modified</dt><dd id="list-history-modifiedAt"></dd>
<dt>Last modified by</dt><dd id="list-history-modifiedBy"></dd>
</dl></dialog>
<dialog id="validation-list-delete" class="list-history-dialog" aria-labelledby="list-delete-title">
<h2 id="list-delete-title">Delete validation list?</h2>
<p id="list-delete-description"></p>
<p id="list-delete-impact">This permanently removes the unused list and its choices.</p>
<form id="delete-validation-list" method="post" action="<?= e(page_url('validation-lists')) ?>">
<input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
<input type="hidden" name="action" value="delete-list">
<input type="hidden" name="list_id"><input type="hidden" name="revision">
<p id="list-delete-error" role="alert" hidden></p>
<div class="user-row-actions"><button type="button" class="btn" id="cancel-list-delete" autofocus>Cancel</button><button type="submit" class="btn btn-primary">Delete list</button></div>
</form></dialog>
