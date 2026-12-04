(function () {
    'use strict';
    var namespace = 'cocampus:', legacyNamespace = 'best-crm:';
    var prefix = namespace + 'recovery:', legacyPrefix = legacyNamespace + 'recovery:';
    var receipts = document.getElementById('draft-recovery-receipts');
    if (receipts) {
        try {
            JSON.parse(receipts.textContent).forEach(function (key) {
                if (typeof key !== 'string' || (!key.startsWith(prefix) && !key.startsWith(legacyPrefix))) { return; }
                var suffix = key.slice(key.indexOf(':') + 1);
                localStorage.removeItem(namespace + suffix);
                localStorage.removeItem(legacyNamespace + suffix);
            });
        } catch (_) {}
    }
    document.querySelectorAll('form[data-draft-key]').forEach(function (form) {
        var key = form.dataset.draftKey, version = form.dataset.draftVersion;
        var slot = namespace + 'recovery-slot:' + form.dataset.draftSlot;
        var legacySlot = legacyNamespace + 'recovery-slot:' + form.dataset.draftSlot;
        var legacyKey = legacyPrefix + key.slice(prefix.length), sourceKey = key, earlierSession = false;
        var writer = window.crypto.randomUUID(), timer, blocked = false, saved = false, recovery = null, raw = '', restoringChoices = 0;
        var box = document.createElement('div'); box.className = 'draft-recovery';
        var status = document.createElement('p'); status.className = 'muted'; status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
        box.appendChild(status); form.prepend(box);
        var controls = Array.from(form.elements).filter(function (control) {
            return control.name && ['INPUT', 'TEXTAREA', 'SELECT'].includes(control.tagName) && (!control.disabled || control.dataset?.branchDisabled === 'true')
                && !['hidden', 'submit', 'button', 'reset', 'file', 'password'].includes(control.type);
        });
        function button(text, callback) { var node = document.createElement('button'); node.type = 'button'; node.className = 'btn'; node.textContent = text; node.addEventListener('click', callback); box.appendChild(node); return node; }
        function snapshot() {
            var entries = [], radios = new Map();
            controls.forEach(function (control) {
                var entry = {name: control.name, type: control.type, value: control.value, checked: !!control.checked, label: control.labels?.[0]?.textContent?.trim() || control.name};
                if (control.type === 'radio') {
                    if (!radios.has(control.name)) { var group = Object.assign({}, entry, {value: '', checked: false}); radios.set(control.name, group); entries.push(group); }
                    if (control.checked) { Object.assign(radios.get(control.name), entry); }
                } else { entries.push(entry); }
            });
            return {version: version, writer: writer, savedAt: Date.now(), step: Number(form.dataset.currentStep || 0), entries: entries};
        }
        function message() { status.textContent = saved ? (navigator.onLine === false ? 'Offline — draft saved on this browser.' : 'Draft saved on this browser.') : 'Answers will save automatically on this browser.'; }
        function persist() {
            if (restoringChoices) { return; }
            if (blocked) { return; }
            clearTimeout(timer);
            try { localStorage.setItem(key, JSON.stringify(snapshot())); localStorage.setItem(slot, key); saved = true; message(); }
            catch (_) { status.textContent = 'Automatic browser saving is unavailable. Keep this tab open and use Save draft where available.'; }
        }
        function schedule() { if (blocked || restoringChoices) { return; } clearTimeout(timer); status.textContent = 'Saving draft on this browser…'; timer = setTimeout(persist, 250); }
        function restore(data) {
            var pending = [];
            controls.forEach(function (control) {
                var entry = data.entries.find(function (item) { return item.name === control.name && item.type === control.type && (control.type !== 'checkbox' || item.value === control.value); });
                if (!entry) { return; }
                if (['radio', 'checkbox'].includes(control.type)) { control.checked = entry.checked === true && entry.value === control.value; }
                else if (control.tagName !== 'SELECT' || Array.from(control.options).some(function (option) { return option.value === entry.value; })) { control.value = entry.value; }
                if (control.tagName === 'SELECT' && control.dataset?.remoteChoices === '1' && entry.value && !Array.from(control.options).some(function (option) { return option.value === entry.value; }) && window.CrmChoiceSearch?.restore) {
                    pending.push(window.CrmChoiceSearch.restore(control,entry.value).catch(function () { return false; }));
                }
                control.dispatchEvent(new Event('change', {bubbles: true}));
            });
            function restoreStep() { window.CrmFormSteps?.restore(form, Number.isInteger(data.step) && data.step >= 0 ? data.step : 0); }
            if (!pending.length) { restoreStep(); return; }
            restoringChoices += pending.length;
            Promise.all(pending).then(function (results) {
                restoringChoices -= pending.length;
                restoreStep();
                if (results.some(function (result) { return !result; })) {
                    blocked = true; downloadButton.hidden = false; restoreButton.hidden = false;
                    status.textContent = 'Some saved choices could not be restored. Earlier answers are kept in Download saved answers.';
                } else if (!blocked) { persist(); }
            });
        }
        function valid(data) { return data && typeof data.version === 'string' && Array.isArray(data.entries) && data.entries.length <= 200 && data.entries.every(function (entry) { return entry && typeof entry.name === 'string' && typeof entry.type === 'string' && typeof entry.value === 'string' && entry.name.length <= 200 && entry.value.length <= 4000; }); }
        function download() {
            var url = URL.createObjectURL(new Blob([raw], {type: 'application/json'}));
            var link = document.createElement('a'); link.href = url; link.download = 'saved-form-draft.json'; link.click(); setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
        }
        var downloadButton = button('Download saved answers', download); downloadButton.hidden = true;
        var restoreButton = button('Restore matching answers', function () {
            if (!valid(recovery)) { return; }
            try { localStorage.setItem(key + ':previous', raw); } catch (_) { status.textContent = 'Download the earlier draft before replacing it; browser storage is unavailable.'; return; }
            restore(recovery); blocked = false; restoreButton.hidden = true; persist(); status.textContent = 'Matching answers restored. The earlier draft is kept in Download saved answers.';
        }); restoreButton.hidden = true;
        var discardButton = button('Discard saved draft', function () {
            clearTimeout(timer); timer = null;
            try {
                [key, legacyKey, sourceKey, key + ':previous', legacyKey + ':previous', slot, legacySlot].forEach(function (item) { localStorage.removeItem(item); });
            } catch (_) { status.textContent = 'The saved browser draft could not be removed.'; return; }
            blocked = false; saved = false; recovery = null; raw = ''; restoreButton.hidden = true; downloadButton.hidden = true;
            status.textContent = 'Saved recovery copy discarded. Current answers remain in the form.';
        });
        try {
            raw = localStorage.getItem(key) || '';
            if (!raw) {
                // Once the new slot exists, it takes precedence even after a save receipt clears its draft.
                var priorKey = localStorage.getItem(slot) || localStorage.getItem(legacySlot) || legacyKey;
                if (priorKey !== key && (priorKey.startsWith(prefix) || priorKey.startsWith(legacyPrefix))) {
                    raw = localStorage.getItem(priorKey) || '';
                    sourceKey = priorKey;
                    earlierSession = !!raw && priorKey !== legacyKey;
                }
            }
            if (raw) {
                try { recovery = JSON.parse(raw); } catch (_) {}
                if (!valid(recovery) || recovery.version !== version || earlierSession) {
                    blocked = true; status.textContent = earlierSession ? 'An earlier demo session has a saved draft. Restore matching answers or download it to recover your work.' : 'The form or saved record changed. Your earlier draft is kept; restore matching answers or download it before continuing.';
                    restoreButton.hidden = !valid(recovery); downloadButton.hidden = false;
                } else if (form.dataset.draftPost !== 'true') {
                    restore(recovery); saved = true; status.textContent = 'Draft restored from this browser.';
                }
            }
            if (!raw) { message(); }
            var earlier = localStorage.getItem(key + ':previous') || localStorage.getItem(legacyKey + ':previous');
            if (earlier && !blocked) { raw = earlier; downloadButton.hidden = false; }
        } catch (_) { status.textContent = 'Automatic browser saving is unavailable. Keep this tab open and use Save draft where available.'; }
        form.addEventListener('input', schedule); form.addEventListener('change', schedule);
        form.addEventListener('click', function (event) { if (!box.contains(event.target)) { schedule(); } });
        form.addEventListener('submit', function (event) { if (!event.defaultPrevented) { persist(); } });
        window.addEventListener('pagehide', function () { if (saved || timer) { persist(); } });
        window.addEventListener('online', function () { if (!blocked) { message(); } });
        window.addEventListener('offline', function () { if (!blocked) { persist(); } });
        window.addEventListener('storage', function (event) {
            if (event.key !== key && event.key !== sourceKey) { return; }
            if (!event.newValue) { blocked = true; clearTimeout(timer); raw = JSON.stringify(snapshot()); downloadButton.hidden = false; status.textContent = 'Another tab saved or discarded this draft. Download your current answers or reload before continuing.'; return; }
            try {
                var other = JSON.parse(event.newValue);
                if (other.writer !== writer) { blocked = true; clearTimeout(timer); status.textContent = 'Another tab updated this draft. Reload to review its answers before continuing.'; }
            } catch (_) {}
        });
        if (form.dataset.draftPost === 'true' && !blocked) { persist(); }
    });
})();
