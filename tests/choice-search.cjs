const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
class Node {
    constructor(tag){this.tagName=tag.toUpperCase();this.dataset={};this.attributes={};this.listeners={};this.value='';this.hidden=false;this.children=[];}
    setAttribute(k,v){this.attributes[k]=v;}
    addEventListener(k,f){(this.listeners[k]??=[]).push(f);}
    fire(k){(this.listeners[k]||[]).forEach(f=>f());}
    after(node){this.status=node;}
    closest(){return form;}
}
const form=new Node('form');
const select=new Node('select');select.id='school';
select.options=[['','Choose an option'],['id-one','Synthetic Alpha High School'],['id-two','Synthetic Beta School'],['id-three','Synthetic Other School']].map(([value,textContent])=>Object.assign(new Node('option'),{value,textContent}));
const search=new Node('input');search.id='school-search';search.dataset.choiceSearch='school';search.hidden=true;
const document={createElement:tag=>new Node(tag),getElementById:id=>id===select.id?select:null,querySelectorAll:()=>[search]};
const window={};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../public/static/js/choice-search.js'),'utf8'),{window,document,WeakSet,setTimeout:fn=>fn()});
assert.equal(search.hidden,true,'A legacy small-list search box was made visible');
assert.equal(search.status,undefined,'A redundant match counter was added');
assert.equal(search.listeners.input,undefined,'Small native dropdown acquired filtering handlers');
select.value='id-two';window.CrmChoiceSearch.init(document);
assert.equal(select.value,'id-two','Native dropdown selection changed during initialization');
assert.ok(select.options.every(option=>!option.hidden&&!option.disabled),'Native choices were unnecessarily filtered');
console.log('Small dropdowns passed: one native control, no extra search/count, unchanged choices and retained selection.');
