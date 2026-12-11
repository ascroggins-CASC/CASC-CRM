const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');let document;
class Element {
    constructor(tag){this.tagName=tag.toUpperCase();this.children=[];this.dataset={};this.attributes={};this.listeners={};this.value='';this.textContent='';this.className='';this.classList={contains:n=>this.className.split(' ').includes(n),add:n=>{this.className+=' '+n;},remove:n=>{this.className=this.className.split(' ').filter(c=>c!==n).join(' ');}};}
    appendChild(n){n.remove();this.children.push(n);n.parent=this;return n;}append(...nodes){nodes.forEach(n=>this.appendChild(n));}prepend(n){n.remove();this.children.unshift(n);n.parent=this;}
    remove(){if(this.parent){this.parent.children=this.parent.children.filter(n=>n!==this);this.parent=null;}}
    replaceChildren(...nodes){this.children.forEach(n=>n.parent=null);this.children=[];this.append(...nodes);}
    contains(n){return n===this||this.children.some(c=>c.contains(n));}get isConnected(){return this===document.body||!!this.parent?.isConnected;}
    setAttribute(k,v){this.attributes[k]=String(v);}getAttribute(k){return this.attributes[k]??null;}
    querySelectorAll(selector){const match=n=>selector.startsWith('.')?n.classList.contains(selector.slice(1)):selector==='[data-add-field]'?'addField'in n.dataset:n.tagName===selector.toUpperCase();return this.children.flatMap(n=>[...(match(n)?[n]:[]),...n.querySelectorAll(selector)]);}
    querySelector(s){return this.querySelectorAll(s)[0]??null;}addEventListener(k,fn){(this.listeners[k]??=[]).push(fn);}
    async fire(k){for(const fn of this.listeners[k]||[])await fn.call(this,{preventDefault(){},defaultPrevented:false});}
    focus(){document.activeElement=this;}setSelectionRange(){}reportValidity(){return true;}showModal(){this.open=true;}close(){this.open=false;}
    after(...nodes){if(!this.parent)return;const parent=this.parent,index=parent.children.indexOf(this);nodes.forEach(n=>n.remove());parent.children.splice(index+1,0,...nodes);nodes.forEach(n=>n.parent=parent);}
}
document={body:new Element('body'),activeElement:null,createElement:t=>new Element(t),createElementNS:(_,t)=>new Element(t),createTextNode:t=>Object.assign(new Element('text'),{textContent:t}),querySelectorAll:s=>document.body.querySelectorAll(s),querySelector:s=>document.body.querySelector(s),getElementById:id=>{const find=n=>n.id===id?n:n.children.map(find).find(Boolean);return find(document.body)??null;}};
function node(tag,id,parent=document.body){const n=new Element(tag);n.id=id;parent.appendChild(n);return n;}
const root=node('div','form-editor');root.dataset={inlineEditor:'true',maxFields:'6',recordLabel:'applications',csrf:'test',saveUrl:'local'};
const canvas=node('div','builder-fields',root),parking=node('div','parking',root);node('div','field-settings',parking);node('p','inspector-description',parking);
for(const id of ['undo-form','preview-form','save-form','close-preview','add-field-group','add-address','close-field-group','cancel-field-group','insert-field-group'])node('button',id);
for(const id of ['form-save-state','field-count','demo-feedback','preview-title','field-group-title','field-group-intro','field-group-detail-title','field-group-description','field-group-context','field-group-status'])node('p',id);
for(const id of ['form-name','form-description','first-step-title','field-group-replace'])node('input',id);
for(const id of ['form-preview','field-group-dialog'])node('dialog',id);node('form','preview-fields');
node('dialog','group-move-dialog');node('p','group-move-description');
for(const id of ['cancel-group-move','keep-question-in-group','move-question-out-of-group'])node('button',id);
node('div','field-group-options');node('ul','field-group-preview');node('label','field-group-replace-label');
const add=node('button','add',root);add.dataset.addField='text';
const initial={name:'Group review',description:'',revision:1,firstStep:'Details',fields:[{id:'permanent_street',type:'text',label:'Existing street wording',help:'Keep this wording',required:false,options:[]}]};
const fields=['street','line2','city','state','postal','country'].map(slot=>({slot,legacyId:'permanent_'+slot,crm:'address.permanent.'+slot,target:'address.permanent.'+slot,allowedTypes:['text'],id:'',type:'text',label:slot,help:'',required:false,options:[],width:'half'}));
node('script','application-schema').textContent=JSON.stringify(initial);node('script','form-core-fields').textContent=JSON.stringify({head:[],tail:[]});node('script','validation-list-catalog').textContent='[]';
node('script','field-group-catalog').textContent=JSON.stringify({'permanent-address':{label:'Permanent address',description:'Address questions',fields},'emergency-contact':{label:'Emergency contact',description:'Contact questions',fields:[{slot:'phone',label:'Phone'}]}});
node('script','address-group-labels').textContent=JSON.stringify({'permanent-address':'Permanent address','mailing-address':'Mailing address'});
class Data{constructor(){this.values={};}set(k,v){this.values[k]=v;}}
let sent;const window={crypto:require('node:crypto').webcrypto,addEventListener(){},location:{href:'http://localhost/'},CrmFormSteps:{init(){}}};
const context=vm.createContext({window,document,Uint32Array,FormData:Data,URL,fetch:async(_,o)=>{sent=JSON.parse(o.body.values.schema);return {ok:true,json:async()=>({schema:{...sent,revision:2},message:'Saved'})};}});
const libraryEditor = process.argv.includes('--library-editor');
if (libraryEditor) {
    root.dataset.libraryEditor = 'true';
    document.getElementById('application-schema').textContent = JSON.stringify({...initial, fields:[
        {id:'school',type:'select',label:'High school',options:['Example high school'],width:'half'},
        {id:'start_year',type:'number',label:'Attended from year',options:[],width:'half'},
    ]});
}
vm.runInContext(fs.readFileSync('public/static/js/field-groups.js','utf8'),context);vm.runInContext(fs.readFileSync('public/static/js/form-editor.js','utf8'),context);
const get=id=>document.getElementById(id);
const questionCount=()=>canvas.querySelectorAll('.builder-field').length;
(async()=>{
    if (libraryEditor) {
        assert.equal(canvas.querySelectorAll('.builder-width-toggle').length, 2);
        await get('toggle-question-width').fire('click');
        assert.equal(canvas.children[0].classList.contains('form-field-half'), false);
        assert.equal(canvas.children[1].classList.contains('form-field-half'), true);
        await get('preview-form').fire('click');
        const previewFields = get('preview-fields').querySelectorAll('.application-field');
        assert.equal(previewFields[0].classList.contains('form-field-half'), false);
        assert.equal(previewFields[1].classList.contains('form-field-half'), true);
        await get('close-preview').fire('click');
        await get('undo-form').fire('click');
        assert.equal(canvas.children[0].classList.contains('form-field-half'), true);
        await get('toggle-question-width').fire('click');
        await get('save-form').fire('click');
        assert.equal(sent.fields[0].width ?? 'full', 'full');
        assert.equal(sent.fields[1].width, 'half');
        console.log('Field group width passed: toggling, preview, Undo, and save.');
        return;
    }
    await get('add-field-group').fire('click');assert.equal(get('field-group-dialog').open,true);assert.equal(get('field-group-replace-label').hidden,true,'Existing question can be replaced');assert.equal(get('insert-field-group').textContent,'Add 5 fields');
    assert.equal(get('field-group-options').children.length,2);
    await get('cancel-field-group').fire('click');assert.equal(questionCount(),1,'Cancel inserted questions');assert.equal(document.activeElement,get('add-field-group'));
    assert.equal(get('setting-field-group'),null,'Field Group should be available only in the side toolbar');
    await get('add-address').fire('click');assert.equal(get('field-group-title').textContent,'Add an address');assert.equal(get('field-group-options').children.length,1,'Address picker included a non-address group');
    await get('insert-field-group').fire('click');assert.equal(questionCount(),6,'Partial group did not insert only missing fields');assert.equal(get('field-group-dialog').open,false);
    const lookup=()=>canvas.querySelector('.postal-editor-toggle').querySelector('input');
    assert.equal(lookup().checked,false);assert.equal(lookup().disabled,false);
    lookup().checked=true;await lookup().fire('change');
    await get('undo-form').fire('click');assert.equal(lookup().checked,false,'Undo did not clear the lookup toggle');
    await get('add-address').fire('click');assert.equal(get('insert-field-group').disabled,true,'Complete group can be duplicated');await get('close-field-group').fire('click');
    await get('undo-form').fire('click');assert.equal(questionCount(),1,'Undo did not remove the whole insertion');
    assert.equal(get('question-type-address'),null,'Saved questions should keep their existing fields');
    await add.fire('click');
    assert.equal(get('question-type-address').disabled,false,'A new blank question should offer Address');
    const questionTypes=get('setting-type').children.map(option=>option.value);
    assert.equal(questionTypes[questionTypes.indexOf('address')+1],'select','Address should appear directly above Dropdown');
    get('setting-label').value='Custom question';await get('setting-label').fire('input');
    assert.equal(get('question-type-address').disabled,true,'A configured question should be protected');
    get('setting-label').value='Short text';await get('setting-label').fire('input');
    const type=get('setting-type');type.value='address';await type.fire('change');
    assert.equal(get('field-group-dialog').open,true);
    await get('cancel-field-group').fire('click');
    assert.equal(type.value,'text','Cancelling changed the question type');
    assert.equal(questionCount(),2,'Cancelling removed or replaced the original question');
    assert.equal(document.activeElement,type);
    await get('add-field-group').fire('click');assert.equal(get('field-group-replace-label').hidden,false);assert.equal(get('field-group-replace').checked,true);
    await get('cancel-field-group').fire('click');
    type.value='address';await type.fire('change');
    assert.equal(get('field-group-replace-label').hidden,true,'Type conversion should replace the placeholder automatically');
    get('field-group-replace').checked=false;
    await get('insert-field-group').fire('click');assert.equal(questionCount(),6,'Replacing a new empty question exceeded the field limit or lost a question');
    assert.equal(get('setting-postal-enabled'),null,'An ordinary text question offers new postal bindings');
    lookup().checked=true;await lookup().fire('change');
    await get('save-form').fire('click');assert.equal(sent.fields[0].label,'Existing street wording');assert.equal(sent.fields.filter(f=>f.fieldTemplate).length,5);assert.equal(sent.fields[1].fieldTemplate.group,'permanent-address');assert.equal(sent.fields[0].id,'permanent_street');assert.equal(sent.fields.some(f=>f.label==='Short text'),false);assert.equal(new Set(sent.fields.map(f=>f.id)).size,6);
    const ids=Object.fromEntries(sent.fields.filter(f=>f.fieldTemplate).map(f=>[f.fieldTemplate.slot,f.id]));
    assert.deepEqual(sent.fields.find(f=>f.id===ids.postal).postalLookup,{city:ids.city,state:ids.state,country:ids.country});
    const country=()=>canvas.querySelector('.builder-address-grid').children.at(-1);
    const addressOrder=()=>canvas.querySelector('.builder-address-grid').children.map(card=>card.querySelector('.builder-field-select').getAttribute('aria-label'));
    const stateCard=canvas.querySelector('.builder-address-grid').children[3];
    await stateCard.querySelectorAll('button').find(button=>button.title==='Move state down').fire('click');
    assert.deepEqual(addressOrder().slice(3),['Edit postal','Edit state','Edit country'],'Down did not swap positions four and five');
    assert.equal(canvas.querySelector('.builder-address-grid').children[4].classList.contains('form-field-row-start'),false,'Crossing rows added an explicit row break');
    await get('undo-form').fire('click');
    const moveCountryDown=()=>country().querySelectorAll('button').find(button=>button.title==='Move country down');
    await moveCountryDown().fire('click');
    assert.equal(get('group-move-dialog').open,true,'The group boundary did not ask what to do');
    await get('keep-question-in-group').fire('click');
    assert.ok(country().classList.contains('form-field-row-start'),'The question did not start a new row inside the group');
    await country().querySelectorAll('button').find(button=>button.title==='Move country up').fire('click');
    assert.deepEqual(addressOrder().slice(-2),['Edit country','Edit postal'],'Up did not swap the adjacent positions');
    assert.ok(country().classList.contains('form-field-row-start'),'The separate row did not stay in its position');
    await get('undo-form').fire('click');
    assert.equal(addressOrder().at(-1),'Edit country','Undo did not restore question order');
    await moveCountryDown().fire('click');
    await get('move-question-out-of-group').fire('click');
    assert.equal(canvas.querySelector('.builder-address-grid').children.length,5,'The question stayed in the group');
    assert.equal(questionCount(),6,'Moving out removed the question');
    await get('save-form').fire('click');
    assert.equal(sent.fields.at(-1).id,ids.country);
    assert.equal(sent.fields.at(-1).outsideFieldGroup,true);
    assert.deepEqual(sent.fields.find(f=>f.id===ids.postal).postalLookup,{city:ids.city,state:ids.state,country:ids.country});
    await get('move-group-down-permanent_street').fire('click');
    assert.ok(canvas.children[1].classList.contains('builder-address-block'),'The address group did not move as one block');
    assert.equal(canvas.children[1].querySelectorAll('.builder-field').length,5);
    const addressBlock = () => canvas.querySelector('.builder-address-block');
    await addressBlock().querySelectorAll('button').find(button => button.title === 'Remove line2').fire('click');
    await addressBlock().querySelectorAll('button').find(button => button.title === 'Add question after Permanent address').fire('click');
    assert.equal(addressBlock().querySelectorAll('.builder-field').length, 4, 'The new question was inserted inside the address group');
    assert.ok(canvas.children.at(-1).classList.contains('is-selected'), 'The new question did not land below the address group');
    await get('undo-form').fire('click');
    await get('undo-form').fire('click');
    const removeAddress = () => canvas.querySelector('.builder-address-block').querySelectorAll('button')
        .find(button => button.title === 'Remove Permanent address field group');
    assert.ok(removeAddress(), 'The field group header has no remove action');
    await removeAddress().fire('click');
    assert.equal(canvas.querySelector('.builder-address-block'), null);
    assert.equal(questionCount(), 1, 'Removal did not preserve the question moved out of the group');
    await get('undo-form').fire('click');
    assert.equal(canvas.querySelector('.builder-address-block').querySelectorAll('.builder-field').length, 5);
    await removeAddress().fire('click');
    await get('save-form').fire('click');
    assert.deepEqual(sent.fields.map(field => field.id), [ids.country]);
    console.log('Field group UI passed: Address toolbar and question type, cancellation, placeholder replacement, lookup toggle, Undo, duplicate prevention and field limits.');
})().catch(error=>{console.error(error.message);process.exitCode=1;});
