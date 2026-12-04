const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Use the isolated preview wrapper');
let cookie='';
async function request(route,fields){const r=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});if(r.headers.get('set-cookie'))cookie=r.headers.get('set-cookie').split(';')[0];const text=await r.text();assert.doesNotMatch(text,/Warning:|Fatal error:|Deprecated:/);return {status:r.status,text,location:r.headers.get('location')};}
function field(text,key){const m=text.match(new RegExp('name="'+key+'" value="([^"]*)"'));assert.ok(m,key);return m[1];}
async function token(){return field((await request('?page=work')).text,'csrf');}
async function role(value){assert.equal((await request('?page=work',{action:'demo-role',role:value,csrf:await token()})).status,303);}
(async()=>{
    await role('admin');const config=await request('?page=crm-config&tab=modules');
    const enabled=new URLSearchParams({action:'save-crm-config',csrf:await token(),module_revision:field(config.text,'module_revision')});['admissions','recruitment','scholarships','employment'].forEach(x=>enabled.append('enabled[]',x));assert.equal((await request('?page=crm-config',enabled)).status,303);
    for(const [prefix,admin] of [['scholarship','scholarships_admin'],['employment','employment_admin']]){
        for(const candidate of ['admissions_admin','recruitment_admin','scholarships','employment',admin,'admin']){
            await role(candidate);const allowed=[admin,'admin'].includes(candidate);
            assert.equal((await request('?page='+prefix+'-forms')).status,allowed?200:403,candidate+' '+prefix);
            if(!allowed)assert.equal((await request('?page='+prefix+'-forms',{action:'create-form',csrf:await token()})).status,403);
        }
        assert.equal((await request('?page='+prefix+'-forms',{action:'create-form',csrf:'invalid'})).status,403);
        const created=await request('?page='+prefix+'-forms',{action:'create-form',csrf:await token()});assert.equal(created.status,303);
        const url=new URL(created.location,base),id=url.searchParams.get('id');const editor=await request(url.search);assert.equal(editor.status,200);assert.match(editor.text,/id="form-editor"/);assert.doesNotMatch(editor.text,/href="[^"]*&amp;tab=mapping"/);
        const schema=JSON.parse(editor.text.match(/id="application-schema">([\s\S]*?)<\/script>/)[1]);schema.name='Synthetic '+prefix+' form';schema.fields=[{id:'example',type:'text',label:'Example question',help:'',required:false,options:[]}];
        const payload={action:'save-form',csrf:await token(),revision:'1',schema:JSON.stringify(schema)};assert.equal((await request(url.search,payload)).status,200);assert.equal((await request(url.search,payload)).status,409);
        assert.equal((await request('?page='+prefix+'-form-preview&id='+id)).status,200);assert.equal((await request('?page='+prefix+'-form-preview&id='+id,payload)).status,405);
        const other=prefix==='scholarship'?'employment':'scholarship';assert.equal((await request('?page='+other+'-form&id='+id)).status,404);
        assert.equal((await request('?page='+prefix+'-forms',{action:'delete-form',csrf:await token(),form_id:id,revision:'2'})).status,303);
        assert.equal((await request(url.search)).status,404);
    }
    const current=await request('?page=crm-config&tab=modules');const restore=new URLSearchParams({action:'save-crm-config',csrf:await token(),module_revision:field(current.text,'module_revision')});['admissions','recruitment','scholarships'].forEach(x=>restore.append('enabled[]',x));assert.equal((await request('?page=crm-config',restore)).status,303);
    assert.equal((await request('?page=employment-forms')).status,403);
    console.log('Additional module form HTTP passed: navigation, module admins, CSRF, create/edit/preview/delete, stale writes, module isolation and toggles.');
})().catch(e=>{console.error(e);process.exitCode=1;});
