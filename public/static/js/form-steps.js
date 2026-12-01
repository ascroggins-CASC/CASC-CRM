(function () {
    'use strict';
    var states = new WeakMap();
    function init(form) {
        var previewNavigation = form.dataset.previewNavigation === 'true';
        var content = form.querySelector('[data-step-content]');
        var actions = form.querySelector('[data-step-actions]');
        if (states.has(form)) {
            if (states.get(form).content === content) { return; }
            states.get(form).destroy(); states.delete(form);
        }
        window.CrmFormBranching?.init(form);
        if (!content || !actions || !content.querySelector('[data-step-title]')) { return; }
        var controller = new AbortController();
        var originalNoValidate = form.noValidate;
        form.noValidate = true; // Validate the visible step first, then all steps before final submission.
        var panels = [], titles = [], current = 0, furthest = 0;
        function panel(title) {
            var section = document.createElement('section'); section.className = 'form-step';
            section.dataset.stepPanel = String(panels.length);
            titles.push(title); panels.push(section); return section;
        }
        var active = panel(form.dataset.firstStep || 'Your details');
        var heading = document.createElement('h2'); heading.textContent = titles[0]; heading.tabIndex = -1; active.appendChild(heading);
        Array.from(content.children).forEach(function (node) {
            if (node.hasAttribute('data-step-title')) { active = panel(node.dataset.stepTitle); }
            active.appendChild(node);
        });
        content.replaceChildren.apply(content, panels);
        var progress = document.createElement('nav'); progress.className = 'form-step-progress'; progress.setAttribute('aria-label', 'Form progress');
        var status = document.createElement('p'); status.className = 'muted small'; status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
        var list = document.createElement('ol');
        var stepButtons = [];
        titles.forEach(function (title, index) {
            var item = document.createElement('li'); var button = document.createElement('button'); button.type = 'button'; button.className = 'form-step-button';
            var number = document.createElement('span'); number.className = 'form-step-number'; number.textContent = String(index + 1);
            var text = document.createElement('span'); text.textContent = title; button.append(number, text); item.appendChild(button); list.appendChild(item); stepButtons.push(button);
            button.addEventListener('click', function () {
                if (button.disabled || index === current) { return; }
                if (index > current) {
                    for (var position = 0; position < index; position++) {
                        var control = invalid(panels[position]);
                        if (control) { furthest = position; show(position, true); control.reportValidity(); return; }
                    }
                }
                show(index, true);
            }, {signal: controller.signal});
        });
        progress.append(status, list); content.before(progress);
        var back = document.createElement('button'); back.type = 'button'; back.className = 'btn'; back.textContent = 'Back';
        var next = document.createElement('button'); next.type = 'button'; next.className = 'btn btn-primary'; next.textContent = 'Next';
        actions.prepend(back, next);
        var submitButtons = Array.from(actions.querySelectorAll('[data-step-submit]'));
        function eligible() {
            var available = panels.map(function (_, index) { return index; }).filter(function (index) {
                return Array.from(panels[index].querySelectorAll('input, select, textarea')).some(function (control) { return !control.disabled; });
            });
            return available.length ? available : [0];
        }
        function lastStep() { return eligible().slice(-1)[0]; }
        function show(index, focus) {
            var available = eligible();
            if (!available.includes(index)) index = available.filter(function (position) { return position < index; }).slice(-1)[0] ?? available[0];
            current = index;
            furthest = Math.max(furthest, current);
            form.dataset.currentStep = String(current);
            panels.forEach(function (section, position) { section.hidden = position !== current; });
            Array.from(list.children).forEach(function (item, position) {
                item.hidden = !available.includes(position);
                if (position === current) { item.setAttribute('aria-current', 'step'); } else { item.removeAttribute('aria-current'); }
                stepButtons[position].disabled = !available.includes(position) || (!previewNavigation && position > furthest);
                stepButtons[position].children[0].textContent = String(available.indexOf(position) + 1);
                if (position === current) { stepButtons[position].setAttribute('aria-current', 'step'); } else { stepButtons[position].removeAttribute('aria-current'); }
            });
            status.textContent = 'Step ' + (available.indexOf(current) + 1) + ' of ' + available.length + ' - ' + titles[current];
            back.hidden = current === available[0]; next.hidden = current === available[available.length - 1];
            submitButtons.forEach(function (button) { button.hidden = current !== available[available.length - 1]; });
            if (focus) { panels[current].querySelector('h2').focus(); }
        }
        function invalid(section) {
            if (previewNavigation) { return null; }
            return Array.from(section.querySelectorAll('input, select, textarea')).find(function (control) { return !control.disabled && !control.checkValidity(); });
        }
        function advance() {
            var control = invalid(panels[current]);
            if (control) { control.reportValidity(); return; }
            var target = eligible().find(function (index) { return index > current; });
            if (target !== undefined) { furthest = Math.max(furthest, target); show(target, true); }
        }
        back.addEventListener('click', function () { show(eligible().filter(function (index) { return index < current; }).slice(-1)[0] ?? current, true); }, {signal: controller.signal});
        next.addEventListener('click', advance, {signal: controller.signal});
        function revalidateProgress() {
            for (var index = 0; index < furthest; index++) {
                if (invalid(panels[index])) { furthest = index; show(Math.min(current, index), false); break; }
            }
            show(current, false);
        }
        form.addEventListener('input', revalidateProgress, {signal: controller.signal});
        form.addEventListener('crm-branch-change', revalidateProgress, {signal: controller.signal});
        form.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && event.target.dataset?.choiceSearch) { event.preventDefault(); return; }
            if (event.key !== 'Enter' || event.isComposing || event.target.tagName !== 'INPUT'
                || ['submit', 'button', 'checkbox', 'radio', 'file', 'color', 'range'].includes(event.target.type)) { return; }
            event.preventDefault();
            if (current < lastStep()) { advance(); }
            else { form.requestSubmit(submitButtons[0]); }
        }, {signal: controller.signal});
        form.addEventListener('submit', function (event) {
            if (event.submitter?.hasAttribute('data-step-draft')) { return; }
            // Enter advances through the form. Only the final step submits.
            if (current < lastStep()) { event.preventDefault(); advance(); return; }
            for (var index = 0; index < panels.length; index++) {
                var control = invalid(panels[index]);
                if (control) { event.preventDefault(); furthest = index; show(index, true); control.reportValidity(); return; }
            }
        }, {capture: true, signal: controller.signal});
        show(0, false);
        states.set(form, {content: content, restore: function (target) {
            var reachable = 0;
            for (var index = 0; index < Math.min(target, panels.length - 1); index++) { if (invalid(panels[index])) { break; } reachable = index + 1; }
            furthest = reachable; show(reachable, false);
        }, destroy: function () { controller.abort(); form.noValidate = originalNoValidate; progress.remove(); back.remove(); next.remove(); }});
    }
    window.CrmFormSteps = {init: init, restore: function (form, step) { if (states.has(form)) { states.get(form).restore(step); } }};
    document.querySelectorAll('form[data-staged-form]').forEach(init);
})();
