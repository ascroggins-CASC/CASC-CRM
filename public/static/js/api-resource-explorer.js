(function () {
    'use strict';
    var form = document.getElementById('validation-list-form');
    if (!form) { return; }
    var source = document.getElementById('list-source');
    var resource = document.getElementById('api-resource');
    var resourceSearch = document.getElementById('api-resource-search');
    var searchStatus = document.getElementById('api-resource-search-status');
    var connection = document.getElementById('api-connection');
    var connectionEpoch = 0;
    var panel = document.getElementById('api-preview-panel');
    var status = document.getElementById('api-preview-status');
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
        searchStatus.textContent = liveEnabled ? 'Loading API resources…' : 'Live API discovery is unavailable in this session.';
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
        if (response.status === 504) {
            throw new Error('The gateway timed out waiting for API data. Try again.');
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
    function filterResources() {
        if (syncCatalogLock() || !resourceSearch || !resources || resourceSearch.disabled) { return; }
        var query = resourceSearch.value.trim().replace(/^[*%]+|[*%]+$/g, '').toLowerCase();
        var matches = resources.filter(function (entry) { return entry.name.toLowerCase().includes(query); });
        renderResourceOptions(matches, resource.value);
        searchStatus.textContent = query
            ? matches.length + ' of ' + resources.length + ' resources match.'
            : resources.length + ' resources available.';
    }
    if (resourceSearch) { resourceSearch.addEventListener('input', filterResources); }
    var mappingPanel = document.getElementById('api-field-mapping');
    var mappingKeys = ['code', 'label', 'description', 'active'];
    var availabilityValue = document.getElementById('map-active-value');
    var termDateSettings = document.getElementById('term-date-settings');
    var termDateSetup = document.getElementById('term-date-setup');
    var termDateBounds = document.getElementById('term-date-bounds');
    var termStartFrom = document.getElementById('term-start-from');
    var termStartThrough = document.getElementById('term-start-through');
    var fields = [], fieldValues = {}, fieldsLoaded = false;
    var columnMappings = [];
    var roles = {code:'Choice code', label:'Display label', description:'Help text', active:'Availability field'};
    var pendingMapping = Object.assign({}, saved.mapping || ((resource.value === 'academic-periods' || resource.value === 'academic-programs') ? {code:'/code',label:'/title',description:'',active:'',activeValue:''} : {}));
    function canFilterTermDates() {
        return !!termDateSettings && source.value === 'api' && resource.value === 'academic-periods';
    }

    function renderMappings() {
        var api = source.value === 'api';
        mappingPanel.hidden = !api;
        if (termDateSettings) {
            var useDates = canFilterTermDates();
            termDateSettings.hidden = false;
            termDateSetup.hidden = useDates;
            termDateBounds.hidden = !useDates;
            termStartFrom.disabled = !useDates;
            termStartThrough.disabled = !useDates;
            termStartFrom.value = useDates ? pendingMapping.termStartFrom || '' : '';
            termStartThrough.value = useDates ? pendingMapping.termStartThrough || '' : '';
        }
        var field = pendingMapping.active;
        var availability = document.getElementById('api-availability-value');
        if (availability) { availability.hidden = !field; }
        var previous = pendingMapping.activeValue;
        var hasSelection = !!field && previous !== undefined && previous !== '';
        var values = fieldValues[field] || [];
        availabilityValue.replaceChildren();
        option(availabilityValue, '', 'Choose a value');
        values.forEach(function (value) {
            option(availabilityValue, JSON.stringify(value), value === null ? 'Blank (null or empty)' : value);
        });
        if (hasSelection && !values.includes(previous)) {
            option(availabilityValue, JSON.stringify(previous), (previous === null ? 'Blank (null or empty)' : previous) + ' (saved value)');
        }
        availabilityValue.value = hasSelection ? JSON.stringify(previous) : '';
        availabilityValue.disabled = !api || !field || !fieldsLoaded;
        availabilityValue.required = api && !!field;
        collectMapping();
    }

    function collectMapping() {
        if (source.value !== 'api') {
            delete form.dataset.apiMapping;
            delete form.dataset.apiMappingError;
            return;
        }
        var mapping = {};
        mappingKeys.forEach(function (key) { mapping[key] = pendingMapping[key] || ''; });
        mapping.activeValue = mapping.active && pendingMapping.activeValue !== undefined ? pendingMapping.activeValue : '';
        if (canFilterTermDates()) {
            if (pendingMapping.termStartFrom) { mapping.termStartFrom = pendingMapping.termStartFrom; }
            if (pendingMapping.termStartThrough) { mapping.termStartThrough = pendingMapping.termStartThrough; }
        }
        var invalidRange = mapping.termStartFrom && mapping.termStartThrough && mapping.termStartFrom > mapping.termStartThrough;
        if (invalidRange) {
            delete form.dataset.apiMapping;
            form.dataset.apiMappingError = 'The latest term start date must be on or after the earliest start date.';
        } else if (mapping.code && mapping.label && (!mapping.active || mapping.activeValue !== '')) {
            form.dataset.apiMapping = JSON.stringify(mapping);
            delete form.dataset.apiMappingError;
        } else {
            delete form.dataset.apiMapping;
            form.dataset.apiMappingError = mapping.code && mapping.label
                ? 'Choose the value that means available.'
                : 'Assign a choice code and a display label above the sample.';
        }
    }

    function mappingChanged() {
        var message = document.getElementById('api-import-status');
        if (message) { message.textContent = ''; }
        form.dataset.dirty = 'true';
        document.getElementById('list-save-state').textContent = 'Unsaved changes';
    }

    availabilityValue.addEventListener('change', function () {
        pendingMapping.activeValue = availabilityValue.value === '' ? '' : JSON.parse(availabilityValue.value);
        collectMapping();
        mappingChanged();
    });

    if (termDateSettings) {
        [termStartFrom, termStartThrough].forEach(function (input) {
            input.addEventListener('input', function () {
                pendingMapping.termStartFrom = termStartFrom.value;
                pendingMapping.termStartThrough = termStartThrough.value;
                collectMapping();
                mappingChanged();
            });
        });
    }

    function pathFor(column) { return '/' + String(column).replace(/~/g, '~0').replace(/\//g, '~1'); }
    function fieldLabel(path) {
        return path.slice(1).split('/').map(function (part) {
            return part.replace(/~1/g, '/').replace(/~0/g, '~');
        }).join('.');
    }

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
        mappingChanged();
    }

    function renderTable(result) {
        tableBox.replaceChildren();
        columnMappings = [];
        var simpleColumns = displayColumns(result);
        var visible = showAllColumns.checked ? result.columns : simpleColumns;
        var paths = result.fields || [];
        var columns = visible.map(function (name) {
            var path = pathFor(name);
            return {name:name, key:name, path:paths.includes(path) ? path : ''};
        });
        var topPaths = result.columns.map(pathFor);
        var mappedPaths = mappingKeys.map(function (role) { return pendingMapping[role]; }).filter(Boolean);
        var extra = Array.from(new Set(paths.filter(function (path) {
            return showAllColumns.checked && !topPaths.includes(path);
        }).concat(mappedPaths)));
        extra.forEach(function (path) {
            if (columns.some(function (column) { return column.path === path; })) { return; }
            var available = paths.includes(path);
            columns.push({name:fieldLabel(path) + (available ? '' : ' (saved field)'), path:path});
        });
        var hiddenCount = result.columns.length - simpleColumns.length + paths.filter(function (path) {
            return !topPaths.includes(path) && !mappedPaths.includes(path);
        }).length;
        columnSummary.textContent = showAllColumns.checked ? '' : (hiddenCount ? hiddenCount + ' additional fields hidden.' : '');
        if (!columns.length) {
            var empty = document.createElement('p'); empty.className = 'api-preview-empty muted';
            empty.textContent = result.rows.length
                ? 'Select Show all columns to inspect this resource.'
                : 'No records returned for this resource.';
            tableBox.appendChild(empty); return;
        }
        var table = document.createElement('table'); table.className = 'table';
        var caption = document.createElement('caption'); caption.className = 'sr-only'; caption.textContent = resource.value + ' sample rows'; table.appendChild(caption);
        var head = document.createElement('thead'), headings = document.createElement('tr');
        columns.forEach(function (column) {
            var th = document.createElement('th');
            th.scope = 'col';
            var path = column.path;
            if (path) {
                var select = document.createElement('select');
                select.setAttribute('aria-label', 'Mapping for ' + column.name);
                select.addEventListener('change', function () { mapColumn(path, select.value); });
                th.appendChild(select);
                columnMappings.push({path:path, select:select});
            }
            var label = document.createElement('div');
            label.textContent = column.name;
            th.appendChild(label);
            headings.appendChild(th);
        });
        syncColumnMappings();
        head.appendChild(headings); table.appendChild(head);
        var body = document.createElement('tbody');
        result.rows.forEach(function (row, index) {
            var tr = document.createElement('tr');
            var extraValues = result.fieldRows?.[index] || {};
            columns.forEach(function (column) {
                var td = document.createElement('td');
                td.textContent = (column.key === undefined ? extraValues[column.path] : row[column.key]) || '';
                tr.appendChild(td);
            });
            body.appendChild(tr);
        });
        if (!result.rows.length) {
            var emptyRow = document.createElement('tr'), emptyCell = document.createElement('td');
            emptyCell.colSpan = columns.length;
            emptyCell.textContent = 'No records returned for this resource.';
            emptyRow.appendChild(emptyCell);
            body.appendChild(emptyRow);
        }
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
            renderMappings();
            lastPreview = result; renderTable(result);
            form.dataset.apiSourceCount = result.total || '';
            status.textContent = 'Showing ' + result.rows.length + (result.total ? ' of ' + result.total : '') + ' records.';
            reload.textContent = 'Refresh API sample';
        } catch (error) {
            if (ticket === sequence) {
                status.textContent = error.message;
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
        catalogLoading(true);
        catalogRequest = (async function () {
            try {
                var result = await request('api-resources', {refresh: force ? '1' : '0'});
                if (epoch !== connectionEpoch) { return; }
                if (!Array.isArray(result.resources)) { throw new Error('The server did not return an API resource list. Try again.'); }
                resources = result.resources;
                renderResourceOptions(resources, previous);
                catalogLoading(false);
                if (resourceSearch) {
                    resourceSearch.disabled = source.value !== 'api' || resource.disabled;
                    searchStatus.textContent = resources.length + ' resources available.';
                    if (resourceSearch.value.trim()) { filterResources(); }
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
        fields = []; fieldValues = {}; fieldsLoaded = false; pendingMapping = resource.value === saved.resource ? Object.assign({}, saved.mapping) : {};
        renderMappings(); preview();
    });
    if (connection) { connection.addEventListener('change', function () {
        delete form.dataset.apiSourceCount;
        connectionEpoch++; sequence++; catalogRequest = null; resources = null; fields = []; fieldValues = {}; fieldsLoaded = false; pendingMapping = {};
        reload.disabled = !liveEnabled;
        if (resourceSearch) { resourceSearch.value = ''; }
        resource.replaceChildren(); option(resource, '', 'Choose an API resource'); resource.value = '';
        lastPreview = null; tableBox.replaceChildren(); renderMappings(); document.getElementById('list-save-state').textContent = 'Unsaved changes';
        load(false);
    }); }
    loadCatalogButton.addEventListener('click', function () {
        if (!loadCatalogButton.hidden && !loadCatalogButton.disabled) { load(true); }
    });
    reload.addEventListener('click', function () {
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
            status.textContent = 'Showing ' + lastPreview.rows.length + (lastPreview.total ? ' of ' + lastPreview.total : '') + ' records.';
            reload.textContent = 'Refresh API sample';
        }
    }
    load(false);
})();
