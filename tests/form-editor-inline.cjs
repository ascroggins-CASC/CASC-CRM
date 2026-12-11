const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
let document;
class Element {
    constructor(tag) { this.tagName=tag.toUpperCase(); this.children=[]; this.dataset={}; this.attributes={}; this.listeners={}; this.value=''; this.textContent=''; this.className=''; this.selectionStart=null; this.selectionEnd=null; this.namespaceURI='svg'; }
    get classList() { return {contains: name=>this.className.split(' ').includes(name),add: name=>{this.className+=' '+name;},remove: name=>{this.className=this.className.split(' ').filter(c=>c!==name).join(' ');}}; }
    appendChild(node) { node.remove(); this.children.push(node); node.parent=this; return node; }
    append(...nodes) { nodes.forEach(n=>this.appendChild(n)); }
    prepend(node) { node.remove(); this.children.unshift(node); node.parent=this; }
    remove() { if(this.parent) { this.parent.children=this.parent.children.filter(n=>n!==this); this.parent=null; } }
    replaceChildren(...nodes) { this.children.forEach(n=>n.parent=null); this.children=[]; this.append(...nodes); }
    contains(node) { return node===this || this.children.some(n=>n.contains(node)); }
    get isConnected() { return this===document.body || !!this.parent?.isConnected; }
    setAttribute(name,value) { this.attributes[name]=String(value); }
    getAttribute(name) { return this.attributes[name] ?? null; }
    querySelectorAll(selector) {
        const selectors = selector.split(',').map(part => part.trim());
        const match = node => selectors.some(part => part.startsWith('.') ? node.classList.contains(part.slice(1))
            : part.startsWith('[') ? part === '[data-add-field]' && 'addField' in node.dataset : node.tagName === part.toUpperCase());
        return this.children.flatMap(node => [...(match(node) ? [node] : []), ...node.querySelectorAll(selector)]);
    }
    querySelector(selector) { return this.querySelectorAll(selector)[0] ?? null; }
    addEventListener(name,fn) { (this.listeners[name] ||= []).push(fn); }
    dispatchEvent(event) {
        for (const listener of this.listeners[event.type] || []) listener.call(this, event);
        return true;
    }
    async fire(name) { for(const fn of this.listeners[name] || []) await fn.call(this,{preventDefault(){},defaultPrevented:false}); }
    focus() { document.activeElement=this; }
    setSelectionRange(start,end) { this.selectionStart=start; this.selectionEnd=end; }
    reportValidity() { return true; }
    showModal() { this.open=true; }
    close() { this.open=false; }
    after(...nodes) { if (!this.parent) return; const parent=this.parent, index=parent.children.indexOf(this); nodes.forEach(n=>n.remove()); parent.children.splice(index+1,0,...nodes); nodes.forEach(n=>n.parent=parent); }
}
document={body:new Element('body'),activeElement:null,createElement:tag=>new Element(tag),createElementNS:(_,tag)=>new Element(tag),createTextNode:text=>Object.assign(new Element('text'),{textContent:text}),querySelectorAll:s=>document.body.querySelectorAll(s),querySelector:s=>document.body.querySelector(s),getElementById:id=>{const walk=n=>n.id===id?n:n.children.map(walk).find(Boolean);return walk(document.body)??null;}};
function node(tag,id,parent=document.body) { const n=new Element(tag); n.id=id; parent.appendChild(n); return n; }
const root=node('div','form-editor'); root.dataset={inlineEditor:'true',recordLabel:'applications',saveUrl:'local',csrf:'synthetic'};
const canvas=node('div','builder-fields',root);
const parking=node('div','parking',root); parking.hidden=true;
node('div','field-settings',parking); node('p','inspector-description',parking);
for(const id of ['undo-form','preview-form','save-form','close-preview']) node('button',id);
for(const id of ['form-save-state','field-count','demo-feedback','preview-title']) node('p',id);
for(const id of ['form-name','form-description','first-step-title']) node('input',id);
node('dialog','form-preview'); node('form','preview-fields');
node('dialog','group-move-dialog'); node('p','group-move-description');
for (const id of ['cancel-group-move','keep-question-in-group','move-question-out-of-group']) node('button',id);
node('dialog','leave-form-dialog'); node('p','leave-form-status');
for (const id of ['keep-editing-form','discard-form-and-leave','save-form-and-leave']) node('button',id);
const add=node('button','add',root); add.dataset.addField='text';
const addStep=node('button','step',root); addStep.dataset.addField='step';
const initial={name:'Synthetic form',description:'',revision:1,firstStep:'Details',fields:[{id:'question',type:'text',label:'Original question',help:'',required:false,options:[]}]};
node('script','application-schema').textContent=JSON.stringify(initial);
node('script','form-core-fields').textContent=JSON.stringify({head:[],tail:[]});
const sharedChoices=[{code:'Z',label:'Zebra',active:true,description:''},{code:'A',label:'Alpha',active:true,description:''}];
node('script','validation-list-catalog').textContent=JSON.stringify([{id:'shared',name:'Shared list',source:'local',revision:1,description:'',items:[],deferred:true,activeCount:2},{id:'retired',name:'Retired list',source:'local',revision:1,description:'',items:[],deferred:true,activeCount:2,disabled:true}]);
class FormDataMock { constructor(){this.values={};} set(k,v){this.values[k]=v;} }
let sent,stepsInitialized=false,failSave=false,listRequests=0,customization,customizeOpened;
const windowListeners={}, location={href:'http://127.0.0.1:8000/?page=application-form&id=synthetic',assign(url){this.last=url;}};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../public/static/js/form-editor.js'),'utf8'),{document,window:{location,crypto:require('node:crypto').webcrypto,addEventListener(name,fn){(windowListeners[name]??=[]).push(fn);},CrmFormSteps:{init(){stepsInitialized=true;}},CrmChoiceCustomizer:{create(settings){customization=settings;return {open(field,list){customizeOpened={field,list};}};}}},FormData:FormDataMock,fetch:async(url,{body})=>{
    if(body.values.action==='editor-list-choices') {
        listRequests++;assert.deepEqual(JSON.parse(body.values.lists),[{id:'shared',revision:1}]);
        return {ok:true,json:async()=>({lists:[{id:'shared',name:'Shared list',source:'local',revision:1,description:'',items:sharedChoices,deferred:false,activeCount:2}]})};
    }
    if(failSave)return {ok:false,json:async()=>({error:'Synthetic save failure'})};
    sent=JSON.parse(body.values.schema); const resolved=JSON.parse(JSON.stringify(sent));
    resolved.fields.forEach(field=>{if(field.listId){field.optionDetails=sharedChoices;field.options=sharedChoices.map(item=>item.code);}});
    return {ok:true,json:async()=>({schema:{...resolved,revision:2},message:'Saved'})};
},Uint32Array,URL,CustomEvent:class { constructor(type, options) { this.type=type; this.detail=options.detail; } }});
const get=id=>document.getElementById(id);
(async()=>{
    assert.ok(canvas.children[0].contains(get('field-settings')),'Selected question does not own its controls');
    const label=get('setting-label'); label.focus();
    for(const value of ['New','New question','New question title']) { label.value=value; label.setSelectionRange(value.length,value.length); await label.fire('input'); assert.equal(document.activeElement,label); assert.equal(label.selectionStart,value.length); assert.ok(label.isConnected); }
    await add.fire('click'); assert.equal(canvas.children.length,2); assert.equal(document.activeElement,get('setting-label'));
    await get('undo-form').fire('click'); assert.equal(canvas.children.length,1); assert.equal(get('setting-label').value,'New question title');
    get('setting-type').value='select'; await get('setting-type').fire('change');
    const choiceSettings=get('field-settings').querySelector('.builder-choice-settings');
    assert.ok(choiceSettings.contains(get('setting-choice-order')) && !choiceSettings.open,'Choice ordering should start collapsed');
    assert.equal(get('setting-choice-source').children.some(option=>option.value==='retired'),false,'Disabled lists should not be offered to new questions');
    get('setting-choice-source').value='shared'; await get('setting-choice-source').fire('change');
    assert.equal(listRequests,0,'Choosing a list unnecessarily loaded its choices');
    assert.equal(get('setting-options'),null,'Linked choices became manually editable');
    await get('customize-field-choices').fire('click');
    assert.equal(customizeOpened.list.id,'shared');
    assert.equal(customization.apply('question','shared',['Z']),'');
    assert.deepEqual(Array.from(customizeOpened.field.excludedChoices),['Z']);
    await get('undo-form').fire('click');
    await get('customize-field-choices').fire('click');
    assert.equal(customizeOpened.field.excludedChoices,undefined,'Undo must restore the full shared list');
    assert.equal(get('setting-field-group'),null);
    assert.equal(document.querySelectorAll('a').some(link=>link.textContent==='Manage validation lists'),false);
    get('setting-required').checked=true; await get('setting-required').fire('change');
    await addStep.fire('click'); assert.equal(get('setting-label').value,'Step 2');
    const move=canvas.children[1].querySelectorAll('button').find(n=>n.title?.startsWith('Move ') && n.title.endsWith(' up'));
    await move.fire('click'); assert.equal(document.activeElement,get('setting-label'));
    const remove=canvas.children[0].querySelectorAll('button').find(n=>n.title?.startsWith('Remove '));
    await remove.fire('click'); assert.equal(canvas.children.length,1);
    await get('save-form').fire('click'); assert.equal(sent.fields[0].label,'New question title'); assert.equal(sent.fields[0].listId,'shared'); assert.equal(sent.fields[0].required,true); assert.deepEqual(sent.fields[0].options,[]);
    await get('preview-form').fire('click'); assert.equal(get('form-preview').open,true); assert.equal(stepsInitialized,true);
    assert.equal(listRequests,1,'Preview did not load deferred choices on demand');
    assert.deepEqual(Array.from(get('preview-fields').querySelector('select').children, option=>option.textContent),['Choose an option','Alpha','Zebra']);

    get('setting-type').value='radio';await get('setting-type').fire('change');
    get('setting-branching').checked=true;await get('setting-branching').fire('change');
    assert.equal(canvas.querySelector('.builder-answer-composer').dataset.branchAnswer,'Z','Other-answer box lost its stable code');
    await get('add-branch-question').fire('click');
    assert.equal(get('setting-branch-question'),null,'Follow-up still has separate visibility controls');
    get('setting-required').checked=true;await get('setting-required').fire('change');
    await get('save-form').fire('click');
    assert.deepEqual(sent.fields[1].showWhen,{field:'question',operator:'equals',value:'Z'});
    await get('preview-form').fire('click');
    assert.ok(get('preview-fields').querySelectorAll('div').some(node=>node.dataset.branchRule===JSON.stringify(sent.fields[1].showWhen)),'Preview lost branching metadata');
    const removeBranch=canvas.querySelector('.builder-branch-grid').querySelectorAll('button').find(n=>n.title?.startsWith('Remove '));await removeBranch.fire('click');

    const removeLast=canvas.children[0].querySelectorAll('button').find(n=>n.title?.startsWith('Remove '));
    await removeLast.fire('click'); assert.equal(document.activeElement,add);
    await add.fire('click'); assert.ok(get('setting-label').isConnected,'Could not add after removing all questions');
    assert.equal(get('setting-width'),null,'Width dropdown was not removed');
    assert.equal(get('setting-start-row'),null,'Manual row checkbox was not removed');
    const header=canvas.children[0].children[0];
    assert.ok(header.children[0].contains(get('setting-required')),'Required checkbox is not at the left of the card header');
    assert.equal(header.children[0].children[1].textContent,'Required Field?');
    assert.equal(get('add-question-beside').title,'Add column');
    assert.equal(get('add-question-beside').children[0].tagName,'SVG');
    assert.ok(canvas.children[0].children[0].contains(get('add-question-beside')),'Add column is not at the top of the card');
    assert.equal(get('field-settings').contains(get('add-question-beside')),false,'Column button remained inside settings');
    const shrink=get('toggle-question-width');
    assert.equal(shrink.title,'Half width');
    await shrink.fire('click');
    assert.ok(canvas.children[0].classList.contains('form-field-half'),'Half width did not shrink the question');
    const expand=get('toggle-question-width');
    assert.equal(expand.title,'Full width');
    assert.notEqual(expand.querySelector('path').getAttribute('d'),shrink.querySelector('path').getAttribute('d'),'Width actions use the same icon');
    assert.equal(document.activeElement,expand,'Width toggle lost keyboard focus');
    await expand.fire('click');
    assert.ok(!canvas.children[0].classList.contains('form-field-half'),'Full width did not expand the question');
    assert.equal(canvas.children.length,1,'Toggling width added a question');
    await get('add-question-beside').fire('click');
    assert.equal(canvas.children.length,2);
    assert.ok(canvas.children.every(card=>card.classList.contains('form-field-half')),'Beside action did not create two half widths');
    assert.ok(canvas.children[0].classList.contains('form-field-row-start'),'Beside action did not start a paired row');
    assert.equal(canvas.querySelectorAll('.builder-column-button').length,0,'Completed two-column row still offers Add column');
    assert.equal(canvas.querySelectorAll('.builder-width-toggle').length,0,'Paired questions still offer the width toggle');
    const rightMove=direction=>canvas.children[1].querySelectorAll('button').find(button=>button.title?.endsWith(' '+direction));
    await rightMove('up').fire('click');
    assert.ok(canvas.children[0].classList.contains('is-selected') && canvas.children[0].classList.contains('form-field-row-start'),'Moving the right question up did not swap columns');
    assert.ok(!canvas.children[1].classList.contains('form-field-row-start'),'Swapping columns split the row');
    await get('undo-form').fire('click');
    assert.equal(rightMove('down').disabled,true,'Down was available at the end of the form');
    await add.fire('click');
    await rightMove('down').fire('click');
    assert.ok(canvas.children[1].classList.contains('form-field-half'),'The second position lost its half width');
    assert.ok(canvas.children[2].classList.contains('is-selected') && !canvas.children[2].classList.contains('form-field-half'),'The full-width card did not count as one position');
    await get('undo-form').fire('click');
    await get('undo-form').fire('click');
    get('setting-type').value='select'; await get('setting-type').fire('change');
    assert.equal(get('setting-searchable'),null,'Small dropdowns still expose the redundant search toggle');
    get('setting-choice-order').value='code'; await get('setting-choice-order').fire('change');
    await get('save-form').fire('click');
    assert.equal(sent.fields[1].width,'half'); assert.equal(sent.fields[0].startRow,true); assert.equal(sent.fields[1].choiceOrder,'code');
    await get('preview-form').fire('click');
    assert.ok(!get('preview-fields').querySelectorAll('input').some(n=>n.dataset.choiceSearch),'Small dropdown preview still adds a separate search field');
    // Build both answer paths from the controlling question, then keep two columns inside a branch.
    assert.equal(get('setting-branching'),null,'Dropdown still offers the branching checkbox');
    get('setting-type').value='checkbox';await get('setting-type').fire('change');
    assert.ok(get('setting-branching'),'Checkbox field does not offer branching');
    assert.ok(get('setting-type').children.some(option => option.value === 'branching' && option.textContent === 'Branching question'));
    get('setting-type').value='branching'; await get('setting-type').fire('change');
    assert.ok(get('setting-branching').checked, 'Selecting Branching question did not enable branching');
    assert.equal(get('setting-options').value, 'Yes\nNo');
    assert.ok(get('setting-type').children.find(option => option.value === 'branching').selected);
    const branchParentId=sent.fields[1].id;
    const branchBlock=canvas.querySelector('.builder-branch-block');
    assert.equal(branchBlock.querySelector('.builder-field').querySelector('.builder-branch-card-label').textContent,'Branching Question');
    assert.equal(canvas.querySelectorAll('.builder-branch-group').length,1,'Empty follow-up group was not shown');
    assert.equal(get('setting-followup-answer'),null,'Unused-answer box still has a dropdown');
    assert.equal(canvas.querySelector('.builder-answer-composer').querySelector('.builder-branch-title').textContent,'If answer is No');
    const composer=canvas.querySelector('.builder-answer-composer');
    assert.equal(branchBlock.children[2],canvas.querySelector('.builder-branch-group'),'Follow-ups are outside the branching question box');
    assert.equal(branchBlock.children[3],composer,'Other-answer controls are outside the branching question box');
    assert.equal(get('field-settings').contains(composer),false,'Other-answer controls remained inside parent settings');
    assert.equal(get('field-settings').querySelectorAll('.builder-branch-settings').length,0,'Advanced visibility controls remain in the editor');
    const panelOrder = () => canvas.querySelector('.builder-branch-block').children.map(node => node.dataset.branchAnswer).filter(Boolean);
    await composer.querySelector('button').fire('click');
    assert.deepEqual(panelOrder(), ['Yes', 'No'], 'The populated No panel was put ahead of an empty Yes panel');
    assert.equal(canvas.querySelector('.builder-branch-group').dataset.branchAnswer, 'No');
    await canvas.querySelector('.builder-branch-block').querySelector('.builder-field-select').fire('click');
    get('setting-options').value = 'Same address\nDifferent address';
    await get('setting-options').fire('change');
    assert.deepEqual(panelOrder(), ['Same address', 'Different address']);
    assert.equal(canvas.querySelector('.builder-branch-group').dataset.branchAnswer, 'Different address', 'Renaming removed the branch rule');
    get('setting-options').value = 'Same address';
    await get('setting-options').fire('change');
    assert.equal(get('setting-options').value, 'Same address\nDifferent address', 'A choice with a follow-up was removed');
    await get('undo-form').fire('click');
    await get('undo-form').fire('click');
    await canvas.querySelector('.builder-add-followup').fire('click');
    assert.equal(canvas.querySelectorAll('.builder-branch-group').length,1);
    assert.equal(canvas.querySelectorAll('.builder-branch-summary').length,0,'Nested questions repeated the full visibility rule');
    await get('add-question-beside').fire('click');
    const nestedCards=canvas.querySelectorAll('.builder-branch-grid')[0].querySelectorAll('.builder-field');
    assert.equal(nestedCards.length,2);assert.ok(nestedCards.every(card=>card.classList.contains('form-field-half')));
    assert.ok(nestedCards.every(card=>!card.querySelector('.builder-column-button')),'Paired follow-ups still suggest adding a third column');
    assert.ok(nestedCards.every(card=>!card.querySelector('.builder-width-toggle')),'Paired follow-ups still offer the width toggle');
    await nestedCards[1].querySelectorAll('button').find(n=>n.title?.startsWith('Remove ')).fire('click');
    assert.ok(canvas.querySelectorAll('.builder-branch-grid')[0].querySelector('.builder-column-button'),'Removing a column did not restore Add column');
    assert.equal(canvas.querySelectorAll('.builder-branch-grid')[0].querySelector('.builder-width-toggle').title,'Full width','Removing a column did not restore the width toggle');
    await get('undo-form').fire('click');
    assert.equal(canvas.querySelectorAll('.builder-branch-grid')[0].querySelector('.builder-column-button'),null,'Undo did not restore the completed row');
    await canvas.querySelector('.builder-branch-block').querySelector('.builder-field-select').fire('click');
    await get('add-branch-question').fire('click');
    assert.equal(canvas.querySelectorAll('.builder-branch-group').length,2,'No path did not get its own group');
    const answerGroups=canvas.querySelectorAll('.builder-branch-group');
    assert.ok(answerGroups.every(group=>canvas.querySelector('.builder-branch-block').contains(group)),'Saved answer groups are in separate boxes');
    assert.ok(answerGroups[0].classList.contains('branch-tone-0') && answerGroups[1].classList.contains('branch-tone-1'),'Yes and No groups do not have distinct colors');
    assert.ok(answerGroups[0].classList.contains('builder-branch-affirmative') && !answerGroups[1].classList.contains('builder-branch-affirmative'),'The affirmative color should apply only to Yes');
    await get('save-form').fire('click');
    assert.equal(sent.fields[1].type, 'radio');
    assert.equal(sent.fields[1].branching,true);
    await canvas.querySelector('.builder-branch-block').querySelector('.builder-field-select').fire('click');
    assert.equal(get('add-question-beside'), null, 'Branch parent still offers to add a column through its follow-ups');
    await add.fire('click');
    assert.equal(canvas.querySelectorAll('.builder-branch-block').length, 1, 'Adding a question split the branch block');
    assert.ok(canvas.children.at(-1).classList.contains('is-selected'), 'The new question did not land below the branch');
    await get('undo-form').fire('click');
    await canvas.querySelector('.builder-branch-grid').querySelector('.builder-field-select').fire('click');
    await add.fire('click');
    assert.equal(canvas.querySelectorAll('.builder-branch-block').length, 1, 'Adding from inside a branch split it');
    assert.ok(canvas.children.at(-1).classList.contains('is-selected'), 'Adding from a follow-up did not leave the branch');
    await get('undo-form').fire('click');
    const addAfterBranch = canvas.querySelector('.builder-branch-block').querySelectorAll('button')
        .find(button => button.title === 'Add question after ' + sent.fields[1].label);
    await addAfterBranch.fire('click');
    assert.ok(canvas.children.at(-1).classList.contains('is-selected'), 'The branch header inserted in the wrong place');
    await get('undo-form').fire('click');
    assert.deepEqual(sent.fields.slice(2).map(f=>f.showWhen),[
        {field:branchParentId,operator:'equals',value:'Yes'},
        {field:branchParentId,operator:'equals',value:'Yes'},
        {field:branchParentId,operator:'equals',value:'No'}
    ]);
    await get('preview-form').fire('click');
    assert.ok(get('preview-fields').querySelectorAll('div').some(n=>n.dataset.branchRule===JSON.stringify(sent.fields[4].showWhen)),'No branch was lost in preview');
    await canvas.querySelector('.builder-branch-block').querySelector('.builder-field-select').fire('click');
    get('setting-branching').checked=false;await get('setting-branching').fire('change');
    assert.equal(canvas.children[1].querySelector('.builder-branch-card-label'),null,'Disabled branching retained the heading');
    assert.equal(canvas.querySelector('.builder-branch-block'),null,'Disabled branching retained the group box');
    assert.equal(canvas.querySelectorAll('.builder-branch-group').length,0,'Turning off branching did not release the follow-up questions');
    assert.equal(canvas.children.length,5,'Turning off branching deleted questions');
    await get('undo-form').fire('click');
    assert.equal(canvas.querySelectorAll('.builder-branch-group').length,2,'Undo did not restore branching groups');
    const moveBranchUp=get('move-group-up-'+branchParentId);
    await moveBranchUp.fire('click');
    assert.ok(canvas.children[0].classList.contains('builder-branch-block'),'Group move did not move the entire branch up');
    assert.equal(canvas.children[0].querySelectorAll('.builder-branch-group').length,2,'Group move left follow-ups behind');
    await get('undo-form').fire('click');
    const preceding=canvas.children[0];
    await preceding.querySelectorAll('button').find(button=>button.title?.startsWith('Move ') && button.title.endsWith(' down')).fire('click');
    assert.ok(canvas.children[0].classList.contains('builder-branch-block'),'The preceding question did not move past the whole group');
    assert.equal(canvas.children[0].querySelectorAll('.builder-branch-group').length,2,'Moving a question split the branch');
    await get('undo-form').fire('click');
    const lastFollowUp=canvas.querySelectorAll('.builder-branch-grid').at(-1).querySelector('.builder-field');
    await lastFollowUp.querySelectorAll('button').find(button=>button.title?.startsWith('Move ') && button.title.endsWith(' down')).fire('click');
    assert.equal(get('group-move-dialog').open,true,'The last follow-up did not offer to move out');
    await get('move-question-out-of-group').fire('click');
    assert.ok(canvas.children.at(-1).classList.contains('builder-field'),'The question did not move below the branch');
    await get('undo-form').fire('click');
    await get('save-form').fire('click');
    function navigate(extra={}) {
        let prevented=false;
        const link={href:'http://127.0.0.1:8000/?page=validation-lists',target:'',hasAttribute(){return false;}};
        const event={defaultPrevented:false,button:0,target:{closest(){return link;}},preventDefault(){prevented=true;},...extra};
        windowListeners.click.forEach(fn=>fn(event));return prevented;
    }
    assert.equal(navigate(),false,'Saved editor blocked navigation');
    get('form-name').value='Unsaved navigation test';await get('form-name').fire('input');
    assert.equal(navigate({ctrlKey:true}),false,'Opening a new tab was intercepted');
    assert.equal(navigate(),true);assert.equal(get('leave-form-dialog').open,true);
    await get('keep-editing-form').fire('click');assert.equal(get('leave-form-dialog').open,false);assert.equal(location.last,undefined);
    assert.equal(navigate(),true);failSave=true;await get('save-form-and-leave').fire('click');
    assert.equal(location.last,undefined,'Failed save discarded edits');assert.equal(get('leave-form-status').textContent,'Synthetic save failure');
    failSave=false;await get('save-form-and-leave').fire('click');assert.match(location.last,/page=validation-lists/);assert.equal(get('leave-form-dialog').open,false);
    location.last=undefined;get('form-name').value='Discard test';await get('form-name').fire('input');navigate();await get('discard-form-and-leave').fire('click');
    assert.match(location.last,/page=validation-lists/);let unloadBlocked=false;windowListeners.beforeunload.forEach(fn=>fn({preventDefault(){unloadBlocked=true;}}));assert.equal(unloadBlocked,false,'Confirmed leave was trapped by the browser guard');
    console.log('Inline form editor passed: control placement, typing/caret, adding, undo, types, shared choices, required fields, reordering, deletion, saving, and preview.');
})().catch(error=>{console.error(error);process.exitCode=1;});
