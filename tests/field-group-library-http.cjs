const assert=require('node:assert/strict');const base=process.env.CRM_TEST_BASE_URL;if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Use isolated preview wrapper');let cookie='';
async function request(route,fields){const r=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});if(r.headers.get('set-cookie'))cookie=r.headers.get('set-cookie').split(';')[0];const text=await r.text();assert.doesNotMatch(text,/Warning:|Fatal error:|Deprecated:/);return {status:r.status,text,location:r.headers.get('location')};}
function model(text,id){const match=text.match(new RegExp('<script[^>]+id="'+id+'"[^>]*>([\\s\\S]*?)</script>'));assert.ok(match,id);return JSON.parse(match[1]);}
async function token(){return (await request('?page=work')).text.match(/name="csrf" value="([^"]+)"/)[1];}
async function role(value){assert.equal((await request('?page=work',{action:'demo-role',role:value,csrf:await token()})).status,303);}
(async()=>{
    for(const value of ['admissions','admissions_admin','recruitment','recruitment_admin','scholarships_admin','employment_admin']){await role(value);for(const route of ['field-groups','field-group&id=permanent-address','field-group-preview&id=permanent-address'])assert.equal((await request('?page='+route)).status,403);assert.equal((await request('?page=field-groups',{action:'create-group',name:'Denied',csrf:await token()})).status,403);}
    await role('admin');const list=await request('?page=field-groups');assert.equal(list.status,200);assert.match(list.text,/FORM TOOLS/);assert.match(list.text,/Permanent address/);
    assert.equal((await request('?page=field-groups',{action:'create-group',name:'Denied',csrf:'invalid'})).status,403);
    const created=await request('?page=field-groups',{action:'create-group',name:'Synthetic contact group',csrf:await token()});assert.equal(created.status,303);const id=created.location.match(/id=([^&]+)/)[1];
    const editor=await request('?page=field-group&id='+id);assert.equal(editor.status,200);assert.match(editor.text,/Field group editor/);assert.match(editor.text,/Save group/);assert.doesNotMatch(editor.text,/data-add-field="step"/);
    let schema=model(editor.text,'application-schema');schema.fields=[{id:'contact','type':'text',label:'Contact note',help:'',required:false,options:[]}];
    const save=await request('?page=field-group&id='+id,{action:'save-form',csrf:await token(),revision:'1',schema:JSON.stringify(schema)});assert.equal(save.status,200);const saved=JSON.parse(save.text).schema;assert.equal(saved.revision,2);
    assert.equal((await request('?page=field-group&id='+id,{action:'save-form',csrf:await token(),revision:'1',schema:JSON.stringify(schema)})).status,409);
    assert.equal((await request('?page=field-group&id='+id,{action:'save-form',csrf:'invalid',revision:'2',schema:JSON.stringify(schema)})).status,403);
    const insertion=await request('?page=application-form');const catalog=model(insertion.text,'field-group-catalog');assert.equal(catalog[id].version,2);assert.equal(catalog[id].fields[0].label,'Contact note');
    const preview=await request('?page=field-group-preview&id='+id);assert.equal(preview.status,200);assert.match(preview.text,/Contact note/);assert.match(preview.text,/form-preview.js/);
    assert.equal((await request('?page=field-group-preview&id='+id,{action:'save-form',csrf:await token(),revision:'2',schema:JSON.stringify(schema)})).status,405);
    const copied=await request('?page=field-groups',{action:'duplicate-group',group_id:id,csrf:await token()});assert.equal(copied.status,303);assert.notEqual(copied.location,created.location);
    assert.equal((await request('?page=field-groups',{action:'archive-group',group_id:id,revision:'2',csrf:await token()})).status,303);
    assert.equal(model((await request('?page=application-form')).text,'field-group-catalog')[id],undefined);
    assert.equal((await request('?page=field-groups',{action:'restore-group',group_id:id,revision:'2',csrf:await token()})).status,303);
    assert.equal(model((await request('?page=application-form')).text,'field-group-catalog')[id].version,2);
    assert.equal((await request('?page=field-group&id=missing')).status,404);
    const attendance = await request('?page=field-group&id=high-school-attendance');
    const attendanceFields = model(attendance.text,'application-schema').fields;
    assert.deepEqual(attendanceFields.slice(0, 5).map(field => [field.id, field.width]), [
        ['institution', 'full'], ['start_month', 'half'], ['start_year', 'half'],
        ['end_month', 'half'], ['end_year', 'half'],
    ]);
    for (const field of attendanceFields.filter(field => ['start_month','end_month'].includes(field.id))) {
        assert.equal(field.type, 'select');
        assert.equal(field.listId, 'delivered_months');
        assert.equal(field.choiceOrder, 'code');
    }
    const attendancePreview = await request('?page=field-group-preview&id=high-school-attendance');
    assert.equal(attendancePreview.status, 200);
    assert.match(attendancePreview.text, /value="01"[^>]*>January<[^]*value="02"[^>]*>February<[^]*value="12"[^>]*>December</);
    assert.ok(model(attendance.text,'validation-list-catalog').some(list => list.id === 'delivered_months' && list.builtIn));
    assert.doesNotMatch((await request('?page=validation-lists')).text, /id=delivered_months/);
    assert.equal((await request('?page=validation-list-edit&id=delivered_months')).status, 404);
    const mapping=await request('?page=application-form&tab=mapping');assert.match(mapping.text,/data-crm-only="true"/);assert.match(mapping.text,/mapping-crm-only-badge/);
    console.log('Field group library HTTP passed: admin boundaries, shared editor, CRUD/archive/restore, picker versions, preview read-only checks, CSRF/stale saves and CRM-only badges.');
})().catch(error=>{console.error(error.message);process.exitCode=1;});
