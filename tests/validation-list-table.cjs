const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const rows=[
    {dataset:{sortName:'Zebra',sortActive:'2',sortModified:'2026-11-19T00:00:00Z'},hidden:false},
    {dataset:{sortName:'Alpha',sortActive:'100',sortModified:''},hidden:true},
    {dataset:{sortName:'Alpha',sortActive:'0',sortModified:'2026-11-18T00:00:00Z'},hidden:false}
];
const body={children:rows.slice(),appendChild(row){this.children=this.children.filter(n=>n!==row);this.children.push(row);}};
const buttons=['sortName','sortActive','sortModified'].map(key=>({dataset:{sortColumn:key,sortKind:key==='sortActive'?'number':'text',sortLabel:key},parentElement:{setAttribute(key,value){this[key]=value;}},indicator:{},querySelector(){return this.indicator;},addEventListener(_,fn){this.click=fn;}}));
const info={dataset:{listHistory:JSON.stringify({name:'Test <list>',createdAt:'Not recorded',createdBy:'Not recorded',modifiedAt:'Nov 19',modifiedBy:'Example <staff>'})},addEventListener(_,fn){this.click=fn;},focus(){this.focused=true;}};
const dialog={listeners:{},addEventListener(name,fn){this.listeners[name]=fn;},showModal(){this.open=true;},close(){this.open=false;this.listeners.close();}};
const close={addEventListener(_,fn){this.click=fn;}};
const table={querySelector:()=>body,querySelectorAll:selector=>selector==='[data-sort-column]'?buttons:[info]},status={};
const elements={'validation-lists-table':table,'validation-sort-status':status,'validation-list-history':dialog,'close-list-history':close};
for(const key of ['name','createdAt','createdBy','modifiedAt','modifiedBy'])elements['list-history-'+key]={};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../public/static/js/validation-list-table.js'),'utf8'),{document:{getElementById:id=>elements[id]}});
assert.deepEqual(body.children,[rows[1],rows[2],rows[0]],'Default name sort or stable ties failed');
assert.equal(buttons[0].parentElement['aria-sort'],'ascending');
buttons[0].click();assert.deepEqual(body.children,[rows[0],rows[1],rows[2]],'First click should reverse the default sort');
buttons[0].click();assert.deepEqual(body.children,[rows[1],rows[2],rows[0]]);
assert.equal(rows[1].hidden,true,'Sorting cleared search/filter visibility');
buttons[1].click();assert.deepEqual(body.children,[rows[2],rows[0],rows[1]],'Counts sorted as text');
buttons[1].click();assert.deepEqual(body.children,[rows[1],rows[0],rows[2]]);assert.equal(buttons[1].parentElement['aria-sort'],'descending');
buttons[2].click();assert.deepEqual(body.children,[rows[2],rows[0],rows[1]]);
buttons[2].click();assert.deepEqual(body.children,[rows[0],rows[2],rows[1]],'Unknown dates must stay last in either direction');
info.click();assert.equal(dialog.open,true);assert.equal(elements['list-history-modifiedBy'].textContent,'Example <staff>');assert.equal(elements['list-history-createdAt'].textContent,'Not recorded');
close.click();assert.equal(dialog.open,false);assert.equal(info.focused,true);
console.log('Validation list table passed: numeric/date sorting, missing history, stable ties, retained filters, safe history dialog and restored focus.');
