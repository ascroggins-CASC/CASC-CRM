(function () {
    'use strict';
    var form = document.getElementById('validation-list-form');
    if (!form) { return; }
    var source = document.getElementById('list-source');
    var resource = document.getElementById('api-resource');
    var resourceSearch = document.getElementById('api-resource-search');
    var searchStatus = document.getElementById('api-resource-search-status');
    var searchTimer = null, searchSequence = 0;
    var connection = document.getElementById('api-connection');
    var connectionEpoch = 0;
    var panel = document.getElementById('api-preview-panel');
    var status = document.getElementById('api-preview-status');
    var sample = document.getElementById('api-sample');
    var tableBox = document.getElementById('api-preview-table');
    var reload = document.getElementById('reload-api-resources');
    var loadCatalogButton = document.getElementById('load-api-resources');
    var showAllColumns = document.getElementById('api-show-all-columns');
    var columnSummary = document.getElementById('api-column-summary');
    var lastPreview = null;
    var revealedColumns = new WeakMap();
    var saved = JSON.parse(document.getElementById('validation-list-data').textContent);
    var resources = null, catalogRequest = null, sequence = 0;
    var bootstrapNode = document.getElementById('api-resource-bootstrap');
    var bootstrap = bootstrapNode ? JSON.parse(bootstrapNode.textContent) : null;
    var liveEnabled = !bootstrap || bootstrap.liveEnabled !== false;
    reload.disabled = !liveEnabled;
    var savedResource = bootstrap ? bootstrap.previewResource : saved.resource;
    function currentSavedResource() {
        return savedResource && (!bootstrap || !connection || connection.value === bootstrap.savedConnection) ? savedResource : '';
    }
    function syncCatalogLock() {
        var locked = source.value === 'api' && !!saved.syncedAt;
        loadCatalogButton.disabled = locked || !liveEnabled || !!catalogRequest;
        if (locked || !liveEnabled || source.value !== 'api') { loadCatalogButton.hidden = true; }
        if (locked) {
            if (resourceSearch) { resourceSearch.disabled = true; }
            searchStatus.textContent = 'This imported list\u2019s API resource is locked. Create a new validation list to use a different resource.';
        }
        return locked;
    }
    function catalogLoading(loading) {
        resource.ariaBusy = loading ? 'true' : 'false';
        if (resourceSearch) { resourceSearch.disabled = loading || source.value !== 'api' || resource.disabled || !resources; }
        if (loading) { searchStatus.textContent = 'Loading API resources...'; }
    }
    function showUnloadedCatalog() {
        renderResourceOptions([], currentSavedResource());
        catalogLoading(false);
        searchStatus.textContent = liveEnabled ? '' : 'Live API discovery is unavailable in this session.';
        syncCatalogLock();
    }
    async function request(action, fields) {
        var data = new FormData();
        data.set('action', action); data.set('csrf', form.dataset.csrf);
        data.set('connection', connection ? connection.value : 'ethos-default');
        Object.keys(fields || {}).forEach(function (key) { data.set(key, fields[key]); });
        var response = await fetch(form.dataset.saveUrl, {method: 'POST', body: data, credentials: 'same-origin', headers: {Accept: 'application/json'}});
        if (response.status === 401 || response.status === 403 || response.redirected) {
            throw new Error('Your session could not load API data. Reload the page and sign in again if prompted.');
        }
        var result;
        try { result = await response.json(); } catch (error) { throw new Error('The request could not finish. Check your connection and reload if your session changed.'); }
        if (!response.ok) { throw new Error(result.error || 'The resource could not be loaded.'); }
        return result;
    }
    function option(select, value, label) {
        var node = document.createElement('option'); node.value = value; node.textContent = label; select.appendChild(node);
    }
    function selected() { return resource.value === currentSavedResource() || (resources || []).some(function (entry) { return entry.name === resource.value; }); }
    function renderResourceOptions(matches, previous) {
        resource.replaceChildren(); option(resource, '', resources && !matches.length ? 'No matching resources' : 'Choose an API resource');
        matches.forEach(function (entry) { option(resource, entry.name, entry.label || entry.name); });
        if (previous && (previous === currentSavedResource() || (resources || []).some(function (entry) { return entry.name === previous; }))) {
            if (!matches.some(function (entry) { return entry.name === previous; })) { option(resource, previous, previous + (previous === currentSavedResource() ? ' (saved resource)' : ' (current selection)')); }
            resource.value = previous;
        } else { resource.value = ''; }
    }
    async function filterResources() {
        if (syncCatalogLock()) { return; }
        if (!resourceSearch || !resources || resourceSearch.disabled) { return; }
        var ticket = ++searchSequence, epoch = connectionEpoch;
        searchStatus.textContent = 'Filtering resources…';
        try {
            var result = await request('api-resources', {search: resourceSearch.value});
            if (ticket !== searchSequence || epoch !== connectionEpoch) { return; }
            renderResourceOptions(result.resources, resource.value);
            searchStatus.textContent = result.matchedResources + ' of ' + result.totalResources + ' resources match.';
        } catch (error) { if (ticket === searchSequence && epoch === connectionEpoch) { searchStatus.textContent = error.message; } }
    }
    if (resourceSearch) { resourceSearch.addEventListener('input', function () {
        searchSequence++; clearTimeout(searchTimer); searchTimer = setTimeout(filterResources, 250);
    }); }
    var mappingPanel = document.getElementById('api-field-mapping');
    form.addEventListener('invalid', function (event) {
        var disclosure = event.target.closest?.('.api-mapping-disclosure');
        if (disclosure) { disclosure.open = true; }
    }, true);
    var mappingKeys = ['code', 'label', 'description', 'active'];
    var fields = [], fieldValues = {}, fieldsLoaded = false;
    var columnMappings = [];
    var roles = {code:'Choice code', label:'Display label', description:'Help text', active:'Availability field'};
    var pendingMapping = saved.mapping || ((resource.value === 'academic-periods' || resource.value === 'academic-programs') ? {code:'/code',label:'/title',description:'',active:'',activeValue:''} : {});
    function mappingState() {
        var state = {};
        mappingKeys.forEach(function (key) { state[key] = key === 'description' && !fieldsLoaded ? (pendingMapping.description || '') : document.getElementById('map-' + key).value; });
        state.activeValue = document.getElementById('map-active-value').value;
        return state;
    }
    function collectMapping() {
        var state = mappingState();
        document.getElementById('map-active-value').required = source.value === 'api' && !!state.active;
        if (state.code && state.label) { form.dataset.apiMapping = JSON.stringify(state); }
        else { delete form.dataset.apiMapping; }
    }
    function renderAvailabilityValues() {
        var field = document.getElementById('map-active').value;
        var select = document.getElementById('map-active-value');
        var availability = document.getElementById('api-availability-value');
        if (availability) { availability.hidden = !field; }
        var previous = pendingMapping.active === field ? (pendingMapping.activeValue || '') : '';
        var values = fieldValues[field] || [];
        select.replaceChildren(); option(select, '', field ? 'Choose a value' : 'Choose an availability field first');
        values.forEach(function (value) { option(select, value, value); });
        if (field && previous && !values.includes(previous)) { option(select, previous, previous + (fieldsLoaded ? ' (saved value; not in preview)' : ' (saved value; awaiting preview)')); }
        select.value = field ? previous : '';
        select.disabled = source.value !== 'api' || !field || !fieldsLoaded;
    }
    function renderMappings() {
        mappingPanel.hidden = source.value !== 'api';
        mappingKeys.forEach(function (key) {
            var select = document.getElementById('map-' + key);
            select.replaceChildren(); option(select, '', key === 'active' || key === 'description' ? 'None' : 'Choose a field');
            var paths = fields.slice();
            if (key !== 'description' && pendingMapping[key] && !paths.includes(pendingMapping[key])) { paths.push(pendingMapping[key]); }
            paths.forEach(function (path) {
                var label = path.slice(1).split('/').map(function (part) { return part.replace(/~1/g,'/').replace(/~0/g,'~'); }).join('.');
                if (!fields.includes(path)) { label += fieldsLoaded ? ' (configured mapping; not returned in preview)' : ' (configured mapping; awaiting preview)'; }
                option(select, path, label);
            });
            select.value = key === 'description' && !fields.includes(pendingMapping[key]) ? '' : (pendingMapping[key] || '');
            select.required = source.value === 'api' && (key === 'code' || key === 'label');
            select.disabled = source.value !== 'api' || (key === 'code' && !!saved.syncedAt) || (key === 'description' && !fieldsLoaded);
        });
        renderAvailabilityValues();
        collectMapping();
    }
    mappingKeys.concat(['active-value']).forEach(function (key) {
        document.getElementById('map-' + key).addEventListener('change', function () {
            if (key === 'active') {
                var field = document.getElementById('map-active').value;
                if (field !== pendingMapping.active) { pendingMapping.activeValue = ''; }
                pendingMapping.active = field; renderAvailabilityValues();
            }
            pendingMapping = mappingState(); collectMapping(); document.getElementById('list-save-state').textContent = 'Unsaved changes';
            if (lastPreview) { renderTable(lastPreview); }
        });
    });
    document.getElementById('map-active-value').addEventListener('input', function () {
        pendingMapping = mappingState(); collectMapping(); document.getElementById('list-save-state').textContent = 'Unsaved changes';
    });
    function displayColumns(result) {
        var mapped = mappingKeys.map(function (key) {
            return (pendingMapping[key] || '').split('/')[1] || '';
        }).map(function (key) { return key.replace(/~1/g, '/').replace(/~0/g, '~'); });
        var revealed = revealedColumns.get(result) || [];
        mapped.forEach(function (column) { if (column && !revealed.includes(column)) { revealed.push(column); } });
        revealedColumns.set(result, revealed);
        return result.columns.filter(function (column) {
            if (revealed.includes(column)) { return true; }
            if (/^(id|guid|uuid|category|metadata|links|_links)$/i.test(column) || /(?:Id|ID|Guid|GUID|Uuid|UUID)$/.test(column) || /[_-](id|guid|uuid)$/i.test(column)) { return false; }
            var values = result.rows.map(function (row) { return row[column] || ''; }).filter(function (value) { return value !== ''; });
            if (!values.length) { return true; }
            var technical = values.every(function (value) {
                if (/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(value)) { return true; }
                try { var parsed = JSON.parse(value); return parsed !== null && typeof parsed === 'object'; } catch (error) { return false; }
            });
            return !technical;
        });
    }
    function syncColumnMappings() {
        columnMappings.forEach(function (entry) {
            var matches = mappingKeys.filter(function (key) { return pendingMapping[key] === entry.path; });
            var select = entry.select;
            select.replaceChildren();
            option(select, '', 'Unmapped');
            mappingKeys.forEach(function (key) {
                if (key !== 'code' || !saved.syncedAt || matches.includes(key)) { option(select, key, roles[key]); }
            });
            if (matches.length > 1) { option(select, 'multiple', 'Multiple mappings'); }
            select.value = matches.length > 1 ? 'multiple' : (matches[0] || '');
            select.disabled = !!saved.syncedAt && matches.includes('code');
        });
    }

    function mapColumn(path, role) {
        if (role === 'multiple' || (saved.syncedAt && (role === 'code' || pendingMapping.code === path))) { return; }
        var previousAvailability = pendingMapping.active;
        mappingKeys.forEach(function (key) {
            if (pendingMapping[key] === path) { pendingMapping[key] = ''; }
        });
        if (role) { pendingMapping[role] = path; }
        if (pendingMapping.active !== previousAvailability) { pendingMapping.activeValue = ''; }
        renderMappings();
        syncColumnMappings();
        document.getElementById('list-save-state').textContent = 'Unsaved changes';
    }

    function renderTable(result) {
        tableBox.replaceChildren();
        columnMappings = [];
        var simpleColumns = displayColumns(result);
        var columns = showAllColumns.checked ? result.columns : simpleColumns;
        var hiddenCount = result.columns.length - simpleColumns.length;
        columnSummary.textContent = showAllColumns.checked ? 'Showing all ' + columns.length + ' columns. Mapping choices are unchanged.' : 'Showing ' + columns.length + ' columns; ' + hiddenCount + ' technical columns hidden. Columns revealed by mappings stay visible.';
        if (!result.rows.length) {
            var empty = document.createElement('p'); empty.className = 'api-preview-empty muted';
            empty.textContent = 'No records returned for this resource.';
            tableBox.appendChild(empty); columnSummary.textContent = ''; return;
        }
        if (!columns.length) { var note = document.createElement('p'); note.className = 'notice'; note.textContent = 'No simple display columns were returned. Choose Show all columns to inspect this resource.'; tableBox.appendChild(note); return; }
        var table = document.createElement('table'); table.className = 'table';
        var caption = document.createElement('caption'); caption.className = 'sr-only'; caption.textContent = resource.value + ' sample rows'; table.appendChild(caption);
        var head = document.createElement('thead'), headings = document.createElement('tr');
        columns.forEach(function (column) {
            var th = document.createElement('th');
            th.scope = 'col';
            var path = '/' + column.replace(/~/g, '~0').replace(/\//g, '~1');
            if ((result.fields || []).includes(path)) {
                var select = document.createElement('select');
                select.setAttribute('aria-label', 'Mapping for ' + column);
                select.addEventListener('change', function () { mapColumn(path, select.value); });
                th.appendChild(select);
                columnMappings.push({path:path, select:select});
            }
            var label = document.createElement('div');
            label.textContent = column;
            th.appendChild(label);
            headings.appendChild(th);
        });
        syncColumnMappings();
        head.appendChild(headings); table.appendChild(head);
        var body = document.createElement('tbody');
        result.rows.forEach(function (row) {
            var tr = document.createElement('tr');
            columns.forEach(function (column) { var td = document.createElement('td'); td.textContent = row[column] || ''; tr.appendChild(td); });
            body.appendChild(tr);
        });
        table.appendChild(body); tableBox.appendChild(table);
    }
    showAllColumns.addEventListener('change', function () { if (lastPreview) { renderTable(lastPreview); } });
    async function preview(refresh) {
        var ticket = ++sequence;
        reload.disabled = !liveEnabled;
        tableBox.replaceChildren();
        lastPreview = null; columnSummary.textContent = '';
        if (!liveEnabled) { status.textContent = 'Open this page on the host computer at localhost to preview or import API choices.'; return; }
        if (source.value !== 'api' || !resource.value || !selected()) { status.textContent = 'Choose a resource to inspect up to 20 rows in reverse order.'; return; }
        status.textContent = 'Loading up to 20 rows from ' + resource.value + '…';
        try {
            reload.disabled = true;
            var result = await request('api-preview', {resource: resource.value, refresh: refresh ? '1' : '0'});
            if (ticket !== sequence || source.value !== 'api') { return; }
            fields = result.fields || []; fieldValues = result.fieldValues || {}; fieldsLoaded = true;
            if (pendingMapping.description && !fields.includes(pendingMapping.description)) {
                pendingMapping.description = '';
                document.getElementById('list-save-state').textContent = 'Unsaved changes';
            }
            renderMappings();
            lastPreview = result; renderTable(result);
            if (sample) { sample.open = true; }
            form.dataset.apiSourceCount = result.total || '';
            status.textContent = 'Showing ' + result.rows.length + ' rows' + (result.total ? ' of ' + result.total : '') + (result.mediaType ? ' · ' + result.mediaType : '') + '. Previews are cached for two minutes.';
            if (result.order === 'startOn-desc') { status.textContent += ' Newest start dates first.'; }
            else if (result.order === 'api-reversed') { status.textContent += ' Last records in reverse API order; chronological order is not provided.'; }
            else if (result.order === 'sample-reversed') { status.textContent += ' Sample reversed; the API did not provide a total count.'; }
            reload.textContent = 'Refresh API sample';
        } catch (error) {
            if (ticket === sequence) {
                status.textContent = error.message;
                if (sample) { sample.open = true; }
            }
        }
        finally { if (ticket === sequence) { reload.disabled = !liveEnabled; } }
    }
    async function load(force) {
        panel.hidden = source.value !== 'api'; renderMappings();
        if (syncCatalogLock()) { return; }
        if (resourceSearch) { resourceSearch.disabled = panel.hidden || resource.disabled || !resources; }
        if (panel.hidden) { sequence++; reload.disabled = !liveEnabled; return; }
        if (resources && !force) { return; }
        if (catalogRequest) { return catalogRequest; }
        loadCatalogButton.disabled = true;
        loadCatalogButton.hidden = true;
        var previous = resource.value || currentSavedResource();
        var epoch = connectionEpoch;
        if (!liveEnabled) { showUnloadedCatalog(); return; }
        clearTimeout(searchTimer); searchSequence++;
        catalogLoading(true);
        catalogRequest = (async function () {
            try {
                var result = await request('api-resources', {refresh: force ? '1' : '0'});
                if (epoch !== connectionEpoch) { return; }
                resources = result.resources;
                renderResourceOptions(resources, previous);
                catalogLoading(false);
                if (resourceSearch) {
                    resourceSearch.disabled = source.value !== 'api' || resource.disabled;
                    searchStatus.textContent = resources.length + ' resources available.';
                    if (resourceSearch.value.trim()) { await filterResources(); }
                }
                renderMappings();
                if (source.value === 'api' && !saved.id && !saved.paged) { await preview(); }
            } catch (error) {
                if (epoch === connectionEpoch && source.value === 'api') {
                    searchStatus.textContent = error.message;
                    loadCatalogButton.hidden = false;
                }
            }
            finally { if (epoch === connectionEpoch) { catalogLoading(false); catalogRequest = null; syncCatalogLock(); } }
        })();
        return catalogRequest;
    }
    source.addEventListener('change', function () { load(false); });
    resource.addEventListener('change', function () {
        delete form.dataset.apiSourceCount;
        fields = []; fieldValues = {}; fieldsLoaded = false; pendingMapping = resource.value === saved.resource && saved.mapping ? saved.mapping : {};
        renderMappings(); preview();
    });
    if (connection) { connection.addEventListener('change', function () {
        delete form.dataset.apiSourceCount;
        connectionEpoch++; sequence++; catalogRequest = null; resources = null; fields = []; fieldValues = {}; fieldsLoaded = false; pendingMapping = {};
        reload.disabled = !liveEnabled;
        if (resourceSearch) { clearTimeout(searchTimer); searchSequence++; resourceSearch.value = ''; searchStatus.textContent = ''; }
        resource.replaceChildren(); option(resource, '', 'Choose an API resource'); resource.value = '';
        lastPreview = null; tableBox.replaceChildren(); renderMappings(); document.getElementById('list-save-state').textContent = 'Unsaved changes';
        load(false);
    }); }
    loadCatalogButton.addEventListener('click', function () {
        if (!loadCatalogButton.hidden && !loadCatalogButton.disabled) { load(true); }
    });
    reload.addEventListener('click', function () {
        if (sample) { sample.open = true; }
        preview(true);
    });
    if (saved.id || saved.paged) {
        panel.hidden = source.value !== 'api';
        showUnloadedCatalog();
        status.textContent = 'Load an API sample to inspect the available fields.';
        renderMappings();
        if (bootstrap?.preview && resource.value === bootstrap.previewResource) {
            fields = bootstrap.preview.fields || []; fieldValues = bootstrap.preview.fieldValues || {}; fieldsLoaded = true;
            lastPreview = bootstrap.preview; renderMappings(); renderTable(lastPreview);
            form.dataset.apiSourceCount = lastPreview.total || '';
            status.textContent = 'Showing the cached sample. Refresh to fetch the latest rows.';
            reload.textContent = 'Refresh API sample';
        }
    }
    load(false);
})();
