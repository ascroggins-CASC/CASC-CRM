const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
class Element {
    constructor(tag){this.tagName=tag.toUpperCase();this.children=[];this.dataset={};this.listeners={};this.attributes={};this.hidden=false;this.disabled=false;this.required=false;this.type='text';this.value='';this.valid=true;this.checked=false;}
    appendChild(node){node.remove();this.children.push(node);node.parent=this;return node;}
    append(...nodes){nodes.forEach(node=>this.appendChild(node));}
    prepend(...nodes){nodes.forEach(node=>node.remove());this.children.unshift(...nodes);nodes.forEach(node=>node.parent=this);}
    remove(){if(this.parent){this.parent.children.splice(this.parent.children.indexOf(this),1);this.parent=null;}}
    replaceChildren(...nodes){this.children.forEach(node=>node.parent=null);this.children=[];this.append(...nodes);}
    before(node){node.remove();this.parent.children.splice(this.parent.children.indexOf(this),0,node);node.parent=this.parent;}
    setAttribute(name,value){this.attributes[name]=value;}
    removeAttribute(name){delete this.attributes[name];}
    hasAttribute(name){return name.startsWith('data-') ? name.slice(5).replace(/-([a-z])/g,(_,c)=>c.toUpperCase()) in this.dataset : name in this.attributes;}
    querySelectorAll(selector){const match=node=>selector.startsWith('[')?node.hasAttribute(selector.slice(1,-1)):selector.split(', ').some(tag=>node.tagName===tag.toUpperCase());return this.children.flatMap(child=>[...(match(child)?[child]:[]),...child.querySelectorAll(selector)]);}
    querySelector(selector){return this.querySelectorAll(selector)[0]||null;}
    addEventListener(type,handler,options={}){(this.listeners[type]||=[]).push(handler);options.signal?.addEventListener('abort',()=>this.listeners[type]=this.listeners[type].filter(item=>item!==handler));}
    dispatchEvent(event){(this.listeners[event.type]||[]).forEach(fn=>fn(event));return !event.defaultPrevented;}
    fire(type,data={}){const event={type,target:this,defaultPrevented:false,preventDefault(){this.defaultPrevented=true;},...data};this.dispatchEvent(event);return event;}
    checkValidity(){if(this.disabled)return true;if(!this.valid)return false;if(!this.required)return true;if(this.type==='radio')return this.parent.children.some(control=>control.checked);if(this.type==='checkbox')return this.checked;return this.value!=='';}
    reportValidity(){this.reported=true;return this.checkValidity();}
    focus(){this.focused=true;}
    requestSubmit(submitter){this.lastSubmit=this.fire('submit',{submitter});}
}
const window={},context={window,document:{querySelectorAll:()=>[],createElement:tag=>new Element(tag)},WeakMap,AbortController,Event:class{constructor(type){this.type=type;}},setTimeout};
for(const file of ['form-branching.js','form-steps.js'])vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../public/static/js',file),'utf8'),context);
const form=new Element('form'),content=new Element('div'),actions=new Element('div');content.dataset.stepContent='';actions.dataset.stepActions='';form.dataset.firstStep='Start';form.append(content,actions);
function field(id,type,required=false,rule=null,options=[]){const wrapper=new Element('div');wrapper.dataset={branchField:id,branchType:type,branchRequired:required?'1':'0',branchOptions:JSON.stringify(options),branchRule:JSON.stringify(rule)};
    if(type==='step'){wrapper.dataset.stepTitle=id;wrapper.append(new Element('h2'));}
    if(!['section','step'].includes(type)){for(const value of type==='radio'?options:['']){const control=new Element(type==='select'?'select':'input');control.type=type;control.value=value;control.required=required;wrapper.append(control);}}
    content.append(wrapper);return wrapper;}
const equals=(field,value)=>({field,operator:'equals',value});
const prior=field('prior','radio',true,null,['Yes','No']);field('College','step');
const section=field('college','section',false,equals('prior','Yes'));
const college=field('college_name','text',true),graduated=field('graduated','select',false,null,['Yes','No']);
const date=field('graduation_date','text',true,equals('graduated','Yes'));
field('Finish','step');field('reset','section');const final=field('final','text',true);final.children[0].value='Complete';
const submit=new Element('button');submit.dataset.stepSubmit='';actions.append(submit);
window.CrmFormBranching.init(form);window.CrmFormSteps.init(form);
const next=actions.children[1],back=actions.children[0];
assert.equal(section.hidden,true);assert.equal(college.children[0].disabled,true);assert.equal(college.children[0].dataset.branchDisabled,'true');
assert.equal(next.fire('click').defaultPrevented,false);assert.equal(form.dataset.currentStep,'0','Unanswered required controller advanced');
prior.children[1].checked=true;form.fire('input',{target:prior.children[1]});next.fire('click');assert.equal(form.dataset.currentStep,'2','No did not skip empty conditional step');
back.fire('click');assert.equal(form.dataset.currentStep,'0','Back did not skip empty conditional step');
prior.children[1].checked=false;prior.children[0].checked=true;form.fire('change',{target:prior.children[0]});
assert.equal(section.hidden,false);assert.equal(college.children[0].required,true);assert.equal(college.children[0].disabled,false);
next.fire('click');assert.equal(form.dataset.currentStep,'1');next.fire('click');assert.equal(form.dataset.currentStep,'1','Visible required field was skipped');
college.children[0].value='Synthetic college';graduated.children[0].value='Yes';form.fire('change');
assert.equal(date.hidden,false);next.fire('click');assert.equal(form.dataset.currentStep,'1','Nested required field was skipped');
date.children[0].value='Keep while hidden';date.children[0].valid=false;graduated.children[0].value='No';form.fire('change');
assert.equal(date.hidden,true);assert.equal(date.children[0].value,'Keep while hidden');next.fire('click');assert.equal(form.dataset.currentStep,'2','Hidden invalid value blocked navigation');
back.fire('click');back.fire('click');prior.children[0].checked=false;prior.children[1].checked=true;graduated.children[0].value='Yes';form.fire('change');
assert.equal(date.hidden,true,'Hidden controller left its dependent visible');next.fire('click');
assert.equal(form.fire('submit',{submitter:submit}).defaultPrevented,false,'Hidden required/invalid fields blocked final submission');
window.CrmFormBranching.init(form);assert.equal(form.listeners.change.length,1,'Repeated init duplicated listeners');
const checkbox=[{id:'permission',type:'checkbox',options:[]},{id:'details',type:'text',showWhen:equals('permission','0')}];
assert.equal(window.CrmFormBranching.visibility(checkbox,{}).details,true);assert.equal(window.CrmFormBranching.visibility(checkbox,{permission:'1'}).details,false);
const lookupForm=new Element('form'),lookup=new Element('div'),search=new Element('input'),selection=new Element('select'),follow=new Element('div');
lookup.dataset={branchField:'school',branchType:'select',branchRequired:'1',branchOptions:'[]',branchRule:'null',branchDynamic:'1'};
search.dataset.choiceSearch='school-select';search.value='unrelated search text';selection.value='verified-school';selection.options=[{value:''},{value:'verified-school'}];lookup.append(search,selection);
follow.dataset={branchField:'follow',branchType:'text',branchRequired:'1',branchOptions:'[]',branchRule:JSON.stringify(equals('school','verified-school'))};follow.append(new Element('input'));lookupForm.append(lookup,follow);
window.CrmFormBranching.init(lookupForm);assert.equal(follow.hidden,false,'Branching read the search query instead of the selected school');assert.equal(search.required,false,'Search text became a required answer');assert.equal(selection.required,true);
search.value='different query';lookupForm.fire('input');assert.equal(follow.hidden,false);selection.value='';lookupForm.fire('change');assert.equal(follow.hidden,true);
console.log('Branching UI passed: live Yes/No, section inheritance, nested rules, hidden validation, retained values, empty-step skipping, Back, final submission and repeat initialization.');
