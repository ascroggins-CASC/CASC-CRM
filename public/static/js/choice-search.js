(function () {
    'use strict';
    var initialized = new WeakSet();
    var remoteStates = new WeakMap();
    function initRemote(search, select, status, form) {
        var timer, requestNumber = 0, controller;
        function option(item) { var node = document.createElement('option'); node.value = item.code; node.textContent = item.label; node.dataset.description = item.description || ''; return node; }
        function display(result) {
            var selected = Array.from(select.options).find(function (item) { return item.value && item.value === select.value; });
            var value = select.value, rows = result.items.map(option);
            if (selected && !result.items.some(function (item) { return item.code === value; })) { rows.push(option({code:value,label:selected.textContent,description:selected.dataset.description})); }
            select.replaceChildren(option({code:'',label:'Choose an option'}), ...rows); select.value = value;
            window.CrmFormBranching?.init(form);
        }
        async function request(query, code) {
            var sequence = ++requestNumber;
            if (controller) { controller.abort(); }
            controller = new AbortController();
            var data = new FormData(); data.set('action','search-form-choices'); data.set('csrf',search.dataset.choiceCsrf || '');
            data.set('list_id',search.dataset.choiceList); data.set('list_revision',search.dataset.choiceRevision); data.set('field_id',search.dataset.choiceField);
            if(search.dataset.choiceExclusions)data.set('excluded_choices',search.dataset.choiceExclusions);
            data.set('query',query); if (code) { data.set('code',code); }
            var formId = form?.querySelector('input[name="form_id"]'); if (formId) { data.set('form_id',formId.value); }
            status.textContent = 'Searching...';
            try {
                var response = await fetch(search.dataset.choiceEndpoint || form.action || window.location.href, {method:'POST',body:data,credentials:'same-origin',signal:controller.signal});
                var result; try { result = await response.json(); } catch (_) { throw new Error('Search could not load. Please try again.'); }
                if (sequence !== requestNumber) { return null; }
                if (!response.ok || !Array.isArray(result.items)) { throw new Error(result.error || 'Search could not load. Please try again.'); }
                display(result);
                status.textContent = result.more ? 'Showing ' + result.items.length + ' of ' + result.matches + ' matches. Narrow your search.' : (result.items.length ? result.items.length + ' matches.' : 'No matching choices.');
                return result;
            } catch (error) {
                if (error.name !== 'AbortError' && sequence === requestNumber) { status.textContent = error.message; }
                return null;
            }
        }
        function schedule() {
            clearTimeout(timer);
            var query = search.value.trim();
            if (query.length < 2) {
                requestNumber++; if (controller) { controller.abort(); }
                display({items:[]}); status.textContent = 'Type at least 2 characters to search.'; return;
            }
            timer = setTimeout(function () { request(query); },300);
        }
        search.maxLength = 120;
        search.addEventListener('input',schedule);
        search.addEventListener('keydown',function (event) { if (event.key === 'Enter') { event.preventDefault(); clearTimeout(timer); if (search.value.trim().length >= 2) { request(search.value.trim()); } } });
        if (form) { form.addEventListener('reset',function () { clearTimeout(timer); requestNumber++; if (controller) { controller.abort(); } setTimeout(schedule,0); }); }
        remoteStates.set(select,{restore:async function (code) {
            var result = await request('',code);
            if (!result?.items.some(function (item) { return item.code === code; })) { return false; }
            if (select.value && select.value !== code) { return false; }
            select.value = code; select.dispatchEvent(new Event('change',{bubbles:true})); return true;
        }});
        status.textContent = 'Type at least 2 characters to search.';
    }
    function init(root) {
        root.querySelectorAll('[data-choice-search]').forEach(function (search) {
            if (initialized.has(search)) { return; }
            var select = document.getElementById(search.dataset.choiceSearch);
            if (!select || select.tagName !== 'SELECT') { return; }
            initialized.add(search);
            // Ordinary dropdowns already support keyboard type-to-select. Do not add a second control.
            if (search.dataset.choiceRemote !== '1') { search.hidden = true; return; }
            var status = document.createElement('p'); status.className = 'choice-search-status muted small'; status.id = search.id + '-status';
            status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
            search.setAttribute('aria-describedby', status.id); search.after(status); search.hidden = false;
            initRemote(search,select,status,search.closest('form'));
        });
    }
    window.CrmChoiceSearch = {init: init,restore:function (select,code) { return remoteStates.has(select) ? remoteStates.get(select).restore(code) : Promise.resolve(false); }};
    init(document);
})();
