const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Use the isolated preview wrapper');let cookie='';
async function request(route,fields){const response=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});if(response.headers.get('set-cookie'))cookie=response.headers.get('set-cookie').split(';')[0];const text=await response.text();assert.doesNotMatch(text,/Warning:|Fatal error:|Deprecated:/);return {status:response.status,text,location:response.headers.get('location')};}
async function token(){return (await request('?page=work')).text.match(/name="csrf" value="([^"]+)"/)[1];}
async function role(value){assert.equal((await request('?page=work',{action:'demo-role',role:value,csrf:await token()})).status,303);}
function boot(text){return JSON.parse(text.match(/<script type="application\/json" id="workflow-data">([\s\S]*?)<\/script>/)[1]);}
(async()=>{
    await role('admin');
    const createdForm=await request('?page=application-forms',{action:'create-form',csrf:await token(),name:'Synthetic workflow form'});assert.equal(createdForm.status,303);const formId=createdForm.location.match(/id=([^&]+)/)[1];
    await role('admissions_admin');
    assert.equal((await request('?page=admissions-workflows')).status,200);
    assert.equal((await request('?page=admissions-workflows',{action:'create-workflow',csrf:'invalid',name:'Denied',form_id:formId})).status,403);
    const created=await request('?page=admissions-workflows',{action:'create-workflow',csrf:await token(),name:'Synthetic rules',form_id:formId});assert.equal(created.status,200,created.text);const route=JSON.parse(created.text).url.replace(/^\.\//,'');
    let editor=await request(route);assert.equal(editor.status,200);let data=boot(editor.text);assert.equal(data.revision,1);
    const definition={name:'Synthetic rules',events:['application_ready','before_import'],branches:[{name:'Matching applicant',when:{mode:'all',items:[{field:'core_first_name',operator:'eq',value:'Workflow'}]},actions:[{type:'require_item',title:'Permission <script>unsafe</script>',instructions:'Signed form'},{type:'email',recipient:'applicant',subject:'Hello {{core_first_name}}',body:'Return permission.'}]}],otherwise:[]};
    const payload=async(action,revision=data.revision)=>({action,csrf:await token(),revision:String(revision),form_revision:String(data.formRevision),definition:JSON.stringify(definition)});
    const test=await request(route,{...await payload('test-workflow'),event:'application_ready',record_id:'',answers:JSON.stringify({core_first_name:'Workflow',core_email:'workflow@example.test'})});assert.equal(test.status,200,test.text);assert.equal(JSON.parse(test.text).test.matchedBranch,'Matching applicant');assert.equal(boot((await request(route)).text).revision,1,'Test saved workflow');
    assert.equal((await request(route,{...await payload('test-workflow'),event:'application_ready',record_id:'APP-UNKNOWN'})).status,422);
    const published=await request(route,await payload('publish-workflow'));assert.equal(published.status,200,published.text);assert.equal(JSON.parse(published.text).published,1);
    assert.equal((await request(route,await payload('save-workflow',1))).status,409);
    editor=await request(route);data=boot(editor.text);
    let blank=await request('?page=application-edit&form='+formId),revision=blank.text.match(/name="revision" value="([^"]+)"/)[1];
    const saved=await request('?page=application-edit&form='+formId,{action:'save-application',csrf:await token(),revision,form_id:formId,applicant_first_name:'Workflow',applicant_last_name:'Test',applicant_email:'workflow@example.test',status:'Ready for review'});assert.equal(saved.status,303,saved.text);const recordRoute=saved.location.replace(/^\.\//,'');
    const record=await request(recordRoute);assert.match(record.text,/Supplemental items/);assert.match(record.text,/Permission &lt;script&gt;unsafe&lt;\/script&gt;/);assert.doesNotMatch(record.text,/<script>unsafe/);assert.match(record.text,/Hello Workflow/);
    const item=record.text.match(/name="item" value="([^"]+)"/)[1],recordRevision=record.text.match(/name="revision" value="([^"]+)"/)[1];
    assert.equal((await request(recordRoute,{action:'receive-workflow-item',csrf:'invalid',item,revision:recordRevision,received:'1'})).status,403);
    assert.equal((await request(recordRoute,{action:'receive-workflow-item',csrf:await token(),item,revision:recordRevision,received:'1'})).status,303);
    assert.equal((await request(recordRoute,{action:'receive-workflow-item',csrf:await token(),item,revision:recordRevision,received:'1'})).status,409);
    assert.match((await request(recordRoute)).text,/Mark as needed/);
    const pause=await request(route,{action:'workflow-status',csrf:await token(),revision:String(data.revision),version:'1',enabled:'0'});assert.equal(pause.status,200,pause.text);assert.equal(boot((await request(route)).text).enabled,false);
    for(const value of ['admissions','recruitment_admin','recruitment','scholarships_admin','employment_admin']){await role(value);assert.equal((await request('?page=admissions-workflows')).status,403);assert.equal((await request(route,await payload('save-workflow'))).status,403);}
    await role('admin');assert.equal((await request('?page=admissions-workflow&id=missing')).status,404);
    const settings=await request('?page=crm-config&tab=modules'),moduleRevision=settings.text.match(/name="module_revision" value="([^"]+)"/)[1];
    assert.equal((await request('?page=crm-config',{action:'save-crm-config',csrf:await token(),module_revision:moduleRevision,'enabled[]':'recruitment'})).status,303);
    await role('admissions_admin');assert.equal((await request(route)).status,403);
    await role('admin');const disabledSettings=await request('?page=crm-config&tab=modules');const params=new URLSearchParams({action:'save-crm-config',csrf:await token(),module_revision:disabledSettings.text.match(/name="module_revision" value="([^"]+)"/)[1]});for(const module of ['admissions','recruitment','scholarships'])params.append('enabled[]',module);assert.equal((await request('?page=crm-config',params)).status,303);
    console.log('Workflow HTTP passed: admin scope, CSRF, source form, read-only tests, publication, stale revisions, application effects, escaped content, receipts and disabled-module denial.');
})().catch(error=>{console.error(error);process.exitCode=1;});
