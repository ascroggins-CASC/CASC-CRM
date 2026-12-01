const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
class Node {
    constructor(tag){this.tagName=tag.toUpperCase();this.dataset={};this.listeners={};this.attributes={};this.children=[];this.value='';this.hidden=false;}
    setAttribute(k,v){this.attributes[k]=v;}
    addEventListener(k,f){(this.listeners[k]??=[]).push(f);}
    fire(k,event={}){(this.listeners[k]||[]).forEach(f=>f(event));}
    dispatchEvent(event){this.fire(event.type,event);}
    after(node){this.status=node;}
    closest(){return form;}
    querySelector(){return null;}
    get options(){return this.children;}
    replaceChildren(...nodes){this.children=nodes;}
}
const form=new Node('form');form.action='http://example.test/?page=application-form-preview&id=synthetic';
const select=new Node('select');select.id='school';select.children=[Object.assign(new Node('option'),{value:'',textContent:'Choose an option'})];
const search=new Node('input');search.id='school-search';search.dataset={choiceSearch:'school',choiceRemote:'1',choiceList:'schools',choiceRevision:'3',choiceField:'school',choiceCsrf:'synthetic-csrf'};
const document={createElement:tag=>new Node(tag),getElementById:id=>id===select.id?select:null,querySelectorAll:()=>[search]};
let serial=0,slowResolve;const timers=new Map(),requests=[];
const window={CrmFormBranching:{init(){}},location:{href:form.action}};
class FormDataMock{constructor(){this.values={};}set(k,v){this.values[k]=v;}}
function result(items,more=false,matches=items.length){return {ok:true,json:async()=>({items,more,matches})};}
const fetch=async(url,{body})=>{
    const data=body.values;requests.push(data);assert.equal(url,form.action);assert.equal(data.action,'search-form-choices');assert.equal(data.csrf,'synthetic-csrf');assert.equal(data.list_revision,'3');
    if(data.code)return result(data.code==='restored'?[{code:'restored',label:'Restored school'}]:[]);
    if(data.query==='slow')return new Promise(resolve=>{slowResolve=resolve;});
    if(data.query==='error')return {ok:false,json:async()=>({error:'Reload this form.'})};
    return result([{code:data.query,label:'Literal <script> school',description:'Test help'}],true,120);
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../public/static/js/choice-search.js'),'utf8'),{window,document,fetch,FormData:FormDataMock,AbortController,Event:class{constructor(type){this.type=type;}},setTimeout:fn=>{timers.set(++serial,fn);return serial;},clearTimeout:id=>timers.delete(id)});
async function flush(){for(let i=0;i<5&&timers.size;i++){const queued=[...timers.values()];timers.clear();queued.forEach(fn=>fn());await new Promise(resolve=>setImmediate(resolve));}await new Promise(resolve=>setImmediate(resolve));}
(async()=>{
    assert.equal(requests.length,0,'Preview fetched schools before any search');
    search.value='A';search.fire('input');await flush();assert.equal(requests.length,0,'Short search fetched the full list');
    search.value='Al';search.fire('input');search.value='Alpha';search.fire('input');await flush();assert.equal(requests.length,1,'Search input was not debounced');assert.equal(select.options.length,2);assert.equal(select.options[1].textContent,'Literal <script> school');assert.match(search.status.textContent,/Narrow/);
    select.value='Alpha';search.value='Beta';search.fire('input');await flush();assert.equal(select.value,'Alpha');assert.equal(select.options.length,3,'Search lost the existing selection');
    search.value='slow';search.fire('input');await flush();search.value='Newest';search.fire('input');await flush();slowResolve(result([{code:'stale',label:'Stale school'}]));await flush();assert.ok(!select.options.some(o=>o.value==='stale'),'Late response replaced newer results');
    search.value='error';search.fire('input');await flush();assert.equal(search.status.textContent,'Reload this form.');assert.equal(select.value,'Alpha');
    select.value='';assert.equal(await window.CrmChoiceSearch.restore(select,'restored'),true);assert.equal(select.value,'restored');assert.equal(await window.CrmChoiceSearch.restore(select,'forged'),false);assert.equal(select.value,'restored');
    console.log('Remote choice search passed: no initial fetch, bounded results, debounce, selected-value retention, literal labels, stale responses, errors and verified recovery lookup.');
})().catch(error=>{console.error(error);process.exitCode=1;});
