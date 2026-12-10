(function () {
    'use strict';
    var table = document.getElementById('validation-lists-table');
    var deleteDialog = document.getElementById('validation-list-delete');
    if (deleteDialog) {
        var deleteForm = document.getElementById('delete-validation-list');
        var deleteUrl = deleteForm.getAttribute('action');
        var deleteError = document.getElementById('list-delete-error');
        var reloadButton = document.getElementById('reload-list-delete');
        var submit = deleteForm.querySelector('[type="submit"]');
        var deleteOpener, deleting = false;
        document.querySelectorAll('[data-delete-list]').forEach(function (button) {
            button.addEventListener('click', function () {
                if (button.disabled) { return; }
                deleteOpener = button;
                deleteForm.elements.list_id.value = button.dataset.deleteList;
                deleteForm.elements.revision.value = button.dataset.revision;
                var discard = button.hasAttribute('data-discard-list');
                document.getElementById('list-delete-title').textContent = discard ? 'Discard imported list?' : 'Delete validation list?';
                document.getElementById('list-delete-description').textContent = (discard ? 'Discard “' : 'Delete “') + button.dataset.listName + '”?';
                submit.textContent = discard ? 'Discard list' : 'Delete list';
                submit.hidden = false;
                reloadButton.hidden = true;
                document.getElementById('list-delete-impact').textContent = button.hasAttribute('data-delete-example')
                    ? 'This removes the example from Validation lists. Its choices stay on the starter form.'
                    : 'This permanently removes the unused list and its choices.';
                deleteError.hidden = true;
                deleteDialog.showModal();
            });
        });
        document.getElementById('cancel-list-delete').addEventListener('click', function () { if (!deleting) { deleteDialog.close(); } });
        reloadButton.addEventListener('click', function () { window.location.reload(); });
        deleteDialog.addEventListener('cancel', function (event) { if (deleting) { event.preventDefault(); } });
        deleteDialog.addEventListener('close', function () { if (deleteOpener) { deleteOpener.focus(); } });
        deleteForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (deleting || !reloadButton.hidden) { return; }
            deleting = true; deleteError.hidden = true;
            submit.disabled = true;
            try {
                var response = await fetch(deleteUrl, {method:'POST', body:new FormData(deleteForm), credentials:'same-origin', headers:{Accept:'application/json'}});
                if (response.status === 409) {
                    var editor = document.getElementById('validation-list-form');
                    deleteError.textContent = 'This list changed. Reload to review the latest version before trying again.'
                        + (editor?.dataset.dirty === 'true' ? ' Reloading clears your unsaved changes.' : '');
                    deleteError.hidden = false;
                    submit.hidden = true;
                    reloadButton.hidden = false;
                    reloadButton.focus();
                    return;
                }
                var result;
                try { result = await response.json(); }
                catch (error) { throw new Error('The server did not confirm deletion. Reload Validation lists to check whether the list is still there.'); }
                if (!response.ok || !result?.deleted) { throw new Error(result?.error || 'The server did not confirm deletion. Reload Validation lists and try again.'); }
                window.location.assign(deleteUrl);
            } catch (error) {
                deleteError.textContent = error.message || 'The list could not be deleted. Try again.';
                deleteError.hidden = false;
            } finally { deleting = false; submit.disabled = false; }
        });
    }
    if (!table) { return; }
    var body = table.querySelector('tbody');
    var rows = Array.from(body.children).map(function (row, index) { return {node:row,index:index}; });
    var buttons = Array.from(table.querySelectorAll('[data-sort-column]'));
    var active = null, descending = false;
    var dialog = document.getElementById('validation-list-history'), opener;
    if (dialog) {
        table.querySelectorAll('[data-list-history]').forEach(function (button) {
            button.addEventListener('click', function () {
                var history = JSON.parse(button.dataset.listHistory); opener = button;
                document.getElementById('list-history-name').textContent = history.name;
                ['createdAt','createdBy','modifiedAt','modifiedBy'].forEach(function (key) { document.getElementById('list-history-' + key).textContent = history[key]; });
                dialog.showModal();
            });
        });
        document.getElementById('close-list-history').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('close', function () { if (opener) { opener.focus(); } });
    }
    buttons.forEach(function (button) {
        button.addEventListener('click', function () {
            descending = active === button ? !descending : false; active = button;
            var key = button.dataset.sortColumn, numeric = button.dataset.sortKind === 'number';
            rows.slice().sort(function (a, b) {
                var first = a.node.dataset[key] || '', second = b.node.dataset[key] || '';
                if (!first || !second) { return Number(!first) - Number(!second) || a.index - b.index; }
                var order = numeric ? Number(first) - Number(second) : first.localeCompare(second, undefined, {numeric:true,sensitivity:'base'});
                return order ? order * (descending ? -1 : 1) : a.index - b.index;
            }).forEach(function (entry) { body.appendChild(entry.node); });
            buttons.forEach(function (item) {
                item.parentElement.setAttribute('aria-sort', item === button ? (descending ? 'descending' : 'ascending') : 'none');
                item.querySelector('[data-sort-indicator]').textContent = item === button ? (descending ? '\u2193' : '\u2191') : '\u2195';
            });
            document.getElementById('validation-sort-status').textContent = button.dataset.sortLabel + ' sorted ' + (descending ? 'descending.' : 'ascending.');
        });
    });
    var defaultSort=buttons.find(function(button){return button.dataset.sortColumn==='sortName';});
    if(defaultSort)defaultSort.click();
})();
