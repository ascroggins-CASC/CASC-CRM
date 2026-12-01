const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Use isolated preview wrapper');let cookie='';
async function request(route,fields){const r=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});if(r.headers.get('set-cookie'))cookie=r.headers.get('set-cookie').split(';')[0];const text=await r.text();assert.doesNotMatch(text,/Warning:|Fatal error:|Deprecated:/);return {status:r.status,text,location:r.headers.get('location')};}
function field(text,key){const m=text.match(new RegExp('name="'+key+'" value="([^"]*)"'));assert.ok(m,key);return m[1];}
async function token(){return field((await request('?page=work')).text,'csrf');}
async function role(value){assert.equal((await request('?page=work',{action:'demo-role',role:value,csrf:await token()})).status,303);}
(async()=>{
    const payload={action:'save-event',name:'Synthetic upcoming visit',type:'Tour',location:'Synthetic campus',owner:'Recruitment office',description:'Test event',startAt:'2035-01-01T10:00',endAt:'2035-01-01T12:00',capacity:'40',revision:'0'};
    for(const candidate of ['admissions','scholarships','employment']){await role(candidate);assert.equal((await request('?page=event-edit')).status,403);assert.equal((await request('?page=event-edit',{...payload,csrf:await token()})).status,403);}
    await role('recruitment');assert.equal((await request('?page=event-edit')).status,200);
    assert.equal((await request('?page=event-edit',{...payload,csrf:'invalid'})).status,403);
    assert.equal((await request('?page=event-edit',{...payload,capacity:'0',csrf:await token()})).status,422);
    const saved=await request('?page=event-edit',{...payload,csrf:await token()});assert.equal(saved.status,303);
    const management=await request('?page=recruiting-events');assert.match(management.text,/Create event/);assert.match(management.text,/Synthetic upcoming visit/);assert.doesNotMatch(management.text,/EVENT PLANNING/);
    const edit=management.text.match(/href="\.\/\?page=event-edit&amp;id=([^"&]+)"/);assert.ok(edit);const id=edit[1];
    const workspace=await request('?page=recruiting');assert.match(workspace.text,/id="recruitment-events" data-recruitment-panel="events"/);assert.match(workspace.text,/Synthetic upcoming visit/);
    const tabs=workspace.text.match(/<nav[^>]*data-recruitment-tabs>[\s\S]*?<\/nav>/)[0];assert.doesNotMatch(tabs,/Prospects|page=recruiting-events/);assert.match(tabs,/#recruitment-events/);
    assert.equal((await request('?page=event-edit&id='+id,{...payload,revision:'0',csrf:await token()})).status,409);
    assert.equal((await request('?page=event-edit&id='+id,{...payload,name:'Updated visit',revision:'1',csrf:await token()})).status,303);
    assert.match((await request('?page=event&id='+id)).text,/Updated visit/);
    console.log('Recruitment events HTTP passed: staff roles, CSRF, creation/editing, stale saves, shared workspace list and sidebar placement.');
})().catch(e=>{console.error(e);process.exitCode=1;});
