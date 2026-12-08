const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;
if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Use the isolated preview wrapper');
let cookie='';
async function request(route,fields){const response=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});if(response.headers.get('set-cookie'))cookie=response.headers.get('set-cookie').split(';')[0];const body=await response.text();assert.doesNotMatch(body,/Warning:|Fatal error:|Deprecated:/);return {body,status:response.status,location:response.headers.get('location')};}
function field(body,name){const match=body.match(new RegExp('name="'+name+'" value="([^"]*)"'));assert.ok(match,name);return match[1];}
function json(body,id){const match=body.match(new RegExp('id="'+id+'"[^>]*>([\\s\\S]*?)<\\/script>'));assert.ok(match,id);return JSON.parse(match[1]);}
async function token(){return field((await request('?page=work')).body,'csrf');}
async function role(role){assert.equal((await request('?page=work',{action:'demo-role',role,csrf:await token()})).status,303);}
function termRow(body){const match=body.match(/<tr data-record[^>]*data-sort-name="Terms"[\s\S]*?<\/tr>/);assert.ok(match);return match[0];}
(async()=>{
    await role('admissions_admin');
    const index=await request('?page=validation-lists');assert.equal(index.status,200);
    const names=[...index.body.matchAll(/data-sort-name="([^"]+)"/g)].map(match=>match[1]);
    assert.deepEqual(names,names.slice().sort((a,b)=>a.localeCompare(b,undefined,{numeric:true,sensitivity:'base'})),'Initial HTML is not alphabetical');
    const original=json((await request('?page=validation-list-edit&id=terms')).body,'validation-list-data');
    const fields={action:'set-list-status',csrf:await token(),list_id:'terms',revision:field(termRow(index.body),'revision'),disabled:'1'};
    assert.equal((await request('?page=validation-lists',{...fields,csrf:'invalid'})).status,403);
    assert.equal((await request('?page=validation-lists',{...fields,revision:'0'})).status,409);
    assert.equal((await request('?page=validation-lists',{...fields,disabled:'yes'})).status,422);
    assert.equal((await request('?page=validation-lists',fields)).status,303);
    const disabledIndex=await request('?page=validation-lists');assert.match(termRow(disabledIndex.body),/list-disabled-badge/);assert.match(termRow(disabledIndex.body),/aria-label="Enable Terms"/);
    const changed=json((await request('?page=validation-list-edit&id=terms')).body,'validation-list-data');assert.equal(changed.disabled,true);assert.deepEqual(changed.items,original.items);
    const editor=await request('?page=application-form');assert.equal(editor.status,200);assert.equal(json(editor.body,'validation-list-catalog').find(list=>list.id==='terms').disabled,true);
    assert.equal((await request('?page=application-form-preview')).status,200,'Existing form preview stopped working');
    const created=await request('?page=application-forms',{action:'create-form',csrf:await token(),name:'Disabled-list HTTP fixture'});assert.equal(created.status,303);
    const route=new URL(created.location,base).search,id=new URL(created.location,base).searchParams.get('id');
    const schema=json((await request(route)).body,'application-schema');schema.fields=[{id:'new_term',type:'select',label:'New term question',help:'',required:false,options:[],listId:'terms'}];
    assert.equal((await request(route,{action:'save-form',csrf:await token(),revision:String(schema.revision),schema:JSON.stringify(schema)})).status,422,'Forged new use of a disabled list was accepted');
    for(const selected of ['admissions','recruitment_admin','scholarships_admin']){await role(selected);assert.equal((await request('?page=validation-lists',{...fields,csrf:await token()})).status,403,selected+' changed list status');}
    await role('admissions_admin');
    const current=await request('?page=validation-lists');assert.equal((await request('?page=validation-lists',{...fields,csrf:await token(),revision:field(termRow(current.body),'revision'),disabled:'0'})).status,303);
    assert.equal((await request(route,{action:'save-form',csrf:await token(),revision:String(schema.revision),schema:JSON.stringify(schema)})).status,200,'Re-enabled list is not available to new questions');
    assert.equal((await request('?page=application-forms',{action:'delete-form',csrf:await token(),form_id:id,revision:'2'})).status,303);
    const examples = await request('?page=validation-lists');
    assert.match(examples.body, /data-delete-list="academic_programs" data-delete-example/);
    const beforeRemoval = json((await request('?page=application-form')).body, 'application-schema');
    const deleted = await request('?page=validation-lists', {action:'delete-list', csrf:await token(), list_id:'academic_programs', revision:'1'});
    assert.equal(deleted.status, 200, deleted.body);
    assert.equal(JSON.parse(deleted.body).deleted, true);
    const afterRemoval = json((await request('?page=application-form')).body, 'application-schema');
    const program = afterRemoval.fields.find(item=>item.id==='program');
    assert.equal(program.listId, undefined);
    assert.ok(program.options.includes('Nursing'));
    assert.equal(afterRemoval.revision, beforeRemoval.revision + 1);
    assert.doesNotMatch((await request('?page=validation-lists')).body, /data-delete-list="academic_programs"/);
    console.log('Validation list status HTTP passed: alphabetical listing, example removal, saved choices, authorization, revisions and status controls.');

    const configRoute = '?page=crm-config&tab=modules';
    const cleanup = {action:'clear-sample-records', csrf:await token(), confirm_remove:'1'};
    assert.equal((await request(configRoute, cleanup)).status,403);
    await role('admin');
    assert.match((await request(configRoute)).body,/Remove sample records/);
    assert.equal((await request(configRoute, {...cleanup,csrf:'invalid'})).status,403);
    assert.equal((await request(configRoute, {...cleanup,csrf:await token(),confirm_remove:''})).status,422);

    for (const [module,list,editor] of [
        ['admissions','application-forms','application-form'],
        ['recruitment','recruitment-forms','recruitment-form'],
    ]) {
        const hub = await request('?page=form-editor&module='+module);
        const action = hub.body.match(/<form[^>]*class="form-delete-action"[^>]*>[\s\S]*?<\/form>/)?.[0];
        assert.ok(action, 'Missing example removal for '+module);
        assert.equal(field(action,'form_id'),'general');
        assert.equal((await request('?page='+list,{
            action:'delete-form', csrf:await token(), form_id:'general', revision:field(action,'revision'),
        })).status,303);
        assert.equal((await request('?page='+editor+'&id=general')).status,404);
    }
    assert.match((await request('?page=application-start')).body,/no Admissions forms/);
    assert.match((await request('?page=inquiry-start')).body,/no Recruitment forms/);
    assert.equal((await request('inquire.php')).status,404);
    assert.equal((await request(configRoute, {...cleanup,csrf:await token()})).status,303);
    assert.match((await request(configRoute)).body,/Sample records removed/);
    cookie = '';
    await role('admin');
    assert.match((await request(configRoute)).body,/Built-in sample records are turned off/);
    assert.equal((await request('?page=application-edit&id=APP-1001')).status,404);
    console.log('Example data HTTP passed for form removal, empty entry pages, cleanup permissions and a fresh session.');
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
