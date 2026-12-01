const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const values={'crm.navigation.active':'closed','crm.navigation.expanded':'open','crm.navigation.collapsed':'closed'};
const groups=[['active',true,true],['expanded',false,false],['collapsed',false,true]].map(([key,active,open])=>({dataset:{navGroup:key,active:String(active)},open,listeners:{},addEventListener(name,fn){this.listeners[name]=fn;}}));
vm.runInNewContext(fs.readFileSync('public/static/js/sidebar-groups.js','utf8'),{document:{querySelectorAll(){return groups;}},sessionStorage:{getItem(key){return values[key]??null;},setItem(key,value){values[key]=value;}}});
assert.equal(groups[0].open,true,'Active page group was hidden by remembered preference');assert.equal(groups[1].open,true);assert.equal(groups[2].open,false);
groups[1].open=false;groups[1].listeners.toggle();assert.equal(values['crm.navigation.expanded'],'closed');
vm.runInNewContext(fs.readFileSync('public/static/js/sidebar-groups.js','utf8'),{document:{querySelectorAll(){return groups;}},sessionStorage:{getItem(){throw new Error('Unavailable');},setItem(){throw new Error('Unavailable');}}});groups[0].listeners.toggle();
console.log('Sidebar groups passed: remembered expansion, visible active sections, toggle persistence and storage-unavailable fallback.');
