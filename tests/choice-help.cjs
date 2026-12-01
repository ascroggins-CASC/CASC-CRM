const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const listeners = {};
const help = {textContent: '', hidden: false};
const select = {dataset: {choiceHelp: 'program-help'}, selectedOptions: [{dataset: {description: 'Nursing prerequisites.'}}], matches: selector => selector === 'select[data-choice-help]'};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname, '../public/static/js/info-help.js'), 'utf8'), {
    document: {getElementById: id => id === 'program-help' ? help : null, querySelectorAll: selector => selector === 'select[data-choice-help]' ? [select] : [],
        addEventListener: (name, fn) => { listeners[name] = fn; }},
});
assert.equal(help.textContent, 'Nursing prerequisites.');
assert.equal(help.hidden, false);
select.selectedOptions = [{dataset: {description: 'Business transfer pathways.'}}];
listeners.change({target: select});
assert.equal(help.textContent, 'Business transfer pathways.');
select.selectedOptions = [{dataset: {}}]; listeners.change({target: select});
assert.equal(help.textContent, ''); assert.equal(help.hidden, true);
// Delegation also supports dropdowns created later by either form-builder preview.
const dynamic = {...select, selectedOptions: [{dataset: {description: '<img src=x onerror=alert(1)>'}}]};
listeners.change({target: dynamic});
assert.equal(help.textContent, '<img src=x onerror=alert(1)>'); assert.equal(help.hidden, false);
listeners.change({target: {matches: () => false}});
select.selectedOptions = []; listeners.change({target: select});
assert.equal(help.hidden, true);
console.log('Selected-choice help passed: initial values, changed selection, empty descriptions, dynamic preview fields, and text-only rendering.');
