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

// Popup behavior with paged source-owned choices.
for(const id of ['customize-choices-dialog','customize-choices-title','customize-choices-search','customize-choices-rows','customize-choices-status','customize-choices-error','customize-choices-previous','customize-choices-next','customize-choices-page','apply-customize-choices','customize-choices-search-form','customize-choices-all','cancel-customize-choices','close-customize-choices'])node('div',id);
const get=id=>document.getElementById(id);
const choices=['A','B','C'].map(code=>({code,label:'Choice '+code}));
let requests=[],applied=[],returned=0,fail=false,rejectApply=false;
class Data{constructor(){this.values={};}set(key,value){this.values[key]=value;}}
const window={};
vm.runInNewContext(fs.readFileSync('public/static/js/choice-customizer.js','utf8'),{window,document,FormData:Data,fetch:async(_,options)=>{
    const values=options.body.values;requests.push(values);
    const matching=choices.filter(item=>item.label.toLowerCase().includes(values.query.toLowerCase()));
    const page=Math.min(Number(values.page),Math.max(1,Math.ceil(matching.length/2)));
    return {ok:!fail,json:async()=>fail?{error:'The list changed. Reload the editor.'}:{revision:1,items:matching.slice((page-1)*2,page*2),page,pages:Math.max(1,Math.ceil(matching.length/2)),matches:matching.length,total:3,hiddenCount:JSON.parse(values.excluded_choices).filter(code=>choices.some(item=>item.code===code)).length}};
}});
const picker=window.CrmChoiceCustomizer.create({url:'local',csrf:'token',returnFocus(){returned++;},apply(field,list,codes){if(rejectApply)return 'A follow-up question uses that choice.';applied.push({field,list,codes:Array.from(codes)});return '';}});
const tick=()=>new Promise(resolve=>setImmediate(resolve));
const list={id:'shared',revision:1,activeCount:3,items:[]};
(async()=>{
    picker.open({id:'question',label:'Question',excludedChoices:['B']},list);await tick();
    assert.equal(get('customize-choices-dialog').open,true);
    assert.equal(requests[0].action,'editor-choice-page');assert.equal(requests[0].csrf,'token');
    assert.equal(get('customize-choices-rows').children.length,2);
    let inputs=get('customize-choices-rows').querySelectorAll('input');assert.equal(inputs[0].checked,true);assert.equal(inputs[1].checked,false);
    inputs[0].checked=false;await inputs[0].fire('change');
    await get('customize-choices-next').fire('click');await tick();
    inputs=get('customize-choices-rows').querySelectorAll('input');inputs[0].checked=false;await inputs[0].fire('change');
    assert.equal(get('apply-customize-choices').disabled,true,'All choices were hidden');
    assert.match(get('customize-choices-error').textContent,/at least one/);
    await get('customize-choices-all').fire('click');assert.equal(get('apply-customize-choices').disabled,false);
    await get('customize-choices-previous').fire('click');await tick();
    inputs=get('customize-choices-rows').querySelectorAll('input');inputs[1].checked=false;await inputs[1].fire('change');
    rejectApply=true;await get('apply-customize-choices').fire('click');assert.equal(get('customize-choices-dialog').open,true);assert.equal(applied.length,0);
    rejectApply=false;await get('apply-customize-choices').fire('click');assert.deepEqual(applied,[{field:'question',list:'shared',codes:['B']}]);assert.equal(returned,1);
    picker.open({id:'question',label:'Question'},list);await tick();
    inputs=get('customize-choices-rows').querySelectorAll('input');inputs[0].checked=false;await inputs[0].fire('change');
    await get('cancel-customize-choices').fire('click');assert.equal(applied.length,1,'Cancel applied temporary selections');
    picker.open({id:'question',label:'Question'},list);await tick();
    get('customize-choices-search').value='Choice C';await get('customize-choices-search-form').fire('submit');await tick();
    assert.equal(get('customize-choices-rows').children.length,1);assert.match(get('customize-choices-page').textContent,/1 matching/);
    await get('customize-choices-dialog').fire('cancel');assert.equal(get('customize-choices-dialog').open,false);assert.equal(applied.length,1);
    fail=true;picker.open({id:'question',label:'Question'},list);await tick();assert.equal(get('apply-customize-choices').disabled,true);assert.match(get('customize-choices-error').textContent,/list changed/);
    await get('close-customize-choices').fire('click');assert.equal(returned,4);
    console.log('Choice customizer passed: paging, search, scoped selections, last-choice guard, include all, apply, cancel/Escape, focus and stale-list errors.');
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
