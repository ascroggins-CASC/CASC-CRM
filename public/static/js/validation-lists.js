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
    var choiceCount = document.getElementById('list-choice-count');
    var pageSize = 50, localPage = 1;
    var previousPage = document.getElementById('list-choice-previous'), nextPage = document.getElementById('list-choice-next');
    var pageSequence = 0, pageTimer;
    function remember(item) { if (paged) { edits.set(item.code, {code:item.code,description:item.description,active:item.active}); } }
    function pageInfo() {
        pager.hidden = false;
        choiceCount.hidden = false;
        choiceCount.textContent = pagination.total.toLocaleString() + (pagination.total === 1 ? ' choice' : ' choices');
        var first = (pagination.page - 1) * pageSize + 1;
        pageStatus.textContent = pagination.matches
            ? 'Showing ' + first.toLocaleString() + '\u2013' + Math.min(pagination.page * pageSize, pagination.matches).toLocaleString() + ' of ' + pagination.matches.toLocaleString()
            : '';
        previousPage.disabled = pagination.page <= 1;
        nextPage.disabled = pagination.page >= pagination.pages;
    }
    async function loadPage(number) {
        if (!paged) { localPage = number; render(); return; }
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
    previousPage.addEventListener('click', function () { loadPage(Math.max(1, pagination.page - 1)); });
    nextPage.addEventListener('click', function () { loadPage(pagination.page + 1); });
    pageSearch.addEventListener('input', function () {
        if (!paged) { loadPage(1); return; }
        pageSequence++;
        clearTimeout(pageTimer);
        pageTimer = setTimeout(function () { loadPage(1); }, 300);
    });
    form.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' || event.isComposing || event.defaultPrevented) { return; }
        if (!event.target.matches('input:not([type="submit"], [type="button"], [type="reset"])')) { return; }
        event.preventDefault();
        if (event.target === pageSearch && !event.repeat) {
            clearTimeout(pageTimer);
            loadPage(1);
        }
    });
    var originalCodes = new Set(list.items.map(function (item) { return item.code; }));
    var usedCodes = new Set(list.usedCodes || []);
    function copy(items) { return JSON.parse(JSON.stringify(items)); }
    var savedApiItems = list.id && list.source === 'api' ? copy(list.items) : null;
    var customItems = copy(list.items);
    var rows = document.getElementById('validation-list-items');
    var source = document.getElementById('list-source');
    var loadChoicesButton = document.getElementById('load-api-choices');
    var loadChoicesLabel = loadChoicesButton && loadChoicesButton.textContent;
    var discardList = document.getElementById('discard-imported-list');
    var apiImportStatus = document.getElementById('api-import-status');
    var saveListButton = document.getElementById('save-list');
    var saveButtons = [saveListButton, loadChoicesButton].filter(Boolean);
    var saving = false, saveDestination = null;
    var leaveDialog = document.getElementById('validation-list-leave');
    if (leaveDialog) {
        var leaveLink;
        document.querySelectorAll('[data-list-leave]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) { return; }
                if (saving) { event.preventDefault(); return; }
                if (form.dataset.dirty !== 'true') { return; }
                event.preventDefault();
                leaveLink = link;
                leaveDialog.returnValue = 'keep';
                leaveDialog.showModal();
            });
        });
        leaveDialog.addEventListener('close', function () {
            if (leaveDialog.returnValue === 'discard') {
                window.location.assign(leaveLink.href);
            } else if (leaveDialog.returnValue === 'save' && form.reportValidity()) {
                saveDestination = leaveLink.href;
                form.requestSubmit(saveListButton);
            } else {
                leaveLink.focus();
            }
        });
    }
    var csvOpen = document.getElementById('open-list-csv');
    var connectionControl = document.getElementById('api-connection');
    function importAvailable() {
        var selected = connectionControl && connectionControl.selectedOptions && connectionControl.selectedOptions[0];
        return (!loadChoicesButton || loadChoicesButton.dataset.importAllowed !== 'false')
            && !!selected && selected.dataset.sis !== 'banner';
    }
    if (connectionControl) { connectionControl.addEventListener('change', function () { changed(); render(); }); }
    function changed() {
        form.dataset.dirty = 'true';
        document.getElementById('list-save-state').textContent = 'Unsaved changes';
    }
    function control(tag, type, value, label, readonly, onInput) {
        var input = document.createElement(tag); if (type) { input.type = type; }
        input.value = value; input.setAttribute('aria-label', label);
        if (tag === 'textarea') { input.rows = 2; input.maxLength = 1000; } else { input.maxLength = 160; }
        input.readOnly = readonly; input.addEventListener('input', function () { onInput(input.value); changed(); }); return input;
    }
    function render() {
        var api = source.value === 'api'; rows.replaceChildren();
        if (discardList) { discardList.disabled = saving; }
        if (paged) { source.disabled = true; }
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
        if (csvOpen) { csvOpen.hidden = api || paged; }
        var query = pageSearch.value.trim();
        var empty = document.getElementById('no-list-choices');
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
        if (!paged) {
            var search = query.toLowerCase();
            if (search) {
                displayed = displayed.filter(function (entry) {
                    return (entry.item.label + ' ' + entry.item.code).toLowerCase().includes(search);
                });
            }
            var pages = Math.max(1, Math.ceil(displayed.length / pageSize));
            localPage = Math.min(localPage, pages);
            pagination = {page:localPage, pages:pages, matches:displayed.length, total:list.items.length};
            displayed = displayed.slice((localPage - 1) * pageSize, localPage * pageSize);
        }
        pageInfo();
        empty.hidden = displayed.length !== 0;
        empty.textContent = query ? 'No matching choices. Try a different search.' : 'No choices yet.';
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
    document.getElementById('add-list-choice').addEventListener('click', function () {
        if (source.value === 'api' || list.items.length >= 500) { return; }
        list.items.push({code: '', label: '', description: '', active: true});
        pageSearch.value = '';
        localPage = Math.ceil(list.items.length / pageSize);
        changed();
        render();
        rows.lastElementChild.querySelector('input').focus();
    });
    if (csvOpen) {
        var csvDialog = document.getElementById('list-csv-import');
        var csvFile = document.getElementById('list-csv-file');
        var csvMapping = document.getElementById('list-csv-mapping');
        var csvStatus = document.getElementById('list-csv-status');
        var csvAdd = document.getElementById('list-csv-add');
        var csvColumns = document.getElementById('list-csv-columns');
        var csvRows = document.getElementById('list-csv-rows');
        var csvFields = [];
        var roles = [
            {key:'', label:'Ignore column', headings:[]},
            {key:'code', label:'Choice code', headings:['code','choice code']},
            {key:'label', label:'Display label', headings:['label','display label']},
            {key:'description', label:'Help text', headings:['description','help text']}
        ];
        var csvSequence = 0;

        async function readCsv(mapping) {
            var data = new FormData();
            data.set('action', 'read-list-csv');
            data.set('csrf', form.dataset.csrf);
            data.set('choices_csv', csvFile.files[0]);
            if (mapping) { data.set('column_mapping', JSON.stringify(mapping)); }
            var response = await fetch(form.dataset.saveUrl, {method:'POST', body:data, credentials:'same-origin'});
            var result;
            try { result = await response.json(); }
            catch (_) { throw new Error('The CSV could not be read. Check your session and try again.'); }
            if (!response.ok) { throw new Error(result.error || 'The CSV could not be read.'); }
            return result;
        }

        function mappedColumns() {
            var mapping = {code:null, label:null, description:null};
            for (var index = 0; index < csvFields.length; index++) {
                var role = csvFields[index].value;
                if (!role) { continue; }
                if (mapping[role] !== null) { return null; }
                mapping[role] = index;
            }
            return mapping;
        }

        function updateMapping(showError) {
            var mapping = mappedColumns();
            csvAdd.disabled = !mapping || mapping.code === null || mapping.label === null;
            csvStatus.textContent = showError && !mapping ? 'Use each field only once.' : '';
        }

        function renderCsv(result) {
            csvColumns.replaceChildren();
            csvRows.replaceChildren();
            var headings = result.columns.map(function (heading) { return heading.toLowerCase(); });
            csvFields = result.columns.map(function (heading, index) {
                var column = document.createElement('th');
                column.scope = 'col';
                var select = document.createElement('select');
                var columnName = heading || 'Column ' + (index + 1);
                select.setAttribute('aria-label', 'Map column ' + (index + 1) + ' (' + columnName + ')');
                roles.forEach(function (role) {
                    var option = document.createElement('option');
                    option.value = role.key;
                    option.textContent = role.label;
                    select.appendChild(option);
                });
                var suggested = roles.find(function (role) {
                    return role.headings.includes(headings[index])
                        && headings.filter(function (name) { return role.headings.includes(name); }).length === 1;
                });
                select.value = suggested ? suggested.key : '';
                select.addEventListener('change', function () { updateMapping(true); });
                var name = document.createElement('div');
                name.textContent = columnName;
                column.appendChild(select);
                column.appendChild(name);
                csvColumns.appendChild(column);
                return select;
            });
            result.rows.forEach(function (values) {
                var row = document.createElement('tr');
                values.forEach(function (value) {
                    var cell = document.createElement('td');
                    cell.textContent = value;
                    row.appendChild(cell);
                });
                csvRows.appendChild(row);
            });
        }

        csvOpen.addEventListener('click', function () {
            if (source.value !== 'local' || saving || paged) { return; }
            csvSequence++;
            csvFile.value = '';
            csvFile.disabled = false;
            csvMapping.disabled = false;
            csvMapping.hidden = true;
            csvAdd.disabled = true;
            csvStatus.textContent = '';
            csvDialog.showModal();
        });
        document.getElementById('cancel-list-csv').addEventListener('click', function () { csvDialog.close(); });
        csvFile.addEventListener('change', async function () {
            var ticket = ++csvSequence;
            csvMapping.hidden = true;
            csvAdd.disabled = true;
            csvStatus.textContent = '';
            if (!csvFile.files[0]) { return; }
            csvStatus.textContent = 'Reading column headings…';
            try {
                var result = await readCsv();
                if (ticket !== csvSequence || !csvDialog.open) { return; }
                renderCsv(result);
                csvMapping.hidden = false;
                updateMapping(false);
            } catch (error) {
                if (ticket === csvSequence && csvDialog.open) { csvStatus.textContent = error.message; }
            }
        });
        csvAdd.addEventListener('click', async function () {
            if (csvAdd.disabled || source.value !== 'local' || saving || paged) { return; }
            var ticket = ++csvSequence;
            var columns = mappedColumns();
            csvAdd.disabled = true;
            csvFile.disabled = true;
            csvMapping.disabled = true;
            csvStatus.textContent = 'Checking choices…';
            try {
                var result = await readCsv(columns);
                if (ticket !== csvSequence || !csvDialog.open || source.value !== 'local' || saving) { return; }
                var existing = new Set(list.items.map(function (item) { return item.code.trim().toLowerCase(); }));
                var duplicate = result.items.find(function (item) { return existing.has(item.code.toLowerCase()); });
                if (duplicate) { throw new Error('Choice code "' + duplicate.code + '" is already in the list. Remove it from the CSV and try again.'); }
                if (list.items.length + result.items.length > 500) { throw new Error('A custom validation list supports up to 500 choices.'); }
                list.items.push(...result.items);
                changed();
                render();
                csvDialog.close();
                document.getElementById('list-save-state').textContent = result.items.length + (result.items.length === 1 ? ' choice' : ' choices') + ' added from CSV. Review and save the list.';
            } catch (error) {
                if (ticket === csvSequence && csvDialog.open) { csvStatus.textContent = error.message; }
            } finally {
                if (ticket === csvSequence) {
                    csvFile.disabled = false;
                    csvMapping.disabled = false;
                    csvAdd.disabled = !columns || columns.code === null || columns.label === null;
                }
            }
        });
    }
    ['list-name', 'list-description', 'api-resource'].forEach(function (id) { document.getElementById(id).addEventListener('input', changed); });
    form.addEventListener('submit', async function (event) {
        event.preventDefault(); if (saving) { return; }
        var destination = saveDestination;
        saveDestination = null;
        var loadingChoices = !!event.submitter && event.submitter.id === 'load-api-choices';
        list.name = document.getElementById('list-name').value; list.description = document.getElementById('list-description').value; list.resource = document.getElementById('api-resource').value; list.source = source.value;
        if (list.source === 'api' && form.dataset.apiMappingError) {
            apiImportStatus.textContent = form.dataset.apiMappingError;
            return;
        }
        var connection = document.getElementById('api-connection');
        if (list.source === 'api' && connection) { list.connection = connection.value; }
        if (list.source === 'api' && form.dataset.apiMapping) { list.mapping = JSON.parse(form.dataset.apiMapping); }
        var payload = Object.assign({},list);
        if (paged) { delete payload.items; delete payload.pagination; payload.itemEdits = Array.from(edits.values()); }
        var data = new FormData(); data.set('action', loadingChoices ? 'load-list-choices' : 'save-list'); data.set('csrf', form.dataset.csrf); data.set('revision', list.revision); data.set('list', JSON.stringify(payload));
        var errorBox = document.getElementById('list-error'); errorBox.hidden = true; saving = true; saveButtons.forEach(function (button) { button.disabled = true; }); document.getElementById('list-save-state').textContent = 'Saving…';
        if (discardList) { discardList.disabled = true; }
        var lockedControls = [];
        if (loadingChoices) {
            loadChoicesButton.textContent = 'Loading choices…';
            document.getElementById('list-save-state').textContent = 'Fetching mapped choices from Colleague…';
            if (apiImportStatus) {
                var count = Number(form.dataset.apiSourceCount);
                var large = payload.resource === 'educational-institutions' || count > 500;
                var total = count > 500 ? ' ' + count.toLocaleString() + ' source records' : ' the full resource';
                apiImportStatus.textContent = large
                    ? 'Large import in progress. The CRM is fetching' + total + ' from Colleague. This can take several minutes. Keep this page open.'
                    : 'Import in progress. Fetching choices from Colleague…';
            }
            form.querySelectorAll('input, select, textarea, button').forEach(function (control) { lockedControls.push([control, control.disabled]); control.disabled = true; });
        }
        try {
            var response = await fetch(form.dataset.saveUrl, {method: 'POST', body: data, credentials: 'same-origin'});
            if (loadingChoices && response.status === 504) {
                throw new Error('The server timed out waiting for Colleague. Check whether the list was saved before retrying.');
            }
            var result; try { result = await response.json(); } catch (error) { throw new Error('Your session or access changed. Reload before saving.'); }
            if (!response.ok) { throw new Error(result.error || 'The list could not be saved.'); }
            if (loadingChoices && apiImportStatus) { apiImportStatus.textContent = 'Choices imported. Opening the saved list…'; }
            window.location.assign(destination || result.url);
        } catch (error) {
            errorBox.textContent = error.message; errorBox.hidden = false;
            if (loadingChoices && apiImportStatus) { apiImportStatus.textContent = error.message; }
            document.getElementById('list-save-state').textContent = loadingChoices ? 'Import not confirmed' : 'Not saved';
        } finally {
            lockedControls.forEach(function (entry) { entry[0].disabled = entry[1]; });
            if (loadChoicesButton) { loadChoicesButton.textContent = loadChoicesLabel; }
            if (discardList) { discardList.disabled = false; }
            saving = false; saveButtons.forEach(function (button) { button.disabled = false; });
            if (loadChoicesButton) { loadChoicesButton.disabled = !importAvailable(); } }
    });
    // Keep unsaved state visible without blocking source changes or navigation.
    render();
})();
