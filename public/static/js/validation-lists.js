(function () {
    'use strict';
    var form = document.getElementById('validation-list-form');
    if (!form) { return; }
    var list = JSON.parse(document.getElementById('validation-list-data').textContent);
    var moduleScope=document.getElementById('list-module-scope');
    if(moduleScope) moduleScope.addEventListener('change',changed);
    var paged = !!list.paged, edits = new Map(), pagination = list.pagination;
    var pager = document.getElementById('list-choice-pager');
    var pageSearch = document.getElementById('list-choice-search');
    var pageStatus = document.getElementById('list-choice-page-status');
    var previousPage = document.getElementById('list-choice-previous'), nextPage = document.getElementById('list-choice-next');
    var pageSequence = 0, pageTimer;
    function remember(item) { if (paged) { edits.set(item.code, {code:item.code,description:item.description,active:item.active}); } }
    function pageInfo() {
        if (!paged) { return; }
        pager.hidden = false;
        var first = pagination.matches ? (pagination.page - 1) * 50 + 1 : 0;
        pageStatus.textContent = 'Showing ' + first + '\u2013' + Math.min(pagination.page * 50, pagination.matches) + ' of ' + pagination.matches.toLocaleString() + ' matching choices (' + pagination.total.toLocaleString() + ' total).';
        previousPage.disabled = pagination.page <= 1; nextPage.disabled = pagination.page >= pagination.pages;
    }
    async function loadPage(number) {
        var ticket = ++pageSequence;
        pageStatus.textContent = 'Loading choices\u2026'; previousPage.disabled = true; nextPage.disabled = true;
        var data = new FormData(); data.set('action','list-choice-page'); data.set('csrf',form.dataset.csrf);
        data.set('revision',String(list.revision)); data.set('query',pageSearch.value); data.set('page',String(number));
        try {
            var response = await fetch(form.dataset.saveUrl, {method:'POST',body:data,credentials:'same-origin'});
            var result; try { result = await response.json(); } catch (_) { throw new Error('Choices could not be loaded. Your edits are kept; try again.'); }
            if (ticket !== pageSequence) { return; }
            if (!response.ok) { throw new Error(result.error || 'Choices could not be loaded.'); }
            pagination = result; list.items = result.items;
            list.items.forEach(function (item) { if (edits.has(item.code)) { Object.assign(item, edits.get(item.code)); } });
            render();
        } catch (error) { if (ticket === pageSequence) { pageStatus.textContent = error.message; previousPage.disabled = false; nextPage.disabled = false; } }
    }
    if (paged) {
        previousPage.addEventListener('click',function () { loadPage(Math.max(1,pagination.page - 1)); });
        nextPage.addEventListener('click',function () { loadPage(pagination.page + 1); });
        pageSearch.addEventListener('input',function () { pageSequence++; clearTimeout(pageTimer); pageTimer = setTimeout(function () { loadPage(1); },300); });
    }
    var originalCodes = new Set(list.items.map(function (item) { return item.code; }));
    var usedCodes = new Set(list.usedCodes || []);
    function copy(items) { return JSON.parse(JSON.stringify(items)); }
    var savedApiItems = list.id && list.source === 'api' ? copy(list.items) : null;
    var customItems = copy(list.items);
    var rows = document.getElementById('validation-list-items');
    var source = document.getElementById('list-source');
    var loadChoicesButton = document.getElementById('load-api-choices');
    var saveButtons = [document.getElementById('save-list'), document.getElementById('save-list-bottom'), loadChoicesButton].filter(Boolean);
    var saving = false;
    var connectionControl = document.getElementById('api-connection');
    function importAvailable() {
        var selected = connectionControl && connectionControl.selectedOptions && connectionControl.selectedOptions[0];
        return (!loadChoicesButton || loadChoicesButton.dataset.importAllowed !== 'false')
            && !!selected && selected.dataset.sis !== 'banner';
    }
    if (connectionControl) { connectionControl.addEventListener('change', function () { changed(); render(); }); }
    function changed() { document.getElementById('list-save-state').textContent = 'Unsaved changes'; }
    function control(tag, type, value, label, readonly, onInput) {
        var input = document.createElement(tag); if (type) { input.type = type; }
        input.value = value; input.setAttribute('aria-label', label);
        if (tag === 'textarea') { input.rows = 2; input.maxLength = 1000; } else { input.maxLength = 160; }
        input.readOnly = readonly; input.addEventListener('input', function () { onInput(input.value); changed(); }); return input;
    }
    function render() {
        var api = source.value === 'api'; rows.replaceChildren();
        if (paged) { source.disabled = true; pageInfo(); }
        if (loadChoicesButton) { loadChoicesButton.hidden = !api; loadChoicesButton.disabled = saving || !importAvailable(); }
        var connectionHelp = document.getElementById('api-connection-help');
        if (connectionHelp) {
            var selected = connectionControl && connectionControl.selectedOptions && connectionControl.selectedOptions[0];
            connectionHelp.textContent = loadChoicesButton && loadChoicesButton.dataset.importAllowed === 'false'
                ? 'An Administrator must load choices on this server.'
                : !selected ? 'Add an Ethos TEST connection in API connections before loading choices.'
                : selected.dataset.sis === 'banner' ? 'Banner supports resource previews. Loading choices requires a Colleague connection.'
                : 'Imported lists keep their source connection.';
        }
        document.getElementById('api-resource-field').hidden = !api;
        var connection = document.getElementById('api-connection');
        if(moduleScope) list.moduleScope=moduleScope.value;
        if (connection) { connection.disabled = api && !!list.syncedAt; document.getElementById('api-connection-field').hidden = !api; }
        document.getElementById('api-resource').disabled = api && !!list.syncedAt;
        document.getElementById('api-resource').required = api && !list.syncedAt;
        document.getElementById('api-readonly-note').hidden = !api;
        document.getElementById('add-list-choice').disabled = api || list.items.length >= 500;
        document.getElementById('add-list-choice').hidden = api;
        document.getElementById('no-list-choices').hidden = list.items.length !== 0;
        if (paged) { document.getElementById('no-list-choices').textContent = 'No matching choices. Try a different search.'; }
        // Sort only the displayed rows: API ownership checks retain the source array order.
        var terms = list.id === 'terms' || list.resource === 'academic-periods';
        var displayed = list.items.map(function (item, index) { return {item: item, index: index}; });
        displayed.sort(function (a, b) {
            if (!a.item.label || !b.item.label) { return Number(!a.item.label) - Number(!b.item.label); }
            if (terms) {
                if (!a.item.startOn && !b.item.startOn) { return a.index - b.index; }
                var dates = (a.item.startOn || '9999-99-99').localeCompare(b.item.startOn || '9999-99-99');
                if (dates) { return dates; }
            }
            return a.item.label.localeCompare(b.item.label, undefined, {sensitivity: 'base', numeric: true}) || a.index - b.index;
        });
        displayed.forEach(function (entry) {
            var item = entry.item, index = entry.index;
            var row = document.createElement('tr');
            function cell(input) { var td = document.createElement('td'); td.appendChild(input); row.appendChild(td); }
            var code = control('input', 'text', item.code, 'Choice ' + (index + 1) + ' code', api || originalCodes.has(item.code), function (v) { item.code = v; }); code.required = true; cell(code);
            var label = control('input', 'text', item.label, 'Choice ' + (index + 1) + ' label', api, function (v) { item.label = v; }); label.required = true; cell(label);
            cell(control('textarea', '', item.description, 'Choice ' + (index + 1) + ' description', false, function (v) { item.description = v; remember(item); }));
            var eligible = item.eligible !== false && (!item.endOn || item.endOn >= new Date().toISOString().slice(0, 10));
            var active = document.createElement('input'); active.type = 'checkbox'; active.checked = item.active && (!api || eligible); active.disabled = api && (!list.syncedAt || !eligible); active.setAttribute('aria-label', 'Choice ' + (index + 1) + ' visible on forms'); active.addEventListener('change', function () { item.active = active.checked; remember(item); changed(); });
            if (api && list.syncedAt && !eligible) { var availability = document.createElement('div'); availability.appendChild(active); var unavailable = document.createElement('span'); unavailable.className = 'muted small block'; unavailable.textContent = 'Unavailable in Colleague or term ended'; availability.appendChild(unavailable); cell(availability); } else { cell(active); }
            var used = usedCodes.has(item.code.toLowerCase());
            var remove = document.createElement('button'); remove.type = 'button'; remove.className = 'btn'; remove.textContent = 'Remove'; remove.disabled = api || used; remove.setAttribute('aria-label', 'Remove choice ' + (index + 1));
            var reason = api ? 'API-managed choices are read-only. Choose Custom to maintain this list.' : used ? 'This code has been used in an application or inquiry. Deactivate it instead.' : 'Remove this unused choice.';
            remove.title = reason;
            if (remove.disabled) { var note = document.createElement('span'); note.className = 'muted small block'; note.id = 'choice-removal-help-' + index; note.textContent = api ? 'API-managed' : 'Used — deactivate instead'; remove.setAttribute('aria-describedby', note.id); var actions = document.createElement('div'); actions.appendChild(remove); actions.appendChild(note); cell(actions); }
            else { cell(remove); }
            remove.addEventListener('click', function () { if (remove.disabled) { return; } list.items.splice(index, 1); changed(); render(); });
            rows.appendChild(row);
        });
    }
    source.addEventListener('change', function () {
        if (source.value === 'api') {
            customItems = copy(list.items);
            // Existing API lists always retain their saved API-owned values.
            if (savedApiItems) { list.items = copy(savedApiItems); }
        } else {
            list.items = copy(customItems);
        }
        list.source = source.value; document.getElementById('list-error').hidden = true; changed(); render();
    });
    document.getElementById('add-list-choice').addEventListener('click', function () { if (source.value === 'api' || list.items.length >= 500) { return; } list.items.push({code: '', label: '', description: '', active: true}); changed(); render(); rows.lastElementChild.querySelector('input').focus(); });
    ['list-name', 'list-description', 'api-resource'].forEach(function (id) { document.getElementById(id).addEventListener('input', changed); });
    form.addEventListener('submit', async function (event) {
        event.preventDefault(); if (saving) { return; }
        var loadingChoices = !!event.submitter && event.submitter.id === 'load-api-choices';
        list.name = document.getElementById('list-name').value; list.description = document.getElementById('list-description').value; list.resource = document.getElementById('api-resource').value; list.source = source.value;
        var connection = document.getElementById('api-connection');
        if (list.source === 'api' && connection) { list.connection = connection.value; }
        if (list.source === 'api' && form.dataset.apiMapping) { list.mapping = JSON.parse(form.dataset.apiMapping); }
        var payload = Object.assign({},list);
        if (paged) { delete payload.items; delete payload.pagination; payload.itemEdits = Array.from(edits.values()); }
        var data = new FormData(); data.set('action', loadingChoices ? 'load-list-choices' : 'save-list'); data.set('csrf', form.dataset.csrf); data.set('revision', list.revision); data.set('list', JSON.stringify(payload));
        var errorBox = document.getElementById('list-error'); errorBox.hidden = true; saving = true; saveButtons.forEach(function (button) { button.disabled = true; }); document.getElementById('list-save-state').textContent = 'Saving…';
        var lockedControls = [];
        if (loadingChoices) {
            loadChoicesButton.textContent = 'Loading choices…';
            document.getElementById('list-save-state').textContent = 'Fetching mapped choices from Colleague…';
            form.querySelectorAll('input, select, textarea, button').forEach(function (control) { lockedControls.push([control, control.disabled]); control.disabled = true; });
        }
        try {
            var response = await fetch(form.dataset.saveUrl, {method: 'POST', body: data, credentials: 'same-origin'});
            var result; try { result = await response.json(); } catch (error) { throw new Error('Your session or access changed. Reload before saving.'); }
            if (!response.ok) { throw new Error(result.error || 'The list could not be saved.'); }
            window.location.assign(result.url);
        } catch (error) { errorBox.textContent = error.message; errorBox.hidden = false; document.getElementById('list-save-state').textContent = 'Not saved'; }
        finally {
            lockedControls.forEach(function (entry) { entry[0].disabled = entry[1]; });
            if (loadChoicesButton) { loadChoicesButton.textContent = 'Save mapping & load choices'; }
            saving = false; saveButtons.forEach(function (button) { button.disabled = false; });
            if (loadChoicesButton) { loadChoicesButton.disabled = !importAvailable(); } }
    });
    // Keep unsaved state visible without blocking source changes or navigation.
    render();
})();
