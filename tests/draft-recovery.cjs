const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const code = fs.readFileSync(require('node:path').join(__dirname, '../public/static/js/draft-recovery.js'), 'utf8');
class Node {
    constructor(tag) { this.tagName = tag.toUpperCase(); this.children = []; this.listeners = {}; this.dataset = {}; this.hidden = false; }
    appendChild(node) { this.children.push(node); return node; }
    prepend(node) { this.children.unshift(node); }
    setAttribute() {}
    addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
    fire(type, event = {}) { (this.listeners[type] || []).forEach(fn => fn({target: this, ...event})); }
    contains(target) { return target === this || this.children.some(child => child.contains(target)); }
    dispatchEvent() {}
}
const key = 'cocampus:recovery:test:application:new';
function setup({storage = new Map(), version = 'one', post = false, receipt = [], denied = false, alternateKey = key, branchHidden = false, remoteLookup = null} = {}) {
    const form = new Node('form'); form.dataset = {draftKey: alternateKey, draftSlot: 'application:new', draftVersion: version, draftPost: String(post), currentStep: '1'};
    const field = (name, type, value = '') => Object.assign(new Node(type === 'textarea' ? 'textarea' : 'input'), {name, type, value, checked: false, disabled: false});
    const name = field('applicant_first_name', 'text'), email = field('applicant_email', 'email');
    if (branchHidden) { email.disabled=true;email.dataset.branchDisabled='true';email.value='retained@example.test'; }
    const radioA = field('answers[type]', 'radio', 'A'), radioB = field('answers[type]', 'radio', 'B');
    const csrf = field('csrf', 'hidden', 'SECRET'), revision = field('revision', 'hidden', '5'), password = field('password', 'password', 'SECRET');
    form.elements = [name, email, radioA, radioB, csrf, revision, password];
    const remote = remoteLookup ? Object.assign(new Node('select'),{name:'answers[school]',type:'select-one',value:'',disabled:false,options:[{value:''}],dataset:{remoteChoices:'1'}}) : null;
    if(remote)form.elements.push(remote);
    const windowEvents = {}, timers = new Map(); let nextTimer = 0, restoredStep;
    const localStorage = {getItem: key => { if (denied) throw Error('blocked'); return storage.get(key) || null; }, setItem: (key, value) => { if (denied) throw Error('quota'); storage.set(key, value); }, removeItem: key => storage.delete(key)};
    vm.runInNewContext(code, {document: {getElementById: () => ({textContent: JSON.stringify(receipt)}), querySelectorAll: () => [form], createElement: tag => new Node(tag)},
        window: {crypto: {randomUUID: () => 'tab-a'}, CrmChoiceSearch:remoteLookup ? {restore:remoteLookup} : undefined, CrmFormSteps: {restore: (_, value) => { restoredStep = value; }}, addEventListener: (type, fn) => { windowEvents[type] = fn; }},
        localStorage, navigator: {onLine: true}, Event: class {}, Map, Date, Blob: class {}, URL: {},
        setTimeout: fn => { const id = ++nextTimer; timers.set(id, fn); return id; }, clearTimeout: id => timers.delete(id)});
    return {form, name, email, radioA, radioB, remote, storage, events: windowEvents, status: form.children[0].children[0],
        button: label => form.children[0].children.find(node => node.textContent === label), flush() { const callbacks = [...timers.values()]; timers.clear(); callbacks.forEach(fn => fn()); }, get restoredStep() { return restoredStep; }};
}
const first = setup(); first.name.value = 'Offline answer'; first.email.value = 'draft@example.com'; first.radioB.checked = true;
const hiddenBranch=setup({branchHidden:true});hiddenBranch.form.fire('input');hiddenBranch.flush();
assert.equal(JSON.parse(hiddenBranch.storage.get(key)).entries.find(entry=>entry.name==='applicant_email').value,'retained@example.test','Initially hidden branch answers were omitted from recovery');
first.form.fire('input'); first.flush();
let saved = JSON.parse(first.storage.get(key));
assert.equal(saved.entries.length, 3, 'Security fields saved or radio groups not compressed');
assert.equal(saved.entries.find(entry => entry.name === 'answers[type]').value, 'B');
assert.doesNotMatch(first.storage.get(key), /SECRET|csrf|revision|password/);
assert.match(first.status.textContent, /Draft saved/);
const reopened = setup({storage: first.storage}); assert.equal(reopened.name.value, 'Offline answer'); assert.equal(reopened.radioB.checked, true); assert.equal(reopened.radioA.checked, false); assert.equal(reopened.restoredStep, 1);
reopened.name.value = 'Latest keystroke'; reopened.form.fire('input'); reopened.events.pagehide();
assert.equal(JSON.parse(first.storage.get(key)).entries[0].value, 'Latest keystroke', 'Unload lost pending keystroke');
const changed = setup({storage: first.storage, version: 'two'});
assert.equal(changed.name.value, ''); assert.match(changed.status.textContent, /changed/);
changed.name.value = 'Do not overwrite'; changed.form.fire('input'); changed.flush(); assert.equal(JSON.parse(first.storage.get(key)).version, 'one');
changed.button('Restore matching answers').fire('click'); assert.equal(changed.name.value, 'Latest keystroke'); assert.ok(first.storage.get(key + ':previous')); assert.equal(JSON.parse(first.storage.get(key)).version, 'two');
const resumedSession = setup({storage: first.storage, version: 'two', alternateKey: 'cocampus:recovery:new-session:application:new'});
assert.match(resumedSession.status.textContent, /earlier demo session/); assert.equal(resumedSession.name.value, '');
resumedSession.button('Restore matching answers').fire('click'); assert.equal(resumedSession.name.value, 'Latest keystroke');
const conflict = setup(); conflict.name.value = 'My unsaved work'; conflict.form.fire('input');
conflict.events.storage({key, newValue: JSON.stringify({writer: 'another-tab'})}); conflict.flush(); assert.equal(conflict.storage.has(key), false); assert.match(conflict.status.textContent, /Another tab/);
const submission = setup(); submission.name.value = 'Retain until receipt'; submission.form.fire('submit', {defaultPrevented: false}); assert.ok(submission.storage.has(key));
const confirmed = setup({storage: submission.storage, receipt: [key]}); assert.equal(confirmed.name.value, ''); assert.equal(confirmed.storage.has(key), false, 'Server-confirmed draft not cleared');
const legacyKey = 'best-crm:recovery:test:application:new';
const legacySlot = 'best-crm:recovery-slot:application:new';
const legacyStorage = new Map([[legacyKey, JSON.stringify(saved)], [legacySlot, legacyKey]]);
const renamed = setup({storage: legacyStorage});
assert.equal(renamed.name.value, 'Offline answer', 'A draft from before the rename was lost');
const renamedSession = setup({storage: legacyStorage, alternateKey: 'cocampus:recovery:new-session:application:new'});
assert.match(renamedSession.status.textContent, /earlier demo session/);
renamedSession.button('Restore matching answers').fire('click');
assert.equal(renamedSession.name.value, 'Offline answer');
assert.equal(setup({storage: legacyStorage, alternateKey: 'cocampus:recovery:new-session:application:new', receipt: ['cocampus:recovery:new-session:application:new']}).name.value, '');
const discardedLegacy = setup({storage: new Map([[legacyKey, JSON.stringify(saved)], [legacySlot, legacyKey]])});
discardedLegacy.button('Discard saved draft').fire('click');
assert.equal(discardedLegacy.storage.has(legacyKey), false);
assert.equal(discardedLegacy.storage.has(legacySlot), false);
const denied = setup({denied: true}); denied.form.fire('input'); denied.flush(); assert.match(denied.status.textContent, /unavailable/);
const discard = setup(); discard.name.value = 'Unsaved'; discard.form.fire('input'); discard.button('Discard saved draft').fire('click'); discard.flush(); assert.equal(discard.storage.has(key), false);
console.log('Browser draft recovery passed: offline saves, reload/unload, radio groups, security exclusions, schema changes, earlier sessions, tab conflicts, server receipts, storage failure, and discard.');
(async()=>{
    const raw=JSON.stringify({version:'one',writer:'earlier',step:0,entries:[{name:'answers[school]',type:'select-one',value:'verified-school',checked:false,label:'School'}]});
    const storage=new Map([[key,raw]]);let finish;
    const pending=new Promise(resolve=>{finish=resolve;});
    const loading=setup({storage,remoteLookup:async(control,value)=>{await pending;control.options.push({value});control.value=value;return true;}});
    loading.form.fire('input');loading.flush();assert.equal(storage.get(key),raw,'Pending remote recovery overwrote the earlier answer');
    finish();await new Promise(resolve=>setImmediate(resolve));assert.equal(loading.remote.value,'verified-school');assert.equal(JSON.parse(storage.get(key)).entries.find(item=>item.name==='answers[school]').value,'verified-school');
    const failedStorage=new Map([[key,raw]]),failed=setup({storage:failedStorage,remoteLookup:async()=>false});
    await new Promise(resolve=>setImmediate(resolve));failed.form.fire('input');failed.flush();assert.equal(failedStorage.get(key),raw,'Failed lookup erased the recovery copy');assert.match(failed.status.textContent,/could not be restored/);assert.equal(failed.button('Download saved answers').hidden,false);
    console.log('Remote draft recovery passed: deferred verified selection, no pending-save overwrite and preserved recovery after failed lookup.');
})().catch(error=>{console.error(error);process.exitCode=1;});
