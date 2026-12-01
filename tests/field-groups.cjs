const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const context={window:{}};vm.runInNewContext(fs.readFileSync('public/static/js/field-groups.js','utf8'),context);
const groups=context.window.CrmFieldGroups;
const fields=['street','city','country'].map(slot=>({slot,legacyId:'permanent_'+slot,crm:'address.permanent.'+slot,target:'address.permanent.'+slot,allowedTypes:['text'],id:'',type:'text',label:slot,help:'',required:false,options:[],width:'half'}));
const catalog={'permanent-address':{label:'Permanent address',fields}};
const schema={fields:[{id:'permanent_street',label:'Original address',type:'text'}]};const before=JSON.stringify(schema);let next=0;
const built=groups.build(catalog,'permanent-address',schema,()=>('new_'+ ++next),'group_123456789abc',{field:'question',operator:'equals',value:'Yes'});
assert.equal(built.length,2);assert.equal(built[0].fieldTemplate.slot,'city');assert.equal(built[0].startRow,true);assert.equal(built[1].showWhen.value,'Yes');assert.equal(built[0].crm,undefined);assert.equal(built[0].allowedTypes,undefined);
assert.equal(JSON.stringify(schema),before,'Picker mutated existing fields');assert.equal(schema.fields[0].label,'Original address');
schema.fields.push(...built);assert.equal(groups.missing(catalog,'permanent-address',schema).length,0,'Existing group duplicated');
const mapped={fields:[{id:'custom_address'}],fieldMapping:{rows:{custom_address:{crm:'address.permanent.street',target:''}}}};
assert.equal(groups.missing(catalog,'permanent-address',mapped).length,2,'Existing reporting binding was ignored');
assert.equal(groups.build(catalog,'unknown',schema,()=>'', '',null).length,0);assert.equal(JSON.stringify(fields),JSON.stringify(catalog['permanent-address'].fields),'Catalog was mutated');
const addresses={fields:[
    {id:'permanent_postal',type:'text',label:'Renamed ZIP'},
    {id:'permanent_city',type:'text'},
    {id:'permanent_state',type:'select'},
    ...['postal','city','state','country'].map(slot=>({id:'mail_'+slot,type:'text',fieldTemplate:{group:'mailing-address',slot}})),
    {id:'unrelated_zip',type:'text',label:'ZIP / postal code',postalLookup:{city:'permanent_city',state:'permanent_state',country:''}}
]};
const blocks=groups.addresses(addresses,{'permanent-address':'Permanent address','mailing-address':'Mailing address'},catalog);
assert.equal(blocks.get('permanent_postal'),blocks.get('permanent_city'));
assert.notEqual(blocks.get('permanent_postal'),blocks.get('mail_postal'));
assert.deepEqual({...blocks.get('permanent_postal').binding},{city:'permanent_city',state:'permanent_state',country:''});
assert.deepEqual({...blocks.get('mail_postal').binding},{city:'mail_city',state:'mail_state',country:'mail_country'});
assert.equal(blocks.has('unrelated_zip'),false,'A field label was treated as an address association');
assert.ok(addresses.fields.at(-1).postalLookup,'An existing custom binding was removed');
console.log('Field group model passed: insertion, legacy and mapped duplicates, stable metadata, branching and independent address bindings.');
