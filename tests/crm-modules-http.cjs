const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;
if(!base||!process.env.CRM_STAFF_STORE) throw new Error('Run through the isolated preview wrapper');
let cookie='';
async function request(path,fields){const r=await fetch(base+path,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});if(r.headers.get('set-cookie'))cookie=r.headers.get('set-cookie').split(';')[0];const body=await r.text();assert.doesNotMatch(body,/Warning:|Fatal error:|Deprecated:/);return {status:r.status,body};}
function field(body,key){const match=body.match(new RegExp('name="'+key+'" value="([^"]*)"'));assert.ok(match,key);return match[1];}
async function role(value){const page=await request('?page=work');assert.equal((await request('?page=work',{action:'demo-role',role:value,csrf:field(page.body,'csrf')})).status,303);}
async function save(enabled,revision,csrf){const page=await request('?page=crm-config&tab=modules');const params=new URLSearchParams({action:'save-crm-config',module_revision:revision??field(page.body,'module_revision'),csrf:csrf??field(page.body,'csrf')});enabled.forEach(x=>params.append('enabled[]',x));return request('?page=crm-config',params);}
(async()=>{
    await role('admin');
    assert.equal((await request('?page=employment')).status,403);
    const initial=await request('?page=crm-config&tab=modules');assert.equal(initial.status,200);
    const revision=field(initial.body,'module_revision');
    assert.equal((await save(['employment'],revision,'invalid')).status,403);
    assert.equal((await save(['employment'],revision)).status,303);
    assert.equal((await save([],revision)).status,409);
    for(const route of ['admissions','application-form','recruiting','inquiry-new','scholarships'])assert.equal((await request('?page='+route)).status,403,route);
    assert.equal((await request('inquire.php')).status,403);
    const work=await request('?page=work');assert.doesNotMatch(work.body,/class="nav-link[^"]*" href="\.\/\?page=admissions"/);
    assert.equal((await request('?page=application-form',{action:'save-form',csrf:field(work.body,'csrf'),revision:'1',schema:'{}'})).status,403);
    for(const route of ['employment','employment-students','employment-records','employment-surveys','employment-reporting','employment-config'])assert.equal((await request('?page='+route)).status,200,route);
    await role('employment');
    assert.equal((await request('?page=employment')).status,200);
    assert.equal((await request('?page=employment-config')).status,403);
    assert.equal((await request('?page=crm-config')).status,403);
    const staffWork=await request('?page=work');
    assert.equal((await request('?page=crm-config',{action:'save-crm-config',csrf:field(staffWork.body,'csrf'),module_revision:'new'})).status,403);
    await role('employment_admin');assert.equal((await request('?page=employment-config')).status,200);
    await role('admissions_admin');assert.equal((await request('?page=employment')).status,403);
    await role('admin');assert.equal((await save(['admissions','recruitment','scholarships'])).status,303);
    assert.equal((await request('?page=admissions')).status,200);assert.equal((await request('?page=employment')).status,403);
    console.log('CRM module HTTP passed: configuration, CSRF/revisions, disabled GET/POST/intake, recovery, employment roles and re-enabling.');
})().catch(e=>{console.error(e);process.exitCode=1;});
