<dialog id="validation-list-delete" class="list-history-dialog" aria-labelledby="list-delete-title">
<h2 id="list-delete-title">Delete validation list?</h2>
<p id="list-delete-description"></p>
<p id="list-delete-impact">This permanently removes the unused list and its choices.</p>
<form id="delete-validation-list" method="post" action="<?= e(page_url('validation-lists')) ?>">
<input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
<input type="hidden" name="action" value="delete-list">
<input type="hidden" name="list_id"><input type="hidden" name="revision">
<p id="list-delete-error" role="alert" hidden></p>
<div class="user-row-actions">
    <button type="button" class="btn" id="cancel-list-delete" autofocus>Cancel</button>
    <button type="button" class="btn btn-primary" id="reload-list-delete" hidden>Reload list</button>
    <button type="submit" class="btn btn-primary">Delete list</button>
</div>
</form></dialog>
