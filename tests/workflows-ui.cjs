const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
class Element {
    constructor(tag='div'){this.tagName=tag;this.children=[];this.value='';this.dataset={};this.disabled=false;this.textContent='';}
    append(...items){this.children.push(...items);}prepend(item){this.children.unshift(item);}replaceChildren(...items){this.children=items;}
    setAttribute(key,value){this[key]=value;}scrollIntoView(){}get selectedOptions(){return this.children.filter(item=>item.selected);}
}
const ids=['workflow-data','workflow-name','workflow-undo','workflow-state','workflow-branches','workflow-otherwise','workflow-add-branch','workflow-test-record','workflow-test-answers','workflow-test-fields','workflow-test-event','workflow-test-results','workflow-feedback','workflow-save','workflow-publish','workflow-enable','workflow-pause','workflow-version','workflow-test'];
const nodes=Object.fromEntries(ids.map(id=>[id,new Element()]));
nodes['workflow-data'].textContent=JSON.stringify({csrf:'synthetic',revision:1,formRevision:2,published:0,enabled:false,definition:{name:'Example',events:['application_ready'],branches:[],otherwise:[]},fields:{core_first_name:{label:'First name',type:'text',options:[]},type:{label:'Applicant type',type:'select',options:['CC','REG'],optionDetails:{CC:{label:'Concurrent'}}}},targets:{'person.phone':{label:'Phone',resource:'persons'},'application.program':{label:'Academic program',resource:'admission-applications'}},operators:{eq:'is',neq:'is not',in:'is one of',filled:'has an answer',gt:'is greater than'}});
const events=[Object.assign(new Element('input'),{dataset:{workflowEvent:'application_ready'},checked:true}),Object.assign(new Element('input'),{dataset:{workflowEvent:'before_import'},checked:false})];
const flatten=root=>[root,...root.children.flatMap(flatten)];
const document={getElementById:id=>nodes[id]||null,createElement:tag=>new Element(tag),querySelectorAll:selector=>selector.startsWith('[data-workflow-event]')?(selector.includes(':checked')?events.filter(event=>event.checked):events):[]};
const window={addEventListener(){}};
vm.runInNewContext(fs.readFileSync('public/static/js/workflows.js','utf8'),{document,window,structuredClone,FormData,location:{href:'local'},fetch(){throw new Error('Unexpected request');}});
assert.equal(nodes['workflow-test-fields'].children.length,2);
nodes['workflow-add-branch'].onclick();assert.equal(nodes['workflow-branches'].children.length,1);assert.match(nodes['workflow-state'].textContent,/Unsaved/);
let elements=flatten(nodes['workflow-branches']);const controls=elements.filter(item=>item.tagName==='select');
controls[1].value='type';controls[1].onchange();elements=flatten(nodes['workflow-branches']);
const operators=elements.filter(item=>item.tagName==='select')[2];assert.ok(!operators.children.some(option=>option.value==='gt'));operators.value='eq';operators.onchange();
elements=flatten(nodes['workflow-branches']);const choices=elements.filter(item=>item.tagName==='select')[3];assert.ok(choices.children.some(option=>option.value==='CC'&&option.textContent==='Concurrent (CC)'));
elements.find(item=>item.textContent==='+ Email draft').onclick();assert.ok(flatten(nodes['workflow-branches']).some(item=>item.textContent==='Draft only. This action does not send email.'));
nodes['workflow-undo'].onclick();assert.ok(!flatten(nodes['workflow-branches']).some(item=>item.textContent==='Draft only. This action does not send email.'));
flatten(nodes['workflow-branches']).find(item=>item.textContent==='+ ERP mapping').onclick();
elements=flatten(nodes['workflow-branches']);
const search=elements.find(item=>item['aria-label']==='Search destinations');
const destination=elements.find(item=>item['aria-label']==='ERP mapping destination');
search.value='PERSONS pho';search.oninput();
assert.deepEqual(destination.children.map(option=>option.value),['','person.phone']);
destination.value='person.phone';destination.onchange();
search.value='missing';search.oninput();
assert.equal(destination.value,'person.phone','Filtering cleared a selected destination');
assert.ok(elements.some(item=>item.textContent==='No matching destinations.'));
search.value='program';search.oninput();
assert.deepEqual(destination.children.map(option=>option.value),['','person.phone','application.program']);
destination.value='application.program';destination.onchange();
nodes['workflow-undo'].onclick();
assert.equal(flatten(nodes['workflow-branches']).find(item=>item['aria-label']==='ERP mapping destination').value,'person.phone');
console.log('Workflow editor UI passed: branch insertion, choices, operators, email controls, ERP destination search, selection, Undo and unsaved state.');
