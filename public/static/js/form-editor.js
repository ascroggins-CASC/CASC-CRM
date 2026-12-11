(function () {
    'use strict';
    var root = document.getElementById('form-editor');
    if (!root) { return; }
    var schema = JSON.parse(document.getElementById('application-schema').textContent);
    var maxFields = Number(root.dataset.maxFields) || 200;
    var fixedFields = root.dataset.fixedFields === 'true';
    var libraryEditor = root.dataset.libraryEditor === 'true';
    schema.firstStep = schema.firstStep || 'Your details';
    var coreFields = JSON.parse(document.getElementById('form-core-fields').textContent);
    var coreFieldsById = new Map(coreFields.head.concat(coreFields.tail).map(function(field){return [field.id,field];}));
    var coreTextInputs = Array.from(root.querySelectorAll('[data-core-text]'));
    var coreIncludeInputs = Array.from(root.querySelectorAll('[data-core-include]'));
    var recordLabel = root.dataset.recordLabel || 'applications';
    var lists = JSON.parse(document.getElementById('validation-list-catalog').textContent);
    var groupCatalogNode=document.getElementById('field-group-catalog');
    var groupCatalog=groupCatalogNode?JSON.parse(groupCatalogNode.textContent):{};
    var addressLabelsNode=document.getElementById('address-group-labels');
    var addressLabels=addressLabelsNode?JSON.parse(addressLabelsNode.textContent):{};
    var groupBindingsNode=document.getElementById('field-group-bindings');
    var groupBindings=groupBindingsNode?JSON.parse(groupBindingsNode.textContent):{};
    var groupDialog=document.getElementById('field-group-dialog');
    var savedFieldIds=new Set(schema.fields.map(function(field){return field.id;}));
    var addressButton=document.getElementById('add-address');
    var activeGroupKey='',groupAnchor=null,groupReturnFocus=null,groupMode='group';
    function choices(field) {
        var items = field.listId ? (field.optionDetails || []).slice() : (field.options || []).map(function (option) { return {code: option, label: option, description: ''}; });
        if (!field.listId && field.type === 'radio' && field.branching) { return items; }
        var terms = field.choiceOrder === 'startOn' || field.listId === 'terms';
        var countries = field.listResource === 'countries' || (field.listName || '').toLowerCase() === 'countries';
        function unitedStates(choice) { return ['US','USA'].includes(choice.code.trim().toUpperCase()) || /^United States(?: of America)?$/i.test(choice.label.trim()); }
        return items.sort(function (a, b) {
            if (countries) { var priority = Number(unitedStates(b)) - Number(unitedStates(a)); if (priority) { return priority; } }
            if (field.choiceOrder === 'code' && !countries) { return a.code.localeCompare(b.code, undefined, {numeric: true}); }
            if (terms) {
                if (!a.startOn && !b.startOn) { return 0; }
                var dateOrder = (a.startOn || '9999-99-99').localeCompare(b.startOn || '9999-99-99');
                if (dateOrder) { return dateOrder; }
            }
            return a.label.localeCompare(b.label, undefined, {sensitivity: 'base', numeric: true}) || a.code.localeCompare(b.code);
        });
    }
    function bindList(field, id) {
        var list = lists.find(function (item) { return item.id === id; });
        if (!list) {
            field.options = choices(field).map(function (choice) { return choice.label; });
            ['listId', 'listRevision', 'listName', 'listDescription', 'listResource', 'optionDetails', 'choiceOrder', 'excludedChoices'].forEach(function (key) { delete field[key]; }); return;
        }
        if(field.listId!==id)delete field.excludedChoices;
        field.listId = id; field.listRevision = list.revision; field.listName = list.name; field.listDescription = list.description;
        field.listResource = list.resource || '';
        field.choiceOrder = list.resource === 'academic-periods' || list.id === 'terms' ? 'startOn' : (field.choiceOrder === 'code' ? 'code' : 'label');
        field.optionDetails = JSON.parse(JSON.stringify(list.items.filter(function (item) { return item.active && !(field.excludedChoices||[]).includes(item.code); })));
        field.options = field.optionDetails.map(function (choice) { return choice.code; });
    }
    function bindAllLists() { schema.fields.forEach(function (field) { if (field.listId) { bindList(field, field.listId); } }); }
    bindAllLists();
    var listLoads = new Map();
    async function ensureLists(ids) {
        var wanted = Array.from(new Set(ids)).map(function (id) { return lists.find(function (list) { return list.id === id; }); }).filter(function (list) { return list?.deferred; });
        if (!wanted.length) { return; }
        var key = wanted.map(function (list) { return list.id; }).sort().join('|');
        if (listLoads.has(key)) { return listLoads.get(key); }
        var request = (async function () {
            var data = new FormData(); data.set('action', 'editor-list-choices'); data.set('csrf', root.dataset.csrf);
            data.set('lists', JSON.stringify(wanted.map(function (list) { return {id:list.id,revision:list.revision}; })));
            var response = await fetch(root.dataset.saveUrl, {method:'POST',body:data,credentials:'same-origin'});
            var result; try { result = await response.json(); } catch (_) { throw new Error('List choices could not be loaded. Reload and try again.'); }
            if (!response.ok || !Array.isArray(result.lists)) { throw new Error(result.error || 'List choices could not be loaded.'); }
            wanted.forEach(function (requested) { if (!result.lists.some(function (list) { return list.id === requested.id && list.revision === requested.revision && !list.deferred; })) { throw new Error('A list changed while choices were loading. Reload the editor.'); } });
            result.lists.forEach(function (list) { lists[lists.findIndex(function (old) { return old.id === list.id; })] = list; });
            bindAllLists();
        })();
        listLoads.set(key, request);
        try { await request; } finally { listLoads.delete(key); }
    }
    var selected = schema.fields.length ? schema.fields[0].id : null;
    var dirty = false, changes = 0, saving = false;
    function editorState() {
        // Source-owned school choices belong to the catalog, not to every keystroke's undo copy.
        return JSON.stringify(schema, function (key, value) {
            if (key === 'optionDetails') { return undefined; }
            if (key === 'options' && this.listId) { return []; }
            return value;
        });
    }
    var history = [], lastState = editorState();
    var undoButton = document.getElementById('undo-form');
    var canvas = document.getElementById('builder-fields');
    var settings = document.getElementById('field-settings');
    var inlineEditor = root.dataset.inlineEditor === 'true';
    var state = document.getElementById('form-save-state');
    var nameInput = document.getElementById('form-name');
    var descriptionInput = document.getElementById('form-description');
    var firstStepInput = document.getElementById('first-step-title');
    var saveButton = document.getElementById('save-form');
    var previewDialog = document.getElementById('form-preview');
    var types = {text: 'Short text', textarea: 'Long text', email: 'Email', tel: 'Phone', date: 'Date', number: 'Number', select: 'Dropdown', radio: 'Single choice', checkbox: 'Checkbox', section: 'Section heading', step: 'New step'};
    if (fixedFields) { types.password = 'Password'; }
    if (libraryEditor) { delete types.step; }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }
    function glyph(name) {
        var paths = {plus:'M12 5v14M5 12h14', expandWidth: 'M3 12h18M7 8l-4 4 4 4M17 8l4 4-4 4', shrinkWidth: 'M2 12h7m6 0h7M5 8l4 4-4 4M19 8l-4 4 4 4', up: 'm6 14 6-6 6 6', down: 'm6 10 6 6 6-6', copy: 'M8 8h12v12H8zM16 8V4H4v12h4', remove: 'M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7M14 10v7'};
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        [['viewBox', '0 0 24 24'], ['width', '16'], ['height', '16'], ['fill', 'none'], ['stroke', 'currentColor'], ['stroke-width', '1.7'], ['stroke-linecap', 'round'], ['stroke-linejoin', 'round'], ['aria-hidden', 'true']].forEach(function (pair) { svg.setAttribute(pair[0], pair[1]); });
        var path = document.createElementNS(svg.namespaceURI, 'path'); path.setAttribute('d', paths[name]); svg.appendChild(path);
        return svg;
    }
    function announce(message) { document.getElementById('demo-feedback').textContent = message; }
    var choiceCustomizer=window.CrmChoiceCustomizer?.create({url:root.dataset.saveUrl,csrf:root.dataset.csrf,
        returnFocus:function(){document.getElementById('customize-field-choices')?.focus();},
        apply:function(fieldId,listId,excluded){
            var field=schema.fields.find(function(item){return item.id===fieldId;});
            if(!field||field.listId!==listId)return 'The question changed. Close this window and open Customize choices again.';
            var dependent=schema.fields.find(function(item){return item.showWhen?.field===fieldId && excluded.includes(item.showWhen.value);});
            if(dependent)return 'A hidden choice controls the follow-up question "'+dependent.label+'". Update that question\'s branching rule first.';
            if(JSON.stringify((field.excludedChoices||[]).slice().sort())!==JSON.stringify(excluded)){
                if(excluded.length)field.excludedChoices=excluded;else delete field.excludedChoices;
                bindList(field,listId);markChanged();renderCanvas();renderSettings();announce('Choices updated for this question. Save the form to keep your changes.');
            }
            return '';
        }
    });
    function markChanged() {
        history.push(lastState); if (history.length > 40) { history.shift(); }
        lastState = editorState(); undoButton.disabled = false;
        dirty = true; changes++;
        state.textContent = 'Unsaved changes';
        root.classList.add('has-changes');
    }
    function coreWording(field) {
        var text=schema.coreFieldText?.[field.id];
        return {...field,label:text?.label?.trim() || field.label,help:text?.help?.trim() || field.help};
    }
    function updateCoreCard(field) {
        document.getElementById('core-label-'+field.id).textContent=field.label;
        var help=document.getElementById('core-help-'+field.id);
        help.textContent=field.help;help.hidden=!field.help;
    }
    function coreIncluded(field) {
        return field.required || !schema.hiddenCoreFields?.includes(field.id);
    }
    function syncCoreVisibility() {
        coreIncludeInputs.forEach(function(input){
            var id=input.dataset.coreInclude;
            input.checked=coreIncluded(coreFieldsById.get(id));
            document.getElementById('core-card-'+id).dataset.excluded=String(!input.checked);
            document.getElementById('core-profile-'+id).hidden=input.checked;
        });
    }
    function syncCoreText() {
        coreTextInputs.forEach(function(input){
            var field=coreWording(coreFieldsById.get(input.dataset.coreField));
            input.value=field[input.dataset.coreText];
            if(input.dataset.coreText==='label')updateCoreCard(field);
        });
        syncCoreVisibility();
    }
    coreTextInputs.forEach(function(input){
        input.addEventListener('input',function(){
            var id=input.dataset.coreField;
            (schema.coreFieldText??={})[id]??={};
            schema.coreFieldText[id][input.dataset.coreText]=input.value;
            updateCoreCard(coreWording(coreFieldsById.get(id)));
            markChanged();
        });
    });
    coreIncludeInputs.forEach(function(input){
        input.addEventListener('change',function(){
            var hidden=new Set(schema.hiddenCoreFields);
            if(input.checked)hidden.delete(input.dataset.coreInclude);
            else hidden.add(input.dataset.coreInclude);
            schema.hiddenCoreFields=Array.from(hidden);
            syncCoreVisibility();markChanged();
        });
    });
    var coreIdentityFields = document.getElementById('core-identity-fields');
    if (coreIdentityFields) {
        var openCoreWording = document.getElementById('open-core-wording');
        var closeCoreWording = document.getElementById('close-core-wording');
        var coreViews = coreIdentityFields.querySelectorAll('[data-core-view]');
        var coreEditors = coreIdentityFields.querySelectorAll('[data-core-edit]');
        function setCoreEditing(editing) {
            coreViews.forEach(function (view) { view.hidden = editing; });
            coreEditors.forEach(function (editor) { editor.hidden = !editing; });
            openCoreWording.setAttribute('aria-expanded', String(editing));
            openCoreWording.hidden = editing;
            closeCoreWording.hidden = !editing;
            (editing ? coreTextInputs[0] : openCoreWording).focus();
        }
        openCoreWording.addEventListener('click', function () { setCoreEditing(true); });
        closeCoreWording.addEventListener('click', function () { setCoreEditing(false); });
    }
    undoButton.addEventListener('click', function () {
        if (!history.length) { return; }
        var revision = schema.revision;
        schema = JSON.parse(history.pop()); schema.revision = revision;
        schema.fields.forEach(function (field) { if (field.listId) { bindList(field, field.listId); } });
        lastState = editorState();
        if (!schema.fields.some(function (field) { return field.id === selected; })) { selected = schema.fields[0]?.id || null; }
        dirty = true; changes++; root.classList.add('has-changes'); state.textContent = 'Unsaved changes'; undoButton.disabled = history.length === 0;
        nameInput.value = schema.name; descriptionInput.value = schema.description; firstStepInput.value = schema.firstStep || 'Your details'; renderCanvas(); renderSettings(); announce('Last form change undone.');
        syncCoreText();
    });
    function fieldId() {
        var values = new Uint32Array(3); window.crypto.getRandomValues(values);
        return 'field_' + Array.from(values).map(function (n) { return n.toString(16); }).join('_');
    }
    function choose(id, focus) {
        selected = id; renderCanvas(); renderSettings();
        if (focus) { settings.querySelector('input, textarea')?.focus(); }
    }
    function tool(action, label, disabled, callback) {
        var button = el('button', 'builder-tool'); button.type = 'button'; button.title = label; button.setAttribute('aria-label', label); button.disabled = disabled; button.appendChild(glyph(action)); button.addEventListener('click', callback); return button;
    }
    function branchChildren(field) { return schema.fields.filter(function (child) { return child.showWhen?.field === field.id; }); }
    function branchAnswers(field) {
        if (field.type === 'checkbox') { return [{code:'1',label:'Yes / checked'},{code:'0',label:'No / unchecked'}]; }
        if (field.listId) { return choices(field); }
        return (field.options || []).map(function (option) { return {code: option, label: option}; });
    }
    function isAffirmativeAnswer(label) { return /^yes(?: \/ checked)?$/i.test(label.trim()); }
    function branchRanges() {
        var ranges = schema.fields.map(function (_, index) { return {start: index, end: index, count: 1}; });
        var byId = new Map(schema.fields.map(function (field, index) { return [field.id, ranges[index]]; }));
        for (var index = ranges.length - 1; index >= 0; index--) {
            var field = schema.fields[index];
            var parent = byId.get(field.showWhen?.field || (fixedFields ? field.attachedTo : null));
            if (parent) {
                parent.end = Math.max(parent.end, ranges[index].end);
                parent.count += ranges[index].count;
            }
        }
        return ranges;
    }
    function addQuestion(type, index, rule) {
        if (schema.fields.length >= maxFields) { return; }
        var field = {id: fieldId(), type: type, label: types[type], help: '', required: false,
            options: ['select', 'radio'].includes(type) ? ['Option 1', 'Option 2'] : []};
        if (type === 'step') {
            var stepCount = schema.fields.filter(function (item) { return item.type === 'step'; }).length;
            if (stepCount >= 9) { return; }
            field.label = 'Step ' + (stepCount + 2);
        }
        if (rule) { field.showWhen = Object.assign({}, rule); }
        schema.fields.splice(index, 0, field);
        markChanged(); choose(field.id, true); announce(types[type] + ' added. Edit the question in its card.');
    }
    function afterSelectedBlock() {
        var index = schema.fields.findIndex(function (field) { return field.id === selected; });
        if (index < 0) { return schema.fields.length; }
        var parentId = schema.fields[index].showWhen?.field;
        while (parentId) {
            var parent = schema.fields.findIndex(function (field) { return field.id === parentId; });
            if (parent < 0 || parent >= index) { break; }
            index = parent; parentId = schema.fields[index].showWhen?.field;
        }
        var end = branchRanges()[index].end;
        var groups = window.CrmFieldGroups?.groups(schema, addressLabels, groupCatalog);
        var group = groups?.get(schema.fields[index].id);
        return (group ? Math.max(end, groupEdge(index, 1, group, groups)) : end) + 1;
    }
    function isColumnQuestion(field, range) {
        return field?.width === 'half' && !(fixedFields && field.attachedTo) && !field.branching && range.end === range.start && !['section', 'step'].includes(field.type);
    }
    function pairedColumnIds(groups, ranges) {
        var paired = new Set(), pending = null, previousGroup = null, previousAddress = null;
        schema.fields.forEach(function (field, index) {
            var group = field.showWhen ? JSON.stringify(field.showWhen) : '';
            var address=groups.get(field.id);
            var half = isColumnQuestion(field, ranges[index]);
            if (group !== previousGroup || address !== previousAddress || field.startRow || !half) { pending = null; }
            previousGroup = group;previousAddress=address;
            if (!half) { return; }
            if (pending !== null) {
                paired.add(pending);
                paired.add(field.id);
                pending = null;
            } else { pending = field.id; }
        });
        return paired;
    }
    function answerGroupComposers(field) {
        var children = branchChildren(field), allAnswers = branchAnswers(field);
        var used = new Set(children.filter(function (child) { return child.showWhen.operator === 'equals'; }).map(function (child) { return child.showWhen.value; }));
        if (!children.length && field.branching) {
            var first = allAnswers[0];
            if (first) { used.add(first.code); }
        }
        var remaining = allAnswers.filter(function (answer) { return !used.has(answer.code); });
        var deferred = field.listId && lists.find(function (list) { return list.id === field.listId; })?.deferred;
        if (!deferred && !remaining.length) { return []; }
        var box = el('section', 'builder-followup-settings builder-answer-composer'); box.dataset.branchParent = field.id;
        box.appendChild(el('p', 'builder-branch-context', field.label));
        if (deferred) {
            var loadAnswers = el('button', 'btn', 'Load answer choices'); loadAnswers.type = 'button';
            loadAnswers.addEventListener('click', async function () { loadAnswers.disabled = true; try { await ensureLists([field.listId]); renderCanvas(); renderSettings(); } catch (error) { announce(error.message); loadAnswers.disabled = false; } });
            box.appendChild(loadAnswers); return [box];
        }
        return remaining.map(function (answer, index) {
        var answerBox = index === 0 ? box : el('section', 'builder-followup-settings builder-answer-composer');
        if (index !== 0) { answerBox.dataset.branchParent = field.id; answerBox.appendChild(el('p', 'builder-branch-context', field.label)); }
        answerBox.dataset.branchAnswer = answer.code;
        if (isAffirmativeAnswer(answer.label)) { answerBox.classList.add('builder-branch-affirmative'); }
        answerBox.appendChild(el('h3', 'builder-branch-title', 'If answer is ' + answer.label));
        answerBox.setAttribute('aria-label', 'If answer is ' + answer.label + ' for ' + field.label);
        var add = el('button', 'btn', '+ Add follow-up question'); add.type = 'button';
        add.id = field.id === selected && index === 0 ? 'add-branch-question' : 'add-branch-question-' + field.id + '-' + index;
        add.disabled = schema.fields.length >= maxFields;
        add.addEventListener('click', function () {
            if (schema.fields.length >= maxFields) { return; }
            var last = children[children.length - 1] || field;
            var child = {id:fieldId(),type:'text',label:'New question',help:'',required:false,options:[],showWhen:{field:field.id,operator:'equals',value:answer.code}};
            schema.fields.splice(branchRanges()[schema.fields.indexOf(last)].end + 1, 0, child); markChanged(); choose(child.id, true); announce('Answer group added. Edit its follow-up question.');
        });
        answerBox.appendChild(add); return answerBox;
        });

    }
    function groupEdge(index, direction, group, groups) {
        var rule = JSON.stringify(schema.fields[index].showWhen);
        for (var next = index + direction; groups.get(schema.fields[next]?.id) === group && JSON.stringify(schema.fields[next].showWhen) === rule; next += direction) {
            index = next;
        }
        return index;
    }
    function questionMove(index, direction, ranges, groups, groupEnd) {
        var fields = schema.fields;
        var field = fields[index];
        if (fixedFields && (field.type === 'section' || field.attachedTo)) { return null; }
        var source = groupEnd === undefined ? ranges[index] : {start: index, end: groupEnd, count: groupEnd - index + 1};
        if (source.end - source.start + 1 !== source.count) { return null; }
        var neighbor = direction < 0 ? source.start - 1 : source.end + 1;
        if (!fields[neighbor] || (fixedFields && fields[neighbor].type === 'section')) { return null; }
        // A whole branch counts as one position outside its own container.
        var target = ranges.find(function (range) {
            return range.start <= neighbor && neighbor <= range.end && (range.end < source.start || range.start > source.end);
        });
        if (!target) { return null; }
        var targetStart = target.start, targetEnd = target.end;
        var group = groups.get(field.id), targetGroup = groups.get(fields[targetStart].id);
        if (groupEnd === undefined && group && group !== targetGroup) { return null; }
        if (JSON.stringify(field.showWhen) !== JSON.stringify(fields[targetStart].showWhen)) {
            // Move a standalone question out of a branch split by an earlier edit.
            var enclosing = !group && !field.showWhen && source.start === source.end && ranges.find(function (range) {
                return range.start < index && range.end > index && !fields.slice(range.start, range.end + 1).some(function (item) { return item.type === 'step'; });
            });
            if (!enclosing) { return null; }
            targetStart = direction < 0 ? enclosing.start : index + 1;
            targetEnd = direction < 0 ? index - 1 : enclosing.end;
        } else if (targetGroup && targetGroup !== group) {
            targetStart = groupEdge(targetStart, -1, targetGroup, groups);
            targetEnd = groupEdge(targetEnd, 1, targetGroup, groups);
        }
        if (direction < 0 ? targetEnd !== source.start - 1 : targetStart !== source.end + 1) { return null; }
        var sourceFields = fields.slice(source.start, source.end + 1);
        var targetFields = fields.slice(targetStart, targetEnd + 1);
        var start = Math.min(source.start, targetStart);
        var replacement = direction < 0 ? sourceFields.concat(targetFields) : targetFields.concat(sourceFields);
        var ordered = fields.slice();
        ordered.splice(start, replacement.length, ...replacement);
        var seen = new Set();
        if (!ordered.every(function (item) { var valid = !item.showWhen || seen.has(item.showWhen.field); seen.add(item.id); return valid; })) { return null; }
        var swapLayout = groupEnd === undefined && group === targetGroup && sourceFields.length === 1 && targetFields.length === 1 &&
            replacement.every(function (item) { return !item.branching && !['section', 'step'].includes(item.type); });
        // Keep each regular card position's width and row break as the questions trade places.
        var layout = swapLayout ? fields.slice(start, start + 2).map(function (item) {
            return {width: item.width, startRow: item.startRow};
        }) : null;
        return {ordered: ordered, replacement: replacement, layout: layout};
    }
    function applyQuestionMove(plan) {
        schema.fields = plan.ordered;
        plan.layout?.forEach(function (layout, index) {
            var field = plan.replacement[index];
            if (layout.width === undefined) { delete field.width; } else { field.width = layout.width; }
            if (layout.startRow === undefined) { delete field.startRow; } else { field.startRow = layout.startRow; }
        });
    }
    function removeQuestions(start, end, message) {
        var removed = new Set(schema.fields.slice(start, end + 1).map(function (field) { return field.id; }));
        schema.fields.splice(start, end - start + 1);
        schema.fields.forEach(function (field) {
            if (removed.has(field.showWhen?.field)) { delete field.showWhen; }
            if (field.postalLookup && Object.values(field.postalLookup).some(function (id) { return removed.has(id); })) {
                delete field.postalLookup;
            }
        });
        selected = schema.fields[Math.min(start, schema.fields.length - 1)]?.id || null;
        markChanged(); renderCanvas(); renderSettings();
        var target = selected ? settings.querySelector('input, textarea') : document.querySelector('[data-add-field]');
        target?.focus(); announce(message);
    }
    function moveGroupControls(index, label, ranges, groups, end) {
        var controls = el('div', 'builder-group-move');
        [-1, 1].forEach(function (direction) {
            var action = direction < 0 ? 'up' : 'down';
            var plan = questionMove(index, direction, ranges, groups, end);
            var id = 'move-group-' + action + '-' + schema.fields[index].id;
            var button = tool(action, 'Move ' + label + ' group ' + action, !plan, function () {
                if (!plan) { return; }
                applyQuestionMove(plan);
                markChanged(); renderCanvas(); renderSettings();
                var next = document.getElementById(id);
                (next?.disabled ? next.parentElement?.querySelector('button:not(:disabled)') : next)?.focus();
                announce('Moved ' + label + ' group ' + action + '.');
            });
            button.id = id;
            controls.appendChild(button);
        });
        if (!fixedFields) {
            controls.appendChild(tool('plus', 'Add question after ' + label, schema.fields.length >= maxFields, function () {
                addQuestion('text', ranges[end ?? index].end + 1, schema.fields[index].showWhen);
            }));
        }
        if (!fixedFields && end !== undefined) {
            controls.appendChild(tool('remove', 'Remove ' + label + ' field group', false, function () {
                removeQuestions(index, end, label + ' removed from this form. Use Undo to restore it.');
            }));
        }
        return controls;
    }
    var groupMoveDialog = document.getElementById('group-move-dialog');
    var pendingGroupMove;
    function openGroupMove(field, group, opener, next) {
        pendingGroupMove = {field: field, group: group, opener: opener, next: next};
        document.getElementById('group-move-description').textContent = group
            ? 'Start a new row inside the group for “' + field.label + '”, or move it below the group.'
            : 'Start a new row inside the group for “' + field.label + '”, or move it below the group and remove its answer condition.';
        groupMoveDialog.showModal();
    }
    if (groupMoveDialog) {
        groupMoveDialog.addEventListener('close', function () {
            if (pendingGroupMove?.opener.isConnected) { pendingGroupMove.opener.focus(); }
            pendingGroupMove = null;
        });
        document.getElementById('cancel-group-move').addEventListener('click', function () { groupMoveDialog.close(); });
        document.getElementById('keep-question-in-group').addEventListener('click', function () { finishGroupMove(false); });
        document.getElementById('move-question-out-of-group').addEventListener('click', function () { finishGroupMove(true); });
    }
    function finishGroupMove(moveOut) {
        if (!pendingGroupMove) { return; }
        var field = pendingGroupMove.field, group = pendingGroupMove.group, next = pendingGroupMove.next;
        pendingGroupMove = null;
        groupMoveDialog.close();
        var changed = moveOut || (field.width === 'half' && !field.startRow);
        if (moveOut) {
            if (group) { field.outsideFieldGroup = true; }
            else { delete field.showWhen; }
            if (next?.width === 'half') { next.startRow = true; }
        }
        if (field.width === 'half') { field.startRow = true; }
        if (changed) { markChanged(); }
        choose(field.id, true);
        announce(moveOut ? 'Question moved out of the group.' : 'Question is on its own row in the group.');
    }
    function branchGroup(rule, lastId) {
        var parent = schema.fields.find(function (field) { return field.id === rule.field; });
        var answer = parent && branchAnswers(parent).find(function (choice) { return choice.code === rule.value; });
        var group = el('section', 'builder-branch-group'); group.dataset.branchParent = rule.field;
        var tone = /^(no|0)$/i.test(rule.value) ? 1 : /^(yes|1)$/i.test(rule.value) ? 0 : Math.max(0, parent ? branchAnswers(parent).findIndex(function (choice) { return choice.code === rule.value; }) : 0) % 2;
        if (rule.operator === 'notEquals') { tone = 1 - tone; }
        group.classList.add('branch-tone-' + tone);
        group.dataset.branchAnswer = rule.value;
        var answerLabel = answer?.label || rule.value;
        if (rule.operator !== 'notEquals' && isAffirmativeAnswer(answerLabel)) { group.classList.add('builder-branch-affirmative'); }
        var title = 'If ' + (rule.operator === 'notEquals' ? 'answer is not ' : 'answer is ') + answerLabel;
        group.setAttribute('aria-label', title + ' for ' + (parent?.label || 'unavailable question'));
        group.appendChild(el('p', 'builder-branch-context', parent?.label || 'Unavailable question'));
        group.appendChild(el('h3', 'builder-branch-title', title));
        var grid = el('div', 'builder-branch-grid'); group.appendChild(grid);
        var add = el('button', 'btn builder-add-followup', '+ Add follow-up question'); add.type = 'button';
        add.disabled = schema.fields.length >= maxFields || !parent;
        add.addEventListener('click', function () {
            if (schema.fields.length >= maxFields || !parent) { return; }
            var field = {id:fieldId(),type:'text',label:'New question',help:'',required:false,options:[],showWhen:Object.assign({}, rule)};
            var index = schema.fields.findIndex(function (item) { return item.id === group.dataset.lastField; });
            schema.fields.splice(branchRanges()[index].end + 1, 0, field); markChanged(); choose(field.id, true); announce('Follow-up question added.');
        });
        group.dataset.lastField = lastId; group.appendChild(add);
        return {node:group, grid:grid, key:JSON.stringify(rule)};
    }
    function addressSection(block, showLookup) {
        var section=el('section','builder-address-block');
        var header=el('div','builder-address-head');
        header.appendChild(el('h3','',block.label));
        if(showLookup){
            var toggle=el('input');toggle.type='checkbox';toggle.checked=!!block.zip?.postalLookup;
            toggle.setAttribute('aria-label','Use postal lookup for '+block.label);
            toggle.disabled=!block.binding && !toggle.checked;
            var label=el('label','postal-editor-toggle');
            label.append(toggle,document.createTextNode('Use postal lookup'));
            header.appendChild(label);
            var help=el('p','muted small',toggle.disabled
                ? 'This address needs ZIP, city and state fields that support lookup.'
                : 'Suggest city and state from a U.S. ZIP. Requires postal lookup to be enabled in API connections.');
            header.appendChild(help);
            toggle.addEventListener('change',function(){
                if(toggle.checked)block.zip.postalLookup=block.binding;
                else delete block.zip.postalLookup;
                toggle.disabled=!block.binding;
                if(toggle.disabled)help.textContent='This address needs ZIP, city and state fields that support lookup.';
                markChanged();renderSettings();
            });
        }
        var grid=el('div','builder-address-grid');
        section.append(header,grid);
        return {node:section,grid:grid};
    }
    function renderCanvas() {
        // Keep the live controls and caret when a keystroke refreshes the card preview.
        var focused = inlineEditor && settings.contains(document.activeElement) ? document.activeElement : null;
        var caret = focused && typeof focused.selectionStart === 'number' ? [focused.selectionStart, focused.selectionEnd] : null;
        if (inlineEditor) { settings.remove(); }
        canvas.replaceChildren();
        var activeGroup = null;
        var fieldGroups = inlineEditor && window.CrmFieldGroups?.groups(schema, addressLabels, groupCatalog) || new Map();
        var shownAddresses=new Set(), activeAddress=null;
        var ranges = branchRanges();
        var pairedColumns = pairedColumnIds(fieldGroups, ranges);
        var branchAnchors = new Map();

        document.getElementById('field-count').textContent = schema.fields.length + ' of ' + maxFields + ' fields';
        if (!schema.fields.length) { canvas.appendChild(el('p', 'builder-empty', 'Start with a question. Use + to add one, then choose its type.')); }
        schema.fields.forEach(function (field, index) {
            if (fixedFields && field.attachedTo) { return; }
            var attachment = fixedFields && schema.fields[index + 1]?.attachedTo === field.id ? schema.fields[index + 1] : null;
            var grouped = field.showWhen && !['section','step'].includes(field.type);
            if (grouped) {
                var key = JSON.stringify(field.showWhen);
                if (!activeGroup || activeGroup.key !== key) {
                    activeGroup = branchGroup(field.showWhen, field.id);
                    canvas.appendChild(activeGroup.node);
                }
                activeGroup.node.dataset.lastField = field.id;
                branchAnchors.set(field.showWhen.field, activeGroup.node);
            } else { activeGroup = null; }
            var destination = activeGroup ? activeGroup.grid : canvas;
            var fieldGroup = fieldGroups.get(field.id);
            if(fieldGroup){
                if(activeAddress?.block!==fieldGroup || activeAddress.parent!==destination){
                    var section=addressSection(fieldGroup, 'binding' in fieldGroup && !shownAddresses.has(fieldGroup));
                    var groupEnd = groupEdge(index, 1, fieldGroup, fieldGroups);
                    section.node.prepend(moveGroupControls(index, fieldGroup.label, ranges, fieldGroups, groupEnd));
                    destination.appendChild(section.node);shownAddresses.add(fieldGroup);
                    activeAddress={block:fieldGroup,parent:destination,grid:section.grid,end:groupEnd};
                }
                destination=activeAddress.grid;
            }else{activeAddress=null;}
            if (attachment) {
                var pair = registrationPair(field);
                destination.appendChild(pair);
                destination = pair;
            }
            var card = el('article', 'builder-field' + (field.id === selected ? ' is-selected' : '') + (field.type === 'step' ? ' is-step' : ''));
            if (field.type === 'section') { card.classList.add('is-section'); }
            if (['step','section'].includes(field.type)) {
                card.appendChild(el('div', 'builder-structure-label', field.type === 'step' ? 'Step ' + (schema.fields.slice(0,index + 1).filter(function (item) { return item.type === 'step'; }).length + 1) : 'Section heading'));
            }
            if (grouped) { card.classList.add('is-branch-child'); }
            if (field.width === 'half' && !['section', 'step'].includes(field.type)) { card.classList.add('form-field-half'); }
            if (field.startRow) { card.classList.add('form-field-row-start'); }
            if (field.branching || (!attachment && ranges[index].end > index)) {
                card.dataset.branchSource = field.id;
                card.appendChild(el('div', 'builder-branch-card-label', 'Branching Question'));
            }
            if (!['section', 'step'].includes(field.type)) {
                var columnActions = el('div', 'builder-column-actions');
                var required = el('input'); required.type = 'checkbox'; required.checked = !!field.required;
                required.disabled = fixedFields;
                if (field.id === selected) { required.id = 'setting-required'; }
                required.addEventListener('change', function () { field.required = required.checked; markChanged(); renderCanvas(); });
                var requiredLabel = el('label', 'builder-required'); requiredLabel.append(required, document.createTextNode('Required Field?'));
                columnActions.appendChild(requiredLabel);
                var layoutActions = el('div', 'builder-column-layout-actions');
                if (libraryEditor || (!fieldGroup && !pairedColumns.has(field.id))) {
                    var halfWidth = field.width === 'half';
                    var widthLabel = halfWidth ? 'full width' : 'half width';
                    var widthToggle = el('button', 'builder-width-toggle');
                    widthToggle.type = 'button';
                    widthToggle.title = halfWidth ? 'Full width' : 'Half width';
                    widthToggle.setAttribute('aria-label', 'Make ' + field.label + ' ' + widthLabel);
                    widthToggle.appendChild(glyph(halfWidth ? 'expandWidth' : 'shrinkWidth'));
                    if (field.id === selected) { widthToggle.id = 'toggle-question-width'; }
                    widthToggle.addEventListener('click', function () {
                        if (halfWidth) {
                            delete field.width;
                            delete field.startRow;
                        } else {
                            field.width = 'half';
                        }
                        markChanged();
                        choose(field.id, false);
                        (document.getElementById('toggle-question-width') || settings.querySelector('input'))?.focus();
                        announce('Question set to ' + widthLabel + '.');
                    });
                    layoutActions.appendChild(widthToggle);
                }
                var beside = el('button', 'builder-column-button'); beside.appendChild(glyph('plus')); beside.type = 'button'; beside.title = 'Add column';
                beside.setAttribute('aria-label', 'Add column beside ' + field.label);
                if (field.id === selected) { beside.id = 'add-question-beside'; }
                beside.disabled = schema.fields.length >= maxFields;
                beside.addEventListener('click', function () {
                    if (schema.fields.length >= maxFields || pairedColumns.has(field.id)) { return; }
                    field.width = 'half'; field.startRow = true;
                    var nextField = {id:fieldId(), type:'text', label:'New question', help:'', required:false, options:[], width:'half'};
                    if (field.showWhen) { nextField.showWhen = Object.assign({}, field.showWhen); }
                    schema.fields.splice(index + 1, 0, nextField); markChanged(); choose(nextField.id, true); announce('Column added. Edit the new question.');
                });
                if (!fixedFields && !fieldGroup && !field.branching && ranges[index].end === index && !pairedColumns.has(field.id)) { layoutActions.appendChild(beside); }
                if (layoutActions.children.length) { columnActions.appendChild(layoutActions); }
                card.appendChild(columnActions);
            }
            var select = el('button', 'builder-field-select'); select.type = 'button'; select.setAttribute('aria-pressed', String(field.id === selected)); select.setAttribute('aria-label', 'Edit ' + field.label);
            select.addEventListener('click', function () { choose(field.id, true); });
            var meta = el('span', 'builder-field-meta', String(index + 1).padStart(2, '0') + ' / ' + types[field.type]);
            select.appendChild(meta);
            var label = el('span', ['section', 'step'].includes(field.type) ? 'builder-section-title' : 'builder-field-label', field.label || 'Untitled field');
            if (field.required) { label.appendChild(el('span', 'required-mark', ' *')); }
            select.appendChild(label);
            if (field.showWhen && !grouped) {
                var branchSource = schema.fields.find(function (item) { return item.id === field.showWhen.field; });
                var branchChoice = branchSource && choices(branchSource).find(function (item) { return item.code === field.showWhen.value; });
                var branchValue = branchSource?.type === 'checkbox' ? (field.showWhen.value === '1' ? 'checked' : 'unchecked') : (branchChoice?.label || field.showWhen.value);
                select.appendChild(el('span', 'builder-branch-summary', 'Show when ' + (branchSource?.label || 'missing question') + (field.showWhen.operator === 'notEquals' ? ' is not ' : ' is ') + branchValue));
            }
            if (!['section', 'step'].includes(field.type)) {
                var mock = el('span', 'mock-input' + (field.type === 'textarea' ? ' mock-textarea' : ''), field.type === 'select' ? 'Choose an option' : field.type === 'checkbox' ? 'Checkbox' : field.type === 'radio' ? choices(field).map(function (choice) { return choice.label; }).join(' / ') : types[field.type]);
                select.appendChild(mock);
            }

            if (field.help) { select.appendChild(el('span', 'builder-help', field.help)); }
            if (field.listId) { select.appendChild(el('span', 'validation-source-note', 'Shared list: ' + field.listName)); }
            var tools = el('div', 'builder-field-tools');
            if (!inlineEditor || !card.dataset.branchSource || destination !== canvas) {
                var parentIndex = field.showWhen ? schema.fields.findIndex(function (item) { return item.id === field.showWhen.field; }) : -1;
                var lastInGroup = fieldGroup ? index === activeAddress.end : parentIndex >= 0 && ranges[index].end === ranges[parentIndex].end;
                [-1, 1].forEach(function (direction) {
                    var action = direction < 0 ? 'up' : 'down';
                    var prompt = direction > 0 && lastInGroup && groupMoveDialog;
                    var plan = prompt ? null : questionMove(index, direction, ranges, fieldGroups);
                    tools.appendChild(tool(action, 'Move ' + field.label + ' ' + action, !prompt && !plan, function () {
                        if (prompt) { openGroupMove(field, fieldGroup, this, schema.fields[ranges[index].end + 1]); }
                        else if (plan) {
                            applyQuestionMove(plan);
                            markChanged(); choose(field.id, true);
                            announce('Moved ' + field.label + ' ' + action + '.');
                        }
                    }));
                });
            }
            if (!fixedFields) {
            tools.appendChild(tool('copy', 'Duplicate ' + field.label, !!field.fieldTemplate || schema.fields.length >= maxFields || (field.type === 'step' && schema.fields.filter(function (f) { return f.type === 'step'; }).length >= 9), function () {
                var copy = JSON.parse(JSON.stringify(field)); copy.id = fieldId(); copy.label += ' (copy)'; schema.fields.splice(ranges[index].end + 1, 0, copy); markChanged(); choose(copy.id, true); announce('Field duplicated.');
            }));
            tools.appendChild(tool('remove', 'Remove ' + field.label, false, function () {
                removeQuestions(index, index, 'Field removed from this form. Existing ' + recordLabel + ' keep their answers.');
            }));
            }
            if (attachment) {
                select.appendChild(el('span', 'builder-attached-checkbox', attachment.label));
                if (attachment.help) { select.appendChild(el('span', 'builder-help', attachment.help)); }
            }
            card.appendChild(select);
            if(!fieldGroup && field.fieldTemplate && groupCatalog[field.fieldTemplate.group])card.appendChild(el('span','builder-template-badge',groupCatalog[field.fieldTemplate.group].label+' · Reusable field'));
            if (inlineEditor && field.id === selected) { card.appendChild(settings); }
            card.appendChild(tools); destination.appendChild(card);
            if (!branchAnchors.has(field.id)) { branchAnchors.set(field.id, card); }
            if (field.branching && !branchChildren(field).length && ['radio','checkbox'].includes(field.type)) {
                var preferred = branchAnswers(field)[0];
                if (preferred) { var emptyGroup = branchGroup({field:field.id,operator:'equals',value:preferred.code}, field.id); canvas.appendChild(emptyGroup.node); branchAnchors.set(field.id,emptyGroup.node); }
            }
        });
        schema.fields.forEach(function (field) {
            if (!['radio','checkbox'].includes(field.type) || (!field.branching && !branchChildren(field).length)) { return; }
            branchAnchors.get(field.id)?.after(...answerGroupComposers(field));
        });
        if (inlineEditor) {
            var branchBlock = null, branchBlocks = [];
            Array.from(canvas.children).forEach(function (node) {
                var source = node.dataset.branchSource || node.dataset.branchParent;
                if (!source) { branchBlock = null; return; }
                if (node.dataset.branchSource || branchBlock?.dataset.branchParent !== source) {
                    branchBlock = el('div', 'builder-branch-block');
                    branchBlock.dataset.branchParent = source;
                    branchBlocks.push(branchBlock);
                    node.after(branchBlock);
                    if (node.dataset.branchSource) {
                        var index = schema.fields.findIndex(function (field) { return field.id === source; });
                        branchBlock.appendChild(moveGroupControls(index, schema.fields[index].label, ranges, fieldGroups));
                    }
                }
                branchBlock.appendChild(node);
            });
            // Order the editor panels without moving questions in the saved form.
            branchBlocks.forEach(function (block) {
                var parent = schema.fields.find(function (field) { return field.id === block.dataset.branchParent; });
                if (!parent) { return; }
                var order = new Map(branchAnswers(parent).map(function (answer, index) { return [answer.code, index]; }));
                var panels = Array.from(block.children).filter(function (node) { return node.dataset.branchParent === parent.id; });
                panels.sort(function (a, b) {
                    return (order.get(a.dataset.branchAnswer) ?? order.size) - (order.get(b.dataset.branchAnswer) ?? order.size);
                });
                block.append(...panels);
            });
        }
        if (focused && focused.isConnected) {
            focused.focus({preventScroll: true});
            if (caret) { focused.setSelectionRange(caret[0], caret[1]); }
        }
        var addressType=document.getElementById('question-type-address');
        if(addressType)addressType.disabled=!blankDraftQuestion(schema.fields.find(function(field){return field.id===selected;}));
        document.querySelectorAll('[data-add-field]').forEach(function (button) { button.disabled = schema.fields.length >= maxFields || (button.dataset.addField === 'step' && schema.fields.filter(function (f) { return f.type === 'step'; }).length >= 9); });
    }
    function setting(labelText, control) {
        var group = el('div', 'builder-setting'); group.dataset.control = control.id;
        var label = el('label', '', labelText); label.htmlFor = control.id; group.append(label, control); return group;
    }
    function helpTextSetting(field, attached) {
        var help = el('textarea'); help.id = attached ? 'setting-attached-help' : 'setting-help'; help.rows = 1; help.maxLength = 500; help.value = field.help;
        help.addEventListener('input', function () { field.help = help.value; markChanged(); renderCanvas(); });
        return setting(attached ? field.label + ' help text' : 'Help text', help);
    }
    function renderSettings() {
        settings.replaceChildren();
        var field = schema.fields.find(function (item) { return item.id === selected; });
        document.getElementById('inspector-description').textContent = field ? types[field.type] : 'Select a field to get started.';
        if (!field) { settings.appendChild(el('p', 'builder-empty', 'Every field has a purpose. Add one, then make it yours.')); return; }
        if (fixedFields && field.type !== 'section') {
            var heading = el('h3', 'builder-fixed-question', field.label);
            if (field.required) { heading.appendChild(el('span', 'required-mark', ' *')); }
            settings.append(heading, helpTextSetting(field));
            var attachment = schema.fields.find(function (item) { return item.attachedTo === field.id; });
            if (attachment) { settings.appendChild(helpTextSetting(attachment, true)); }
            return;
        }
        var label = el('input'); label.id = 'setting-label'; label.value = field.label; label.maxLength = 160;
        label.addEventListener('input', function () { field.label = label.value; markChanged(); renderCanvas(); });
        settings.appendChild(setting(field.type === 'step' ? 'Step title' : 'Question', label));
        var type = el('select'); type.id = 'setting-type';
        var templateDefinition=field.fieldTemplate && (groupBindings[field.fieldTemplate.group+'@'+field.fieldTemplate.version]?.[field.fieldTemplate.slot] || groupCatalog[field.fieldTemplate.group]?.fields.find(function(slot){return slot.slot===field.fieldTemplate.slot;}));
        var offersAddress=addressButton && field.type==='text' && !savedFieldIds.has(field.id) && !field.fieldTemplate;
        var selectedType = field.type === 'radio' && field.branching ? 'branching' : field.type;
        Object.keys(types).filter(function(key){return !templateDefinition || templateDefinition.allowedTypes.includes(key);}).forEach(function(key){
            if(key==='select' && offersAddress){
                var addressType=el('option','','Address');addressType.id='question-type-address';addressType.value='address';
                addressType.disabled=!blankDraftQuestion(field);type.appendChild(addressType);
            }
            var option=el('option','',types[key]+(['select','radio'].includes(key)?' (API lists supported)':''));
            option.value = key; option.selected = selectedType === key; type.appendChild(option);
            if (key === 'radio') {
                var branchingType = el('option', '', 'Branching question');
                branchingType.value = 'branching';
                branchingType.selected = selectedType === 'branching';
                type.appendChild(branchingType);
            }
        });
        type.disabled=fixedFields || (!!templateDefinition && templateDefinition.allowedTypes.length===1);
        type.addEventListener('change', function () {
            if(type.value==='address'){
                type.value=field.type;
                if(addressButton && blankDraftQuestion(field))openFieldGroups(field.id,type,'address-type');
                return;
            }
            var enableBranching = type.value === 'branching';
            var nextType = enableBranching ? 'radio' : type.value;
            if (branchChildren(field).length && (!['select', 'radio', 'checkbox'].includes(nextType)
                || (nextType === 'checkbox') !== (field.type === 'checkbox')
                || (selectedType === 'branching' && nextType === 'radio' && !enableBranching))) {
                type.value = selectedType; announce('Turn off branching before changing this question type. Its follow-up questions will be kept.'); return;
            }
            if (enableBranching) {
                if (field.type !== 'radio' && field.type !== 'select') { field.options = ['Yes', 'No']; }
                field.branching = true;
            } else if (selectedType === 'branching') {
                delete field.branching;
            }
            field.type = nextType; if (['section', 'step'].includes(field.type)) { field.required = false; }
            if (!['radio','checkbox'].includes(field.type)) { delete field.branching; }
            if (field.type === 'step') delete field.showWhen;
            if (field.type !== 'text') delete field.postalLookup;
            if (!['text','select'].includes(field.type)) {
                schema.fields.forEach(function(other){if(other.postalLookup && Object.values(other.postalLookup).includes(field.id))delete other.postalLookup;});
            }
            if (['select', 'radio'].includes(field.type) && !field.options.length) { field.options = ['Option 1', 'Option 2']; }
            if (!['select', 'radio'].includes(field.type)) { bindList(field, ''); field.options = []; }
            markChanged(); renderCanvas(); renderSettings(); document.getElementById('setting-type').focus();
        });
        settings.appendChild(setting('Question type', type));
        var address=field.postalLookup && window.CrmFieldGroups?.addresses(schema,addressLabels,groupCatalog).get(field.id);
        var addressBinding=address?.zip===field && address.binding;
        if(field.postalLookup && !['city','state','country'].every(function(key){return addressBinding && addressBinding[key]===(field.postalLookup[key]||'');})) {
            var postalBox=el('details','postal-editor-settings');postalBox.appendChild(el('summary','','Existing ZIP lookup connection'));
            var postalEnable=el('input');postalEnable.type='checkbox';postalEnable.id='setting-postal-enabled';postalEnable.checked=true;
            postalEnable.addEventListener('change',function(){
                delete field.postalLookup;
                markChanged();renderCanvas();renderSettings();
                document.getElementById('setting-type').focus();
            });
            var postalLabel=el('label','postal-editor-toggle');
            postalLabel.append(postalEnable,document.createTextNode('Use this question as a U.S. ZIP lookup'));
            postalBox.appendChild(postalLabel);
            postalBox.appendChild(el('p','muted small','These questions were linked before Address was available. Use Address to set up lookup for a new address.'));
            ['city','state','country'].forEach(function(key){
                var target=el('select');target.id='setting-postal-'+key;var blank=el('option','',key==='country'?'United States (no country question)':'Choose a question');blank.value='';target.appendChild(blank);
                schema.fields.filter(function(other){return other.id!==field.id&&['text','select'].includes(other.type);}).forEach(function(other){var option=el('option','',other.label);option.value=other.id;target.appendChild(option);});target.value=field.postalLookup[key]||'';
                target.addEventListener('change',function(){field.postalLookup[key]=target.value;markChanged();});postalBox.appendChild(setting(key==='city'?'City question':key==='state'?'State / province question':'Country question (optional)',target));
            });
            settings.appendChild(postalBox);
        }
        settings.appendChild(helpTextSetting(field));
        if (!fixedFields && ['select', 'radio'].includes(field.type)) {
            var source = el('select'); source.id = 'setting-choice-source';
            var manual = el('option', '', 'Custom choices for this field'); manual.value = ''; source.appendChild(manual);
            lists.filter(function(list){return !list.disabled || field.listId===list.id;}).sort(function(a,b){return a.name.localeCompare(b.name,undefined,{sensitivity:'base',numeric:true})||a.id.localeCompare(b.id);}).forEach(function (list) { var option = el('option', '', list.name + (list.builtIn ? ' - Built-in' : (list.source === 'api' ? ' - API' : ' - Custom')) + (list.disabled ? ' - Disabled (existing use)' : '')); option.value = list.id; option.selected = field.listId === list.id; option.disabled = !!list.disabled || !(list.activeCount ?? list.items.filter(function (item) { return item.active; }).length) && !(list.source === 'api' && !list.syncedAt); source.appendChild(option); });
            source.addEventListener('change', function () { bindList(field, source.value); markChanged(); renderCanvas(); renderSettings(); });
            settings.appendChild(setting('Choice source', source));
            if (field.type === 'select') {
                var order = el('select'); order.id = 'setting-choice-order';
                [['label', 'Label'], ['code', 'Code'], ['startOn', 'Term start date']].forEach(function (pair) { var option = el('option', '', pair[1]); option.value = pair[0]; order.appendChild(option); });
                order.value = field.choiceOrder || 'label';
                order.addEventListener('change', function () { field.choiceOrder = order.value; markChanged(); renderCanvas(); });
                var choiceSettings=el('details','builder-choice-settings');
                choiceSettings.append(el('summary','','Choice settings'),setting('Sort choices by',order));
                settings.appendChild(choiceSettings);
            }
            if (field.listId) {
                var linkedList = lists.find(function (list) { return list.id === field.listId; });
                settings.appendChild(el('p', 'validation-source-note', (linkedList?.activeCount ?? choices(field).length) + ' choices in the shared list.' + (field.excludedChoices?.length?' Choices customized for this question.':'')));
                if(choiceCustomizer){var customize=el('button','choice-customize-link','Customize choices');customize.type='button';customize.id='customize-field-choices';customize.addEventListener('click',function(){choiceCustomizer.open(field,linkedList);});settings.appendChild(customize);}

            } else {
            var options = el('textarea'); options.id = 'setting-options'; options.rows = 6; options.value = field.options.join('\n');
            var followups = branchChildren(field);
            options.addEventListener(followups.length ? 'change' : 'input', function () {
                var updated = options.value.split('\n').map(function (item) { return item.trim(); }).filter(Boolean);
                var renames = new Map();
                if (updated.length === field.options.length && new Set(updated).size === updated.length) {
                    field.options.forEach(function (old, index) {
                        if (!updated.includes(old) && !field.options.includes(updated[index])) { renames.set(old, updated[index]); }
                    });
                }
                if (followups.some(function (child) { return !updated.includes(child.showWhen.value) && !renames.has(child.showWhen.value); })) {
                    options.value = field.options.join('\n');
                    announce('Rename answers on their existing lines, or remove their follow-up questions first.');
                    return;
                }
                followups.forEach(function (child) {
                    if (renames.has(child.showWhen.value)) { child.showWhen.value = renames.get(child.showWhen.value); }
                });
                field.options = updated; markChanged(); renderCanvas();
            });
            var group = setting('Choices', options);
            group.appendChild(el('p', 'muted small', followups.length ? 'Keep an answer on its line when renaming it to keep its follow-up questions.' : 'One choice per line. Up to 50 unique choices.'));
            settings.appendChild(group);
            }
        }
        if (!fixedFields && ['radio','checkbox'].includes(field.type)) {
            var branchToggle = el('input'); branchToggle.type = 'checkbox'; branchToggle.id = 'setting-branching';
            branchToggle.checked = !!field.branching || branchChildren(field).length > 0;
            var branchLabel = el('label', 'builder-branch-toggle'); branchLabel.append(branchToggle, document.createTextNode('Branching question?'));
            settings.appendChild(branchLabel);
            branchToggle.addEventListener('change', async function () {
                if (branchToggle.checked && field.listId) {
                    branchToggle.disabled = true;
                    try { await ensureLists([field.listId]); }
                    catch (error) { branchToggle.checked = false; branchToggle.disabled = false; announce(error.message); return; }
                }
                field.branching = branchToggle.checked;
                if (!field.branching) { branchChildren(field).forEach(function (child) { delete child.showWhen; }); }
                markChanged(); renderCanvas(); renderSettings();
                announce(field.branching ? 'Add follow-up questions for an answer below.' : 'Branching turned off. Follow-up questions are kept and will always show.');
            });

        }
        if (!inlineEditor) { settings.appendChild(el('p', 'builder-settings-note muted small', 'Changes apply to new ' + recordLabel + ' after you save this form.')); }
    }
    document.querySelectorAll('[data-add-field]').forEach(function (button) {
        button.addEventListener('click', function () {
            var insertAt = button.classList.contains('builder-add-bottom') ? schema.fields.length : afterSelectedBlock();
            addQuestion(button.dataset.addField, insertAt);
        });
    });
    function blankDraftQuestion(field) {
        return !!field && !savedFieldIds.has(field.id) && field.type==='text' &&
            (!field.label.trim() || ['Short text','New question'].includes(field.label)) &&
            !field.help && !field.required && !field.listId && !field.fieldTemplate && !field.postalLookup &&
            !branchChildren(field).length && !schema.fieldMapping?.rows?.[field.id] &&
            !schema.fields.some(function(other){return other.postalLookup && Object.values(other.postalLookup).includes(field.id);});
    }
    function replaceableGroupAnchor() {
        return blankDraftQuestion(schema.fields.find(function(field){return field.id===groupAnchor;}));
    }
    function replacingGroupAnchor() {
        return replaceableGroupAnchor() && (groupMode==='address-type' || document.getElementById('field-group-replace').checked);
    }
    function groupStatus() {
        var group=groupCatalog[activeGroupKey], preview=document.getElementById('field-group-preview'),insert=document.getElementById('insert-field-group');
        preview.replaceChildren();if(!group){insert.disabled=true;return;}
        var missing=window.CrmFieldGroups.missing(groupCatalog,activeGroupKey,schema),slots=new Set(missing.map(function(slot){return slot.slot;}));
        document.getElementById('field-group-detail-title').textContent=group.label;
        document.getElementById('field-group-description').textContent=group.description;
        group.fields.forEach(function(slot){var present=!slots.has(slot.slot);preview.appendChild(el('li',present?'is-present':'',slot.label+(present?' — already on this form':'')));});
        var replacing=replacingGroupAnchor();
        var fits=schema.fields.length+missing.length-(replacing?1:0)<=maxFields;
        insert.disabled=!missing.length||!fits||(groupMode==='address-type'&&!replacing);
        insert.textContent=!missing.length?'Already included':groupMode!=='group' && missing.length===group.fields.length?'Add address':'Add '+missing.length+' '+(missing.length===1?'field':'fields');
        document.getElementById('field-group-status').textContent=!missing.length?'All fields in this group are already on the form.':!fits?'This group would exceed the '+maxFields+' field limit. Remove some questions first.':(group.fields.length-missing.length)+' existing fields will be kept. Use Undo to remove this insertion.';
        Array.from(document.getElementById('field-group-options').children).forEach(function(button){button.setAttribute('aria-pressed',String(button.dataset.group===activeGroupKey));});
    }
    function openFieldGroups(anchor,trigger,mode='group') {
        if(!groupDialog||!window.CrmFieldGroups)return;
        groupAnchor=anchor||null;groupReturnFocus=trigger||document.activeElement;
        groupMode=mode;
        var addingAddress=mode!=='group';
        if(mode==='address' && groupAnchor){
            var blocks=window.CrmFieldGroups.addresses(schema,addressLabels,groupCatalog);
            var block=blocks.get(groupAnchor);
            if(block){
                var index=schema.fields.findIndex(function(field){return field.id===groupAnchor;});
                var visibility=JSON.stringify(schema.fields[index].showWhen);
                for(var next of schema.fields.slice(index+1)){
                    if(blocks.get(next.id)!==block || JSON.stringify(next.showWhen)!==visibility)break;
                    groupAnchor=next.id;
                }
            }
        }
        var keys=Object.keys(groupCatalog).filter(function(key){return !addingAddress || Object.hasOwn(addressLabels,key);});
        document.getElementById('field-group-title').textContent=addingAddress?'Add an address':'Add a field group';
        document.getElementById('field-group-intro').textContent=addingAddress
            ? 'Choose the kind of address this form should collect.'
            : 'Start with a familiar set of questions. Labels, help text, required status and layout remain editable; CRM assignments stay consistent.';
        var options=document.getElementById('field-group-options');options.replaceChildren();
        keys.forEach(function(key){var group=groupCatalog[key],button=el('button','field-group-option');button.type='button';button.dataset.group=key;button.appendChild(el('strong','',group.label));if(!addingAddress)button.appendChild(el('span','muted small',group.fields.length+' related questions'));button.addEventListener('click',function(){activeGroupKey=key;groupStatus();});options.appendChild(button);});
        activeGroupKey=keys.find(function(key){return window.CrmFieldGroups.missing(groupCatalog,key,schema).length;})||keys[0];
        var canReplace=replaceableGroupAnchor();
        document.getElementById('field-group-replace-label').hidden=mode==='address-type'||!canReplace;
        document.getElementById('field-group-replace').checked=canReplace;
        var anchorField=schema.fields.find(function(field){return field.id===groupAnchor;});
        document.getElementById('field-group-context').textContent=mode==='address-type'?'The address will replace this blank question.':
            anchorField?'Insert after “'+anchorField.label+'”. Existing questions and saved answers are kept.':'Insert at the end of this form.';
        groupStatus();groupDialog.showModal();options.querySelector('button')?.focus();
    }
    if(groupDialog && window.CrmFieldGroups) {
        function closeGroupPicker(){groupDialog.close();if(groupReturnFocus?.isConnected)groupReturnFocus.focus();}
        document.getElementById('add-field-group').addEventListener('click',function(){openFieldGroups(selected,this);});
        addressButton?.addEventListener('click',function(){openFieldGroups(selected,this,'address');});
        document.getElementById('close-field-group').addEventListener('click',closeGroupPicker);document.getElementById('cancel-field-group').addEventListener('click',closeGroupPicker);
        groupDialog.addEventListener('cancel',function(){if(groupReturnFocus?.isConnected)groupReturnFocus.focus();});
        document.getElementById('field-group-replace').addEventListener('change',groupStatus);
        document.getElementById('insert-field-group').addEventListener('click',function(){
            var anchor=schema.fields.find(function(field){return field.id===groupAnchor;});
            var fields=window.CrmFieldGroups.build(groupCatalog,activeGroupKey,schema,fieldId,'group_'+fieldId().slice(6).replaceAll('_',''),anchor?.showWhen);
            var replacing=replacingGroupAnchor();
            if(!fields.length||schema.fields.length+fields.length-(replacing?1:0)>maxFields||(groupMode==='address-type'&&!replacing)){groupStatus();return;}
            var anchorIndex = schema.fields.indexOf(anchor);
            var index = !anchor ? schema.fields.length : (replacing ? anchorIndex : branchRanges()[anchorIndex].end + 1);
            schema.fields.splice(index,replacing?1:0,...fields);fields.forEach(function(field){if(field.listId)bindList(field,field.listId);});
            markChanged();groupDialog.close();choose(fields[0].id,true);announce(groupCatalog[activeGroupKey].label+' added. Edit the questions, or use Undo to remove the group.');
        });
    }
    nameInput.addEventListener('input', function () { schema.name = nameInput.value; markChanged(); });
    descriptionInput.addEventListener('input', function () { schema.description = descriptionInput.value; markChanged(); });
    firstStepInput.addEventListener('input', function () { schema.firstStep = firstStepInput.value; markChanged(); });
    var lastSaveError = '';
    async function saveCurrentForm() {
        lastSaveError = '';
        if (saving) { lastSaveError = 'A save is already in progress. Please wait, then try again.'; return false; }
        if (!nameInput.reportValidity() || !firstStepInput.reportValidity()) { lastSaveError = 'Complete the form name and first step title before saving.'; return false; }
        var sequence = changes;
        var payload = JSON.parse(editorState());
        var data = new FormData(); data.set('action', 'save-form'); data.set('csrf', root.dataset.csrf); data.set('revision', schema.revision); data.set('schema', JSON.stringify(payload));
        saving = true; saveButton.disabled = true; state.textContent = 'Saving…';
        try {
            var response = await fetch(root.dataset.saveUrl, {method: 'POST', body: data, credentials: 'same-origin'});
            var result; try { result = await response.json(); } catch (error) { throw new Error('Your role or session may have changed. Reload before saving.'); }
            if (!response.ok) { throw new Error(result.error || 'The form could not be saved.'); }
            schema.revision = result.schema.revision;
            savedFieldIds=new Set(result.schema.fields.map(function(field){return field.id;}));
            if (result.lists) { lists = result.lists; }
            if (changes === sequence) {
                schema = result.schema; bindAllLists(); nameInput.value = schema.name; descriptionInput.value = schema.description; dirty = false;
                syncCoreText();
                history = []; lastState = editorState(); undoButton.disabled = true;
                root.classList.remove('has-changes'); state.textContent = 'Saved · Version ' + schema.revision; renderCanvas(); renderSettings();
            } else { state.textContent = 'Unsaved changes'; }
            announce(result.message);
            root.dispatchEvent(new CustomEvent('form-editor:saved', {bubbles: true, detail: result}));
            return !dirty;
        } catch (error) { lastSaveError = error.message; state.textContent = 'Not saved'; announce(error.message); return false; }
        finally { saving = false; saveButton.disabled = false; }
    }
    saveButton.addEventListener('click', saveCurrentForm);

    var leaveDialog = document.getElementById('leave-form-dialog');
    if (leaveDialog) {
        var pendingLeave;
        var leaveStatus = document.getElementById('leave-form-status');
        var keepEditing = document.getElementById('keep-editing-form');
        var discard = document.getElementById('discard-form-and-leave');
        var saveAndLeave = document.getElementById('save-form-and-leave');
        function leaveEditor() {
            if (!pendingLeave || saving) { return; }
            var leave = pendingLeave;
            pendingLeave = null;
            dirty = false;
            if (leaveDialog.open) { leaveDialog.close(); }
            leave();
        }
        function requestLeave(leave) {
            if (saving || leaveDialog.open) { return; }
            pendingLeave = leave;
            if (!dirty) { leaveEditor(); return; }
            leaveStatus.textContent = '';
            leaveDialog.showModal();
        }
        var embeddedClose = document.querySelector('[data-applicant-close-registration]');
        if (embeddedClose) {
            function requestClose() {
                requestLeave(function () { root.dispatchEvent(new CustomEvent('form-editor:close', {bubbles: true})); });
            }
            embeddedClose.addEventListener('click', requestClose);
            document.addEventListener('keydown', function (event) {
                if (event.key !== 'Escape' || event.defaultPrevented || document.querySelector('dialog[open]')) { return; }
                event.preventDefault();
                requestClose();
            });
        }
        window.addEventListener('click', function (event) {
            if (!dirty || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) { return; }
            var link = event.target.closest?.('a[href]');
            if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) { return; }
            var destination = new URL(link.href, window.location.href);
            if (!['http:', 'https:'].includes(destination.protocol)) { return; }
            var current = new URL(window.location.href);
            if (destination.origin === current.origin && destination.pathname === current.pathname && destination.search === current.search) { return; }
            event.preventDefault();
            requestLeave(function () { window.location.assign(destination.href); });
        });
        keepEditing.addEventListener('click', function () { leaveDialog.close(); });
        leaveDialog.addEventListener('close', function () {
            if (!leaveDialog.open) { pendingLeave = null; }
        });
        leaveDialog.addEventListener('cancel', function (event) {
            if (saving) { event.preventDefault(); }
        });
        discard.addEventListener('click', leaveEditor);
        saveAndLeave.addEventListener('click', async function () {
            keepEditing.disabled = discard.disabled = saveAndLeave.disabled = true;
            leaveStatus.textContent = 'Saving changes…';
            try {
                if (await saveCurrentForm()) { leaveEditor(); }
                else { leaveStatus.textContent = lastSaveError || 'Changes remain unsaved. Keep editing to review them, or choose Leave without saving.'; }
            } finally {
                keepEditing.disabled = discard.disabled = saveAndLeave.disabled = false;
                if (leaveDialog.open) { keepEditing.focus(); }
            }
        });
    }

    function registrationPair(parent) {
        return el('div', 'applicant-registration-pair' + (parent.width === 'half' ? ' applicant-registration-pair-half' : ''));
    }
    function previewField(field) {
        var wrapper = el('div', 'application-field' + (field.width === 'half' ? ' form-field-half' : '') + (field.startRow ? ' form-field-row-start' : ''));
        if(field.postalLookup)wrapper.dataset.postalBinding=JSON.stringify(field.postalLookup);
        var linked = field.listId ? lists.find(function (list) { return list.id === field.listId; }) : null;
        var remoteChoices = field.type === 'select' && !!linked && (linked.activeCount ?? field.options.length) > 500;
        wrapper.dataset.branchField = field.id; wrapper.dataset.branchType = field.type; wrapper.dataset.branchRequired = field.required ? '1' : '0';
        wrapper.dataset.branchOptions = JSON.stringify(remoteChoices ? [] : (field.options || [])); wrapper.dataset.branchRule = JSON.stringify(field.showWhen || null);
        if (remoteChoices) { wrapper.dataset.branchDynamic = '1'; }
        if (field.type === 'step') { wrapper.className = 'form-step-break'; wrapper.dataset.stepTitle = field.label; var heading = el('h2', '', field.label); heading.tabIndex = -1; wrapper.appendChild(heading); if (field.help) { wrapper.appendChild(el('p', 'muted small', field.help)); } return wrapper; }
        if (field.type === 'section') { wrapper.className = 'application-section'; wrapper.appendChild(el('h2', '', field.label)); if (field.help) { wrapper.appendChild(el('p', 'muted small', field.help)); } return wrapper; }
        var label = el('label', '', field.label + (field.required ? ' *' : '')); var control;
        var id = 'preview-' + field.id;
        if (field.type === 'radio') {
            var fieldset = el('fieldset', 'application-choices'); fieldset.appendChild(el('legend', '', label.textContent));
            if (field.listDescription) { fieldset.appendChild(info(field.label, field.listDescription)); }
            choices(field).forEach(function (option) { var choice = el('input'); choice.type = 'radio'; choice.name = id; choice.value = option.code; choice.required = field.required; var optionLabel = el('label'); optionLabel.append(choice, document.createTextNode(' ' + option.label)); var row = el('div', 'choice-row'); row.appendChild(optionLabel); if (option.description) { row.appendChild(info(option.label, option.description)); } fieldset.appendChild(row); });
            wrapper.appendChild(fieldset);
        } else if (field.type === 'checkbox') {
            control = el('input'); control.type = 'checkbox'; control.required = field.required; label.className = 'application-check'; label.prepend(control); wrapper.appendChild(label);
        } else {
            if (field.type === 'select') {
                control = el('select'); var placeholder = el('option', '', 'Choose an option'); placeholder.value = ''; control.appendChild(placeholder);
                if (!remoteChoices) { choices(field).forEach(function (option) { var choice = el('option', '', option.label); choice.value = option.code; choice.dataset.description = option.description || ''; control.appendChild(choice); }); }
            } else if (field.type === 'textarea') { control = el('textarea'); control.rows = 3; }
            else { control = el('input'); control.type = field.type; if (field.type === 'number') { control.step = 'any'; } }
            control.id = id; control.required = field.required; label.htmlFor = id;
            if (typeof field.defaultValue === 'string') { control.value = field.defaultValue; }
            var labelRow = el('div', 'field-label-row'); labelRow.appendChild(label);
            if (field.listDescription) { labelRow.appendChild(info(field.label, field.listDescription)); }
            wrapper.append(labelRow, control);
            if (field.type === 'select') {
                if (remoteChoices) {
                    var searchLabel = el('label', 'sr-only', 'Search ' + field.label); searchLabel.htmlFor = id + '-search';
                    var search = el('input', 'choice-search'); search.type = 'search'; search.id = id + '-search'; search.dataset.choiceSearch = id; search.placeholder = 'Search by name or code'; search.hidden = true; search.setAttribute('aria-controls', id); search.autocomplete = 'off';
                    if (remoteChoices) { search.dataset.choiceRemote='1'; search.dataset.choiceList=field.listId; search.dataset.choiceRevision=String(linked.revision); search.dataset.choiceField=field.id; search.dataset.choiceExclusions=JSON.stringify(field.excludedChoices||[]); search.dataset.choiceCsrf=root.dataset.csrf; search.dataset.choiceEndpoint=root.dataset.saveUrl; control.dataset.remoteChoices='1'; search.placeholder='Type at least 2 characters to search'; }
                    labelRow.after(searchLabel, search);
                }
                var choiceHelp = el('p', 'selected-choice-help muted small'); choiceHelp.id = id + '-choice-help'; choiceHelp.hidden = true;
                choiceHelp.setAttribute('role', 'status'); choiceHelp.setAttribute('aria-live', 'polite'); choiceHelp.setAttribute('aria-atomic', 'true');
                control.dataset.choiceHelp = choiceHelp.id; control.setAttribute('aria-describedby', choiceHelp.id); wrapper.appendChild(choiceHelp);
            }
        }
        if (field.help) { var help = el('p', 'muted small', field.help); help.id = id + '-help'; wrapper.appendChild(help); if (control) { control.setAttribute('aria-describedby', [control.getAttribute('aria-describedby'), help.id].filter(Boolean).join(' ')); } }
        return wrapper;
    }
    function info(label, description) {
        var details = el('details', 'info-help'); var summary = el('summary'); summary.setAttribute('aria-label', 'Information about ' + label);
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        [['viewBox', '0 0 24 24'], ['class', 'icon'], ['fill', 'none'], ['stroke', 'currentColor'], ['stroke-width', '1.7'], ['aria-hidden', 'true']].forEach(function (pair) { svg.setAttribute(pair[0], pair[1]); });
        var circle = document.createElementNS(svg.namespaceURI, 'circle'); circle.setAttribute('cx', '12'); circle.setAttribute('cy', '12'); circle.setAttribute('r', '9');
        var path = document.createElementNS(svg.namespaceURI, 'path'); path.setAttribute('d', 'M12 11v6M12 7v.01'); svg.append(circle, path); summary.appendChild(svg);
        var content = el('div', 'info-help-content'); content.append(el('strong', '', label), el('p', '', description)); details.append(summary, content); return details;
    }
    document.getElementById('preview-form').addEventListener('click', async function () {
        var previewButton = document.getElementById('preview-form'); previewButton.disabled = true;
        try { await ensureLists(schema.fields.filter(function (field) { return field.listId && (lists.find(function (list) { return list.id === field.listId; })?.activeCount ?? 0) <= 500; }).map(function (field) { return field.listId; })); }
        catch (error) { announce(error.message); return; }
        finally { previewButton.disabled = false; }
        var preview = document.getElementById('preview-fields'); preview.replaceChildren();
        preview.dataset.firstStep = schema.firstStep || 'Your details';
        document.getElementById('preview-title').textContent = schema.name || 'Form preview';
        preview.appendChild(el('p', 'muted preview-intro', schema.description));
        var content = el('div'); content.dataset.stepContent = '';
        coreFields.head.filter(coreIncluded).forEach(function (field) { content.appendChild(previewField(coreWording(field))); });
        schema.fields.forEach(function (field, index) {
            var preview = previewField(field);
            if (fixedFields && schema.fields[index + 1]?.attachedTo === field.id) {
                var pair = registrationPair(field);
                pair.appendChild(preview);
                content.appendChild(pair);
            } else if (fixedFields && field.attachedTo) {
                content.lastElementChild.appendChild(preview);
            } else {
                content.appendChild(preview);
            }
        });
        coreFields.tail.forEach(function (field) { content.appendChild(previewField(coreWording(field))); });
        preview.appendChild(content);
        var actions = el('div', 'preview-step-actions'); actions.dataset.stepActions = '';
        var button = el('button', 'btn btn-primary', 'Check sample form'); button.type = 'submit'; button.dataset.stepSubmit = ''; actions.appendChild(button); preview.appendChild(actions);
        previewDialog.showModal();
        window.CrmChoiceSearch?.init(preview);
        window.CrmFormBranching?.init(preview);
        window.CrmFormSteps.init(preview);
        window.CrmPostalLookup?.init(preview);
    });
    document.getElementById('preview-fields').addEventListener('submit', function (event) { if (event.defaultPrevented) { return; } event.preventDefault(); announce('Preview finished. Nothing was saved.'); previewDialog.close(); });
    document.getElementById('close-preview').addEventListener('click', function () { previewDialog.close(); });
    window.addEventListener('beforeunload', function (event) { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    renderCanvas(); renderSettings();
})();
