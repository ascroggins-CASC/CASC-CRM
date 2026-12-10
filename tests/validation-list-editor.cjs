// Exercise source switching without a browser or third-party DOM library.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const code = fs.readFileSync(require('node:path').join(__dirname, '../public/static/js/validation-lists.js'), 'utf8');
function node() {
    return {children: [], listeners: {}, dataset: {}, value: '', hidden: false, disabled: false,
        appendChild(child) { this.children.push(child); }, replaceChildren() { this.children = []; },
        setAttribute() {}, focus() {}, addEventListener(type, listener) { this.listeners[type] = listener; },
        querySelector() { return this.children.flatMap(child => child.children || []).find(child => child.type === 'text'); },
        get lastElementChild() { return this.children.at(-1); }};
}
function setup(source, id, usedCodes = [], runtime = {}) {
    const list = {id, source, revision: 1, usedCodes, items: [{code: 'ONE', label: 'Original choice', description: 'Original help', active: true}]};
    if (runtime.items) { list.items = runtime.items; }
    if (runtime.paged) { list.paged=true; list.pagination={page:1,pages:3,matches:120,total:120}; list.syncedAt='synthetic'; }
    const elements = Object.fromEntries(['validation-list-form', 'validation-list-data', 'validation-list-items', 'list-source', 'save-list', 'list-save-state', 'api-resource-field', 'api-readonly-note', 'add-list-choice', 'no-list-choices', 'list-error', 'list-name', 'list-description', 'api-resource','load-api-choices'].map(id => [id, Object.assign(node(), {id})]));
    elements['validation-list-form'].querySelectorAll = () => [elements['list-name'],elements['api-resource'],elements['add-list-choice']];
    for(const id of ['list-choice-pager','list-choice-count','list-choice-search','list-choice-page-status','list-choice-previous','list-choice-next']) elements[id]=node();
    elements['validation-list-data'].textContent = JSON.stringify(list); elements['list-source'].value = source;
    elements['api-connection'] = Object.assign(node(), {value:'ethos-default',selectedOptions:[{dataset:{sis:'colleague'}}]});
    for (const id of ['open-list-csv','cancel-list-csv','list-csv-import','list-csv-file','list-csv-status','list-csv-add',
        'list-csv-mapping','list-csv-columns','list-csv-rows','api-connection-field','api-import-status']) elements[id]=node();
    const csvDialog=elements['list-csv-import'];
    csvDialog.showModal=()=>{csvDialog.open=true;};
    csvDialog.close=()=>{csvDialog.open=false;};
    const events = {};
    const leaveLink = Object.assign(node(), {href:'./?page=validation-lists'});
    if (runtime.leave) {
        const dialog = elements['validation-list-leave'] = node();
        dialog.showModal = () => { dialog.open = true; };
        const form = elements['validation-list-form'];
        form.reportValidity = () => true;
        form.requestSubmit = submitter => {
            events.save = form.listeners.submit({submitter, preventDefault(){}});
        };
    }
    vm.runInNewContext(code, {setTimeout,clearTimeout,document: {getElementById: id => elements[id], createElement: () => node(), querySelectorAll: () => [leaveLink]}, window: {addEventListener: (type, listener) => { events[type] = listener; },location:{assign:url=>{events.location=url;}}}, fetch:runtime.fetch, FormData: class { constructor(){this.values={};}set(key,value){this.values[key]=value;} }});
    return {elements, events, leaveLink, select(value) { elements['list-source'].value = value; elements['list-source'].listeners.change(); }, label() { return elements['validation-list-items'].children[0].children[1].children[0]; }};
}
const alphabetical = setup('local', 'custom', [], {items:[{code:'Z',label:'Zulu',description:'Zulu help',active:true},{code:'A',label:'Alpha',description:'Alpha help',active:true}]});
assert.equal(alphabetical.label().value,'Alpha');
assert.equal(alphabetical.elements['validation-list-items'].children[0].children[2].children[0].value,'Alpha help');
alphabetical.elements['validation-list-items'].children[0].children[4].children[0].listeners.click();
assert.equal(alphabetical.label().value,'Zulu','Removal used display position instead of source identity');
const customDirectory = setup('local', 'custom', [], {items:Array.from({length:51}, (_, index) => ({
    code:'CHOICE-' + (index + 1), label:'Option ' + (index + 1), description:'', active:true
}))});
const local = customDirectory.elements;
assert.equal(local['list-choice-count'].textContent, '51 choices');
assert.equal(local['validation-list-items'].children.length, 50);
local['list-choice-next'].listeners.click();
assert.equal(customDirectory.label().value, 'Option 51');
local['list-choice-search'].value = 'choice-51';
local['list-choice-search'].listeners.input();
assert.equal(local['list-choice-page-status'].textContent, 'Showing 1–1 of 1');
assert.equal(local['list-choice-count'].textContent, '51 choices');
local['add-list-choice'].listeners.click();
assert.equal(local['list-choice-search'].value, '');
assert.equal(local['list-choice-count'].textContent, '52 choices');
assert.equal(local['validation-list-items'].lastElementChild.querySelector('input').value, '');
const api = setup('api', 'terms');
api.select('local');
api.label().value = 'Custom draft label'; api.label().listeners.input();
api.elements['add-list-choice'].listeners.click();
assert.equal(api.elements['validation-list-items'].children.length, 2);
api.select('api');
assert.equal(api.elements['list-source'].value, 'api');
assert.equal(api.label().value, 'Original choice');
assert.equal(api.label().readOnly, true);
assert.equal(api.elements['list-error'].hidden, true);
api.select('local');
assert.equal(api.label().value, 'Custom draft label');
assert.equal(api.label().readOnly, false);
assert.equal(api.elements['validation-list-items'].children.length, 2);
assert.equal(api.events.beforeunload, undefined, 'Navigation was blocked');
const custom = setup('local', 'custom-list');
custom.label().value = 'Edited custom choice'; custom.label().listeners.input();
custom.select('api');
assert.equal(custom.label().value, 'Edited custom choice');
custom.select('local');
assert.equal(custom.label().value, 'Edited custom choice');
console.log('Source switching passed: no save-first gate, retained drafts, API baseline protection, and unblocked navigation.');
const unused = setup('local', 'unused-list');
const unusedRemove = unused.elements['validation-list-items'].children[0].children[4].children[0];
assert.equal(unusedRemove.disabled, false, 'Saved unused code cannot be removed');
unusedRemove.listeners.click();
assert.equal(unused.elements['validation-list-items'].children.length, 0);
const used = setup('local', 'used-list', ['one']);
const usedActions = used.elements['validation-list-items'].children[0].children[4].children[0];
assert.equal(usedActions.children[0].disabled, true, 'Used code can be removed');
assert.match(usedActions.children[1].textContent, /Used/);
const protectedApi = setup('api', 'api-list');
assert.equal(protectedApi.elements['validation-list-items'].children[0].children[4].children[0].children[0].disabled, true);
protectedApi.select('local');
assert.equal(protectedApi.elements['validation-list-items'].children[0].children[4].children[0].disabled, false, 'Unused API code not removable after selecting Custom');
console.log('Choice removal controls passed: saved unused codes removable, used/API choices protected, and source switching respected.');
(async()=>{
    var csvItems = [{code:'001',label:'CSV choice',description:'',active:true}];
    var headings = ['School name','School ID','Unused'];
    const csvFile = {};
    const csv = setup('local','custom',[],{fetch:async (url, options) => {
        assert.equal(options.body.values.action,'read-list-csv');
        assert.equal(options.body.values.choices_csv,csvFile);
        const mapping = options.body.values.column_mapping;
        if (!mapping) { return {ok:true,json:async()=>({columns:headings,rows:[['Example','001','extra'],['Another','002',''],['Third','003',''],['Fourth','004',''],['Fifth','005','']]})}; }
        assert.deepEqual(JSON.parse(mapping),{code:1,label:0,description:null});
        return {ok:true,json:async()=>({items:csvItems})};
    }});
    const csvElements = csv.elements;
    const openCsv = async () => {
        csvElements['open-list-csv'].listeners.click();
        csvElements['list-csv-file'].files = [csvFile];
        await csvElements['list-csv-file'].listeners.change();
    };
    const column = index => csvElements['list-csv-columns'].children[index].children[0];
    const assign = (index, role) => {
        const select = column(index);
        select.value = role;
        select.listeners.change();
    };
    await openCsv();
    assert.equal(csvElements['list-csv-import'].open,true);
    assert.equal(csvElements['list-csv-mapping'].hidden,false);
    assert.equal(csvElements['list-csv-add'].disabled,true);
    assert.equal(csvElements['list-csv-columns'].children[1].children[1].textContent,'School ID');
    assert.equal(csvElements['list-csv-rows'].children.length,5);
    assert.equal(csvElements['list-csv-rows'].children[0].children[1].textContent,'001');
    assign(1,'code');
    assign(0,'label');
    assert.equal(csvElements['list-csv-add'].disabled,false);
    assign(2,'code');
    assert.equal(csvElements['list-csv-add'].disabled,true);
    assert.match(csvElements['list-csv-status'].textContent,/only once/);
    assign(2,'');
    await csvElements['list-csv-add'].listeners.click();
    assert.equal(csvElements['validation-list-items'].children.length,2);
    assert.equal(csvElements['list-csv-import'].open,false);
    assert.match(csvElements['list-save-state'].textContent,/save the list/);
    assert.equal(csv.events.location,undefined);

    headings = ['label','code','description'];
    csvItems = [{code:'one',label:'Duplicate',description:'',active:true}];
    await openCsv();
    assert.equal(column(1).value,'code');
    assert.equal(column(0).value,'label');
    assert.equal(column(2).value,'description');
    assign(2,'');
    await csvElements['list-csv-add'].listeners.click();
    assert.equal(csvElements['validation-list-items'].children.length,2);
    assert.match(csvElements['list-csv-status'].textContent,/already in the list/);
    csvElements['cancel-list-csv'].listeners.click();
    csv.select('api');
    assert.equal(csvElements['open-list-csv'].hidden,true);
    console.log('CSV choices passed: dialog, custom column mapping, template defaults, review before save, and duplicate protection.');

    let finish, calls=0, payload;
    const loading=setup('api','terms',[],{fetch:async(url,options)=>{
        calls++;payload=options.body.values;
        if(calls===1)return new Promise(resolve=>{finish=resolve;});
        return {ok:true,json:async()=>({url:'?page=validation-list-edit&id=terms&imported=1#validation-list-choices'})};
    }});
    const e=loading.elements,button=e['load-api-choices'],form=e['validation-list-form'];
    assert.equal(button.hidden,false);assert.equal(custom.elements['load-api-choices'].hidden,true);
    e['list-name'].value='Colleges';e['api-resource'].value='educational-institutions';
    form.dataset.apiSourceCount='49129';
    form.dataset.apiMapping=JSON.stringify({code:'/code',label:'/title',description:'',active:'',activeValue:''});
    form.dataset.apiMappingError='Assign a choice code and a display label above the sample.';
    await form.listeners.submit({preventDefault(){},submitter:button});
    assert.equal(calls,0,'Incomplete API mapping submitted an import');
    assert.match(e['api-import-status'].textContent,/Assign a choice code/);
    delete form.dataset.apiMappingError;
    const description=e['validation-list-items'].children[0].children[2].children[0];description.value='Pending local help';description.listeners.input();
    const pending=form.listeners.submit({preventDefault(){},submitter:button});
    assert.equal(payload.action,'load-list-choices');
    assert.match(e['api-import-status'].textContent,/Large import in progress.*49,129 source records.*several minutes/);
    assert.equal(JSON.parse(payload.list).items[0].description,'Pending local help');
    assert.equal(JSON.parse(payload.list).mapping.label,'/title');
    assert.equal(button.disabled,true);assert.equal(e['list-name'].disabled,true);
    await form.listeners.submit({preventDefault(){},submitter:button});assert.equal(calls,1,'Duplicate load was sent');
    finish({ok:false,json:async()=>({error:'Synthetic API failure'})});await pending;
    assert.equal(button.disabled,false);assert.equal(e['list-name'].disabled,false);assert.equal(e['add-list-choice'].disabled,true);
    assert.equal(description.value,'Pending local help');assert.equal(e['list-error'].hidden,false);
    assert.equal(e['api-import-status'].textContent,'Synthetic API failure');
    await form.listeners.submit({preventDefault(){},submitter:button});
    assert.match(loading.events.location,/#validation-list-choices$/);
    console.log('Choice loading UI passed: current mappings/edits, duplicate protection, failure recovery, control states, and return to populated choices.');
    let posted;
    const pageRequests = [];
    const tick=()=>new Promise(resolve=>setImmediate(resolve));
    const directory=setup('api','schools',[],{paged:true,fetch:async(url,options)=>{
        const fields=options.body.values;
        if(fields.action==='list-choice-page') {
            pageRequests.push(fields);
            const second=fields.page==='2';
            return {ok:true,json:async()=>({page:Number(fields.page),pages:3,matches:120,total:120,revision:1,items:second ? [{code:'TWO',label:'Second school',description:'Second help',active:true}] : [{code:'ONE',label:'Original choice',description:'Original help',active:true}]})};
        }
        posted=JSON.parse(fields.list);return {ok:false,json:async()=>({error:'Synthetic save error'})};
    }});
    const d=directory.elements;
    assert.equal(d['list-source'].disabled,true);
    const firstHelp=d['validation-list-items'].children[0].children[2].children[0];firstHelp.value='Keep this across pages';firstHelp.listeners.input();
    d['list-choice-next'].listeners.click();await tick();await tick();
    assert.equal(directory.label().value,'Second school');
    const visible=d['validation-list-items'].children[0].children[3].children[0];visible.checked=false;visible.listeners.change();
    d['list-choice-previous'].listeners.click();await tick();await tick();
    assert.equal(d['validation-list-items'].children[0].children[2].children[0].value,'Keep this across pages');
    const pressEnter = (target, isInput, isComposing = false) => {
        let prevented = false;
        target.matches = () => isInput;
        d['validation-list-form'].listeners.keydown({
            key:'Enter', target, isComposing, preventDefault(){ prevented = true; }
        });
        return prevented;
    };
    const search = d['list-choice-search'];
    search.value='northwest';
    search.listeners.input();
    const priorRequests = pageRequests.length;
    assert.equal(pressEnter(search,true),true,'Enter could implicitly save the form');
    assert.equal(pageRequests.length,priorRequests+1,'Enter did not search immediately');
    assert.equal(pageRequests.at(-1).query,'northwest');
    assert.equal(pageRequests.at(-1).page,'1');
    assert.equal(posted,undefined,'Enter on search triggered a save');
    assert.equal(pressEnter(d['list-name'],true),true);
    assert.equal(pressEnter(d['list-name'],true,true),false,'The editor interrupted text composition');
    assert.equal(pressEnter(firstHelp,false),false,'Enter stopped inserting help-text line breaks');
    assert.equal(pressEnter(d['save-list'],false),false,'Enter stopped activating a focused Save list button');
    await tick();
    d['list-name'].value='Schools';d['api-resource'].value='educational-institutions';
    await d['validation-list-form'].listeners.submit({preventDefault(){},submitter:d['save-list']});
    assert.equal(posted.items,undefined,'Save posted a partial replacement list');
    assert.equal(posted.itemEdits.length,2);assert.equal(posted.itemEdits.find(e=>e.code==='TWO').active,false);
    assert.match(d['list-error'].textContent,/Synthetic save error/);
    console.log('Paged editing passed: retained edits across pages, bounded patch payload, source protection and failed-save recovery.');
})().catch(error=>{console.error(error);process.exitCode=1;});

(async () => {
    let saves = 0;
    const editor = setup('local', 'custom', [], {leave:true, fetch:async () => {
        saves++;
        return {ok:true,json:async()=>({url:'./?page=validation-list-edit&saved=1'})};
    }});
    const {elements, events, leaveLink} = editor;
    const dialog = elements['validation-list-leave'];
    const clickCancel = () => {
        let prevented = false;
        leaveLink.listeners.click({preventDefault(){prevented = true;}});
        return prevented;
    };
    const close = choice => {
        dialog.open = false;
        dialog.returnValue = choice;
        dialog.listeners.close();
    };
    assert.equal(clickCancel(), false, 'Clean Cancel should leave directly');
    elements['list-name'].value = 'Edited name';
    elements['list-name'].listeners.input();
    assert.equal(clickCancel(), true);
    assert.equal(dialog.open, true);
    close('keep');
    assert.equal(events.location, undefined);
    assert.equal(elements['list-name'].value, 'Edited name');
    assert.equal(clickCancel(), true);
    close('discard');
    assert.equal(events.location, leaveLink.href);
    assert.equal(saves, 0);
    delete events.location;
    assert.equal(clickCancel(), true);
    close('save');
    await events.save;
    assert.equal(saves, 1);
    assert.equal(events.location, leaveLink.href);
    console.log('Cancel checks passed: clean exit, keep editing, discard, and save before leaving.');
})().catch(error=>{console.error(error);process.exitCode=1;});
