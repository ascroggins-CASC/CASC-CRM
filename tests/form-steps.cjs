const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
class Element {
    constructor(tag) { this.tagName = tag.toUpperCase(); this.children = []; this.dataset = {}; this.attributes = {}; this.listeners = {}; this.hidden = false; this.type = 'text'; this.value = ''; this.valid = true; this.disabled = false; }
    appendChild(node) { node.remove(); this.children.push(node); node.parent = this; return node; }
    append(...nodes) { nodes.forEach(node => this.appendChild(node)); }
    prepend(...nodes) { nodes.forEach(node => node.remove()); this.children.unshift(...nodes); nodes.forEach(node => { node.parent = this; }); }
    remove() { if (this.parent) { this.parent.children.splice(this.parent.children.indexOf(this), 1); this.parent = null; } }
    replaceChildren(...nodes) { this.children.forEach(node => { node.parent = null; }); this.children = []; this.append(...nodes); }
    before(node) { node.remove(); const index = this.parent.children.indexOf(this); this.parent.children.splice(index, 0, node); node.parent = this.parent; }
    setAttribute(name, value) { this.attributes[name] = value; }
    removeAttribute(name) { delete this.attributes[name]; }
    hasAttribute(name) { if (name.startsWith('data-')) { return name.slice(5).replace(/-([a-z])/g, (_, c) => c.toUpperCase()) in this.dataset; } return name in this.attributes; }
    querySelectorAll(selector) { const matches = node => selector.startsWith('[') ? node.hasAttribute(selector.slice(1, -1)) : selector.split(', ').some(tag => node.tagName === tag.toUpperCase()); return this.children.flatMap(child => [...(matches(child) ? [child] : []), ...child.querySelectorAll(selector)]); }
    querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
    addEventListener(name, fn, options = {}) { (this.listeners[name] ||= []).push(fn); options.signal?.addEventListener('abort', () => { this.listeners[name] = this.listeners[name].filter(handler => handler !== fn); }); }
    fire(name, data = {}) { const event = {target: this, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, ...data}; (this.listeners[name] || []).forEach(fn => fn(event)); return event; }
    focus() { this.focused = true; }
    checkValidity() { return this.valid; }
    reportValidity() { this.reported = true; return this.valid; }
    requestSubmit(submitter) { this.lastSubmit = this.fire('submit', {submitter}); }
}
const window = {};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname, '../public/static/js/form-steps.js'), 'utf8'), {
    window, WeakMap, AbortController, document: {createElement: tag => new Element(tag), querySelectorAll: () => []},
});
function setup(staged = true, preview = false) {
    const form = new Element('form'); form.dataset.firstStep = 'About you'; form.noValidate = false;
    if (preview) { form.dataset.previewNavigation='true'; }
    const content = new Element('div'); content.dataset.stepContent = '';
    const first = new Element('input'); first.valid = false; first.value = 'Keep this answer';
    const marker = new Element('div'); marker.dataset.stepTitle = 'College plans'; marker.append(new Element('h2'));
    const last = new Element('input'); last.valid = false;
    content.append(first, ...(staged ? [marker] : []), last);
    const actions = new Element('div'); actions.dataset.stepActions = '';
    const draft = new Element('button'); draft.dataset.stepDraft = ''; const submit = new Element('button'); submit.dataset.stepSubmit = '';
    actions.append(draft, submit); form.append(content, actions);
    window.CrmFormSteps.init(form);
    return {form, content, actions, first, last, draft, submit, back: actions.children[0], next: actions.children[1]};
}
const s = setup();
const pills = s.form.querySelector('nav').querySelectorAll('button');
assert.equal(pills[0].disabled, false); assert.equal(pills[1].disabled, true, 'Future step was not greyed/locked');
pills[1].fire('click'); assert.equal(s.content.children[1].hidden, true, 'Locked step allowed jumping ahead');
assert.equal(s.content.children.length, 2); assert.equal(s.form.noValidate, true);
assert.equal(s.content.children[1].hidden, true); assert.equal(s.submit.hidden, true); assert.equal(s.back.hidden, true);
s.next.fire('click'); assert.equal(s.first.reported, true); assert.equal(s.content.children[1].hidden, true);
s.first.valid = true;
s.form.fire('keydown', {key: 'Enter', target: s.first});
assert.equal(s.content.children[0].hidden, true); assert.equal(s.submit.hidden, false); assert.equal(s.next.hidden, true);
assert.equal(pills[1].disabled, false); pills[0].fire('click'); assert.equal(s.content.children[0].hidden, false); pills[1].fire('click'); assert.equal(s.content.children[1].hidden, false, 'Visited step button did not work');
s.back.fire('click'); assert.equal(s.first.value, 'Keep this answer'); assert.equal(s.content.children[0].hidden, false);
assert.equal(s.form.fire('submit', {submitter: s.draft}).defaultPrevented, false, 'Draft blocked by later required fields');
assert.equal(s.form.fire('submit', {submitter: s.submit}).defaultPrevented, true, 'Enter submitted intermediate step');
assert.equal(s.form.fire('submit', {submitter: s.submit}).defaultPrevented, true); assert.equal(s.last.reported, true);
s.last.valid = true; s.first.valid = false;
assert.equal(s.form.fire('submit', {submitter: s.submit}).defaultPrevented, true); assert.equal(s.content.children[0].hidden, false, 'Invalid hidden step was not opened');
assert.equal(pills[1].disabled, true, 'Invalid earlier answer left future step unlocked');
s.first.valid = true; s.next.fire('click');
s.form.fire('keydown', {key: 'Enter', target: s.last}); assert.equal(s.form.lastSubmit.submitter, s.submit); assert.equal(s.form.lastSubmit.defaultPrevented, false);
assert.equal(s.first.disabled, false); assert.equal(s.last.disabled, false, 'Earlier answers excluded from submission');
window.CrmFormSteps.init(s.form); assert.equal(s.actions.children.length, 4, 'Repeated init duplicated navigation');
const replacement = new Element('div'); replacement.dataset.stepContent = ''; replacement.append(new Element('input'));
s.content.remove(); s.form.prepend(replacement); window.CrmFormSteps.init(s.form);
assert.equal(s.form.noValidate, false); assert.equal(s.actions.children.length, 2, 'Reopened single-page preview kept old handlers');
const plain = setup(false); assert.equal(plain.form.noValidate, false); assert.equal(plain.actions.children.length, 2);
const preview=setup(true,true);
const previewPills=preview.form.querySelector('nav').querySelectorAll('button');
assert.equal(previewPills[1].disabled,false,'Preview cannot jump to an unfinished step');
previewPills[1].fire('click');assert.equal(preview.content.children[1].hidden,false);
preview.back.fire('click');preview.next.fire('click');
assert.equal(preview.content.children[1].hidden,false,'Preview Next was blocked by required fields');
assert.equal(preview.first.reported,undefined,'Preview triggered required-field validation');
preview.form.fire('input');assert.equal(preview.content.children[1].hidden,false,'Preview input relocked earlier steps');
assert.equal(preview.form.fire('submit',{submitter:preview.submit}).defaultPrevented,false,'Preview completion was blocked');
const liveAfterPreview=setup();liveAfterPreview.next.fire('click');
assert.equal(liveAfterPreview.content.children[1].hidden,true,'Preview bypass leaked to actual applications');
console.log('Step navigation passed: required fields, Next/Back, answer retention, keyboard submission, draft saves, hidden-step validation, reinitialization, and single-page fallback.');
