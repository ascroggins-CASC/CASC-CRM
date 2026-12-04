const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Use isolated preview wrapper');let cookie='';
async function request(route,fields){const r=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),},body:fields instanceof FormData?fields:fields?new URLSearchParams(fields):undefined});if(r.headers.get('set-cookie'))cookie=r.headers.get('set-cookie').split(';')[0];const text=await r.text();assert.doesNotMatch(text,/Warning\b|Fatal error\b|Deprecated\b/);return {status:r.status,text,location:r.headers.get('location')};}
function field(text,key){const m=text.match(new RegExp('name="'+key+'" value="([^"]*)"'));assert.ok(m,key);return m[1];}
async function token(){return field((await request('?page=work')).text,'csrf');}
async function role(value){assert.equal((await request('?page=work',{action:'demo-role',role:value,csrf:await token()})).status,303);}
(async()=>{
    const payload={action:'save-event',name:'Synthetic upcoming visit',type:'Tour',location:'Synthetic campus',owner:'Recruitment office',description:'Test event',startAt:'2035-01-01T10:00',endAt:'2035-01-01T12:00',capacity:'40',revision:'0'};
    for(const candidate of ['admissions','scholarships','employment']){await role(candidate);assert.equal((await request('?page=event-edit')).status,403);assert.equal((await request('?page=event-edit',{...payload,csrf:await token()})).status,403);}
    await role('recruitment');assert.equal((await request('?page=event-edit')).status,200);
    assert.equal((await request('?page=event-edit',{...payload,csrf:'invalid'})).status,403);
    assert.equal((await request('?page=event-edit',{...payload,capacity:'0',csrf:await token()})).status,422);
    const csrf = await token();
    assert.equal((await request('?page=event-edit', {...payload, csrf, contactEmail: 'invalid email'})).status, 422);
    assert.equal((await request('?page=event-edit', {...payload, csrf, contactPhone: 'invalid phone'})).status, 422);
    const flyerPost = new FormData();
    for (const [key, value] of Object.entries({...payload, csrf, contactEmail: 'visits@example.com', contactPhone: '+1 (555) 010-0200 x12'})) flyerPost.set(key, value);
    flyerPost.set('flyer', new Blob(['<svg/>'], {type:'image/png'}), 'invalid.png');
    assert.equal((await request('?page=event-edit', flyerPost)).status, 422);
    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6zKsAAAAASUVORK5CYII=', 'base64');
    flyerPost.set('flyer', new Blob([png], {type:'image/png'}), 'flyer.png');
    const saved = await request('?page=event-edit', flyerPost);
    assert.equal(saved.status, 303);
    const management=await request('?page=recruiting-events');assert.match(management.text,/Create event/);assert.match(management.text,/Synthetic upcoming visit/);assert.doesNotMatch(management.text,/EVENT PLANNING/);
    const edit=management.text.match(/href="\.\/\?page=event-edit&amp;id=([^"&]+)"/);assert.ok(edit);const id=edit[1];
    const workspace=await request('?page=recruiting');assert.match(workspace.text,/id="recruitment-events" data-recruitment-panel="events"/);assert.match(workspace.text,/Synthetic upcoming visit/);
    const tabs=workspace.text.match(/<nav[^>]*data-recruitment-tabs>[\s\S]*?<\/nav>/)[0];assert.doesNotMatch(tabs,/Prospects|page=recruiting-events/);assert.match(tabs,/#recruitment-events/);
    assert.equal((await request('?page=event-edit&id='+id,{...payload,revision:'0',csrf:await token()})).status,409);
    assert.equal((await request('?page=event-edit&id='+id,{...payload,name:'Updated visit',revision:'1',csrf:await token()})).status,303);
    const details = await request('?page=event&id='+id);
    assert.match(details.text, /Updated visit/);
    assert.match(details.text, /href="mailto:visits@example\.com"/);
    assert.match(details.text, /href="tel:\+15550100200;ext=12"/);
    assert.match(details.text, /class="event-flyer" src="data:image\/png;base64,/);
    const visitor = await request('visit.php?event='+id);
    assert.equal(visitor.status, 200);
    assert.match(visitor.text,/No applicant account is needed/);
    assert.match(visitor.text, /contact for questions/i);
    assert.match(visitor.text, /class="event-flyer" src="data:image\/png;base64,/);
    const registration = {first_name:'Sample',last_name:'Visitor',email:'sample.visitor@example.com'};
    assert.equal((await request('visit.php?event='+id,{...registration,csrf:'invalid'})).status,403);
    assert.equal((await request('visit.php?event='+id,{...registration,csrf:field(visitor.text,'csrf')})).status,303);
    assert.equal((await request('visit.php?event='+id,{...registration,csrf:field(visitor.text,'csrf')})).status,303);
    assert.match((await request('visit.php?event='+id)).text,/Your preview registration was recorded/);
    const roster = await request('?page=event&id='+id);
    assert.equal((roster.text.match(/sample\.visitor@example\.com/g) || []).length, 1);
    assert.match((await request('?page=prospects')).text,/Sample Visitor/);
    const removal = await request('?page=event-edit&id='+id, {...payload, revision:'2', csrf:await token(), remove_flyer:'1', contactEmail:'', contactPhone:''});
    assert.equal(removal.status, 303);
    assert.doesNotMatch((await request('visit.php?event='+id)).text, /class="event-flyer"|Contact for questions/);
    assert.equal((await request('applicant.php?view=applications')).status,303);
    console.log('Recruitment events HTTP passed: staff roles, CSRF, creation/editing, stale saves, shared workspace list and sidebar placement.');
})().catch(e=>{console.error(e);process.exitCode=1;});
