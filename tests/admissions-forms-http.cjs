// Isolated fictional session; requires the loopback PHP preview on port 8000.
const assert = require('node:assert/strict');
const base = process.env.CRM_TEST_BASE_URL || 'http://127.0.0.1:8000/';
let cookie = '';
async function request(path, fields) {
    const response = await fetch(base + path, {method: fields ? 'POST' : 'GET', redirect: 'manual', headers: {...(cookie ? {Cookie: cookie} : {}), ...(fields ? {'Content-Type': 'application/x-www-form-urlencoded'} : {})}, body: fields ? new URLSearchParams(fields) : undefined});
    if (response.headers.get('set-cookie')) cookie = response.headers.get('set-cookie').split(';')[0];
    const body = await response.text();
    assert.doesNotMatch(body, /Warning:|Fatal error:|Deprecated:/);
    return {body, status: response.status, location: response.headers.get('location')};
}
function field(body, name) { const match = body.match(new RegExp('name="' + name + '" value="([^"]*)"')); assert.ok(match, name); return match[1]; }
function schema(body) { return JSON.parse(body.match(/<script[^>]*id="application-schema"[^>]*>([\s\S]*?)<\/script>/)[1]); }
async function csrf() { return field((await request('?page=work')).body, 'csrf'); }
async function role(role) { assert.equal((await request('?page=work', {action:'demo-role',role,csrf:await csrf()})).status,303); }
(async () => {
    for (const staff of ['admissions','recruitment','recruitment_admin','scholarships','scholarships_admin']) {
        await role(staff);
        assert.equal((await request('?page=application-forms')).status,403);
        assert.equal((await request('?page=application-forms',{action:'create-form',name:'Forbidden',csrf:await csrf()})).status,403);
    }
    await role('admissions_admin');
    const landing = await request('?page=application-forms');
    assert.equal(landing.status,200); assert.match(landing.body,/General admissions application/);
    assert.doesNotMatch(landing.body, /id="create-admissions-form"|new-admissions-form-name/);
    const direct = await request('?page=application-forms',{action:'create-form',csrf:await csrf()});
    assert.equal(direct.status,303);
    const directEditor = (await request(new URL(direct.location,base).search)).body;
    assert.equal((directEditor.match(/id="form-name"/g) || []).length,1);
    assert.ok(directEditor.indexOf('id="form-name"') < directEditor.indexOf('id="builder-fields"'));
    assert.match(directEditor,/data-inline-editor="true"/);
    assert.doesNotMatch(directEditor,/class="card builder-inspector"|class="card builder-library"/);
    assert.match(directEditor,/value="Untitled admissions form"/);
    assert.equal((await request('?page=application-forms',{action:'create-form',name:'Blocked',csrf:'wrong'})).status,403);
    assert.equal((await request('?page=application-forms',{action:'create-form',name:' ',csrf:await csrf()})).status,422);
    const created = await request('?page=application-forms',{action:'create-form',name:'International <sample>',csrf:await csrf()});
    assert.equal(created.status,303);
    const editUrl = new URL(created.location,base).search;
    const formId = new URL(created.location,base).searchParams.get('id');
    assert.ok(formId);
    let editor = await request(editUrl);
    assert.equal(editor.status,200); assert.match(editor.body,/Admissions forms/);
    assert.ok(editor.body.includes('page=application-form&amp;id=' + formId + '"'));
    const model = schema(editor.body); assert.equal(model.fields.length,0);
    const core = JSON.parse(editor.body.match(/<script[^>]*id="form-core-fields"[^>]*>([\s\S]*?)<\/script>/)[1]);
    for (const id of ['core_middle_name','core_suffix']) assert.equal(core.head.find(f=>f.id===id).required,false);
    for (const id of ['core_first_name','core_last_name','core_email']) {
        assert.equal(core.head.find(f=>f.id===id).required,true);
        assert.match(editor.body,new RegExp('id="core-editor-'+id+'-help"'));
    }
    const forged={...model,coreFieldText:{core_first_name:{required:false}}};
    assert.equal((await request(editUrl,{action:'save-form',csrf:await csrf(),revision:model.revision,schema:JSON.stringify(forged)})).status,422);
    const hideRequired={...model,hiddenCoreFields:['core_email']};
    assert.equal((await request(editUrl,{action:'save-form',csrf:await csrf(),revision:model.revision,schema:JSON.stringify(hideRequired)})).status,422);
    model.coreFieldText={core_first_name:{label:'Given name as reported',help:'Use <legal> name.'},core_email:{help:'Use a personal email.'}};
    model.description = 'Synthetic custom form';
    model.fields.push({id:'citizenship_note',type:'text',label:'Additional details',help:'',required:false,options:[]});
    for (const [id,label] of [['middle_name','Middle name'],['name_suffix','Suffix']]) model.fields.push({id,type:'text',label,help:'',required:false,options:[]});
    assert.equal((await request(editUrl,{action:'save-form',csrf:await csrf(),revision:model.revision,schema:JSON.stringify(model)})).status,200);
    assert.equal((await request(editUrl,{action:'save-form',csrf:await csrf(),revision:model.revision,schema:JSON.stringify(model)})).status,409);
    const mapPage=await request(editUrl+'&tab=mapping');assert.equal(mapPage.status,200);
    const currentRevision=schema((await request(editUrl)).body).revision;
    const map={version:1,rows:{core_first_name:{crm:'applicant.first_name',target:'person.first_name',existing:'review'}}};
    const mapped=await request(editUrl,{action:'save-field-mapping',csrf:await csrf(),revision:currentRevision,mapping:JSON.stringify(map),samples:JSON.stringify({core_first_name:'Must not be saved'})});
    assert.equal(mapped.status,200);assert.equal(JSON.parse(mapped.body).saved,true);
    assert.deepEqual(schema((await request(editUrl)).body).fieldMapping,map);
    assert.deepEqual(schema((await request(editUrl)).body).coreFieldText,model.coreFieldText,'Mapping save discarded core wording');
    const dryRun=await request(editUrl,{action:'preview-field-mapping',csrf:await csrf(),revision:JSON.parse(mapped.body).revision,mapping:JSON.stringify(map),samples:JSON.stringify({core_first_name:'Example'})});
    assert.equal(dryRun.status,200);assert.equal(JSON.parse(dryRun.body).payloads.persons.names[0].firstName,'Example');
    assert.doesNotMatch((await request(editUrl)).body,/Must not be saved/);
    assert.notEqual(schema((await request('?page=application-form&id=general')).body).description,model.description);
    assert.match((await request('?page=application-forms')).body,/International &lt;sample&gt;/);
    const recordsBeforePreview=(await request('?page=admissions')).body.match(/<tr data-record/g)||[];
    const preview=await request('?page=application-form-preview&id='+formId);assert.equal(preview.status,200);
    assert.match(preview.body,/data-readonly-preview/);assert.match(preview.body,/Synthetic custom form/);
    assert.match(preview.body,/id="preview-core-core_middle_name"/);assert.match(preview.body,/id="preview-core-core_suffix"/);
    assert.match(preview.body,/Given name as reported/);assert.match(preview.body,/Use &lt;legal&gt; name\./);
    assert.match(preview.body,/aria-describedby="preview-core-core_first_name-help"/);
    assert.doesNotMatch(preview.body,/id="answer-middle_name"|id="answer-name_suffix"/);
    assert.equal(schema((await request(editUrl)).body).fields.length,1,'Optional name questions duplicated in editor');
    assert.doesNotMatch(preview.body,/name="action" value="save-application"|data-draft-key=/);
    assert.equal((await request('?page=application-form-preview&id='+formId,{action:'save-application',csrf:await csrf(),form_id:formId,revision:'2',applicant_first_name:'Must not',applicant_last_name:'Save',status:'Draft'})).status,405);
    assert.equal(((await request('?page=admissions')).body.match(/<tr data-record/g)||[]).length,recordsBeforePreview.length,'Preview created an application');
    const portalUrl='?page=application-form-preview&id='+formId+'&portal=1';
    assert.match((await request(editUrl)).body,/Portal preview/);
    const portal=await request(portalUrl);assert.equal(portal.status,200);
    assert.match(portal.body,/<title>Admissions \| CoCampus<\/title>/);
    assert.match(portal.body,/data-portal-preview/);
    assert.match(portal.body,/name="color-scheme" content="light"/);
    assert.doesNotMatch(portal.body,/theme-init\.js/);
    assert.match(portal.body,/id="portal-preview-confirmation" hidden/);
    assert.match(portal.body,/Given name as reported/);
    assert.doesNotMatch(portal.body,/aria-label="Main navigation"|data-draft-key=|data-preview-navigation/);
    assert.equal((await request(portalUrl,{action:'save-application',csrf:await csrf(),form_id:formId})).status,405);
    assert.equal(((await request('?page=admissions')).body.match(/<tr data-record/g)||[]).length,recordsBeforePreview.length,'Portal preview created an application');
    assert.equal((await request('?page=application-form-preview&id=missing')).status,404);
    await role('admissions');
    const dashboard=await request('?page=admissions');
    assert.match(dashboard.body,/<dialog id="new-application-dialog"[\s\S]*?id="start-admissions-application"[\s\S]*?<\/dialog>/);
    assert.match(dashboard.body,/data-application-chooser/);
    const chooser=await request('?page=application-start');assert.equal(chooser.status,200);assert.match(chooser.body,/International &lt;sample&gt;/);
    assert.equal((await request('?page=application-form-preview&id='+formId)).status,403);
    assert.equal((await request(portalUrl)).status,403);
    const entry = await request('?page=application-edit&form=' + formId);
    const general = await request('?page=application-edit');
    assert.equal(entry.status,200); assert.match(entry.body,/Synthetic custom form/);
    assert.match(entry.body,/Given name as reported/);assert.match(entry.body,/aria-describedby="applicant-first-name-help"/);
    assert.match(entry.body,/Use &lt;legal&gt; name\./);assert.match(entry.body,/Use a personal email\./);
    assert.doesNotMatch(general.body,/Given name as reported/);
    for (const name of ['applicant_middle_name','applicant_suffix']) {
        const tag=entry.body.match(new RegExp('<input[^>]*name="'+name+'"[^>]*>'))?.[0]; assert.ok(tag); assert.doesNotMatch(tag,/\srequired(?:\s|>)/);
    }
    assert.doesNotMatch(entry.body,/id="answer-middle_name"|id="answer-name_suffix"/);
    assert.notEqual(entry.body.match(/data-draft-key="([^"]*)"/)[1],general.body.match(/data-draft-key="([^"]*)"/)[1]);
    const saved = await request('?page=application-edit&form=' + formId,{action:'save-application',csrf:field(entry.body,'csrf'),revision:field(entry.body,'revision'),form_id:formId,applicant_first_name:'Synthetic',applicant_last_name:'Student',applicant_middle_name:'Example <middle>',applicant_suffix:'Jr.',applicant_email:'',status:'Draft','answers[citizenship_note]':'Keep this answer'});
    assert.equal(saved.status,303);
    const recordUrl = new URL(saved.location,base).search;
    assert.match((await request(recordUrl)).body,/Keep this answer/);
    const identity=(await request(recordUrl)).body;
    assert.match(identity,/name="applicant_middle_name" value="Example &lt;middle&gt;"/);assert.match(identity,/name="applicant_suffix" value="Jr\."/);
    assert.match((await request('?page=admissions')).body,/International &lt;sample&gt;/);
    await role('admissions_admin');
    editor = await request(editUrl); const revised = schema(editor.body); revised.fields=[];
    revised.coreFieldText={core_first_name:{label:'Updated first name',help:'Updated guidance.'}};
    revised.hiddenCoreFields=['core_middle_name','core_suffix'];
    assert.equal((await request(editUrl,{action:'save-form',csrf:await csrf(),revision:revised.revision,schema:JSON.stringify(revised)})).status,200);
    const historical = (await request(recordUrl)).body;
    assert.match(historical,/Keep this answer/);assert.match(historical,/Given name as reported/);assert.doesNotMatch(historical,/Updated guidance/);
    assert.match(historical,/name="applicant_middle_name" value="Example &lt;middle&gt;"/);
    const updatedEntry=(await request('?page=application-edit&form='+formId)).body;
    assert.match(updatedEntry,/Updated guidance/);
    assert.doesNotMatch(updatedEntry,/name="applicant_(middle_name|suffix)"/);
    for(const key of ['first_name','last_name','email'])assert.match(updatedEntry,new RegExp('name="applicant_'+key+'"[^>]* required'));
    const hiddenPreview=(await request('?page=application-form-preview&id='+formId)).body;
    assert.doesNotMatch(hiddenPreview,/id="preview-core-core_(middle_name|suffix)"/);
    assert.equal((await request('?page=application-form&id=missing')).status,404);
    assert.equal((await request('?page=application-edit&form=missing')).status,404);
    console.log('Admissions forms HTTP passed: role/CSRF checks, creation, independent editing, stale saves, selection, recovery keys, and snapshots.');
})().catch(error => { console.error(error); process.exitCode=1; });
