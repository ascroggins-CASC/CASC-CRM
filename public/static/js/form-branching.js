(function () {
    'use strict';
    var states = new WeakMap();
    function visibility(fields, answers) {
        var visible = {}, previous = {}, sectionVisible = true;
        fields.forEach(function (field) {
            var rule = field.showWhen, matches = true;
            if (rule) {
                var source = previous[rule.field], raw = answers[rule.field];
                var value = typeof raw === 'string' ? raw.trim() : '';
                if (source && source.type === 'checkbox' && value === '') value = '0';
                var valid = source && (source.type === 'checkbox' ? ['1','0'] : source.options).includes(value);
                matches = !!visible[rule.field] && !!valid && (rule.operator === 'equals' ? value === rule.value : value !== rule.value);
            }
            if (field.type === 'step') { sectionVisible = true; visible[field.id] = true; }
            else if (field.type === 'section') { sectionVisible = matches; visible[field.id] = matches; }
            else visible[field.id] = sectionVisible && matches;
            previous[field.id] = field;
        });
        return visible;
    }
    function init(form) {
        var nodes = Array.from(form.querySelectorAll('[data-branch-field]'));
        var existing = states.get(form);
        if (existing && existing.first === nodes[0]) { existing.update(); return; }
        if (existing) existing.destroy();
        if (!nodes.length) return;
        var controller = new AbortController(), originallyDisabled = new WeakMap();
        var fields = nodes.map(function (node) {
            return {id:node.dataset.branchField, type:node.dataset.branchType, required:node.dataset.branchRequired === '1',
                options:JSON.parse(node.dataset.branchOptions || '[]'), showWhen:JSON.parse(node.dataset.branchRule || 'null')};
        });
        nodes.forEach(function (node) { node.querySelectorAll('input, select, textarea').forEach(function (control) { originallyDisabled.set(control, control.disabled); }); });
        function update() {
            var answers = {};
            nodes.forEach(function (node, index) {
                var controls = Array.from(node.querySelectorAll('input, select, textarea'));
                controls = controls.filter(function (control) { return !control.dataset?.choiceSearch; });
                if (node.dataset.branchDynamic === '1') {
                    var select = controls.find(function (control) { return control.tagName === 'SELECT'; });
                    if (select) { fields[index].options = Array.from(select.options).map(function (option) { return option.value; }).filter(Boolean); }
                }
                if (fields[index].type === 'radio') answers[fields[index].id] = controls.find(function (control) { return control.checked; })?.value || '';
                else if (fields[index].type === 'checkbox') answers[fields[index].id] = controls[0]?.checked ? '1' : '';
                else answers[fields[index].id] = controls[0]?.value || '';
            });
            var shown = visibility(fields, answers);
            nodes.forEach(function (node, index) {
                var active = shown[fields[index].id];
                node.hidden = !active; node.dataset.branchHidden = active ? 'false' : 'true';
                node.querySelectorAll('input, select, textarea').forEach(function (control) {
                    var wasDisabled = originallyDisabled.get(control);
                    control.disabled = wasDisabled || !active;
                    control.required = fields[index].required && active && !control.dataset?.choiceSearch;
                    if (!active && !wasDisabled) control.dataset.branchDisabled = 'true';
                    else delete control.dataset.branchDisabled;
                });
            });
            form.dispatchEvent(new Event('crm-branch-change'));
        }
        form.addEventListener('input', update, {signal:controller.signal});
        form.addEventListener('change', update, {signal:controller.signal});
        form.addEventListener('reset', function () { setTimeout(update, 0); }, {signal:controller.signal});
        states.set(form, {first:nodes[0], update:update, destroy:function () { controller.abort(); }});
        update();
    }
    window.CrmFormBranching = {init:init, visibility:visibility};
    document.querySelectorAll('form[data-staged-form]').forEach(init);
})();
