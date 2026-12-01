const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Use the isolated preview wrapper');
let cookie='';
async function request(route,fields){const r=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});if(r.headers.get('set-cookie'))cookie=r.headers.get('set-cookie').split(';')[0];const text=await r.text();assert.doesNotMatch(text,/Warning:|Fatal error:|Deprecated:/);return {status:r.status,text,location:r.headers.get('location')};}
function field(text,key){const m=text.match(new RegExp('name="'+key+'" value="([^"]*)"'));assert.ok(m,key);return m[1];}
async function token(){return field((await request('?page=work')).text,'csrf');}
async function role(value){assert.equal((await request('?page=work',{action:'demo-role',role:value,csrf:await token()})).status,303);}
(async()=>{
    await role('admin');
    const created=await request('?page=recruitment-forms',{action:'create-form',csrf:await token(),name:'Campus visit inquiry'});assert.equal(created.status,303);
    const id=new URL(created.location,base).searchParams.get('id');
    await role('recruitment');
    const recruitment=await request('?page=recruiting');assert.equal(recruitment.status,200);
    assert.match(recruitment.text,/data-inquiry-chooser aria-haspopup="dialog" aria-controls="new-inquiry-dialog"/);
    assert.match(recruitment.text,/<dialog id="new-inquiry-dialog"[\s\S]*id="start-recruitment-inquiry"/);
    assert.match(recruitment.text,new RegExp('value="'+id+'">Campus visit inquiry'));
    assert.doesNotMatch(recruitment.text,/Open inquirer form in a new tab|>My Work<|href="\.\/inquire.php"/);
    assert.match(recruitment.text,/<h2>Follow-ups<\/h2>/);assert.match(recruitment.text,/<h2>Recent activity<\/h2>/);
    assert.equal((await request('?page=inquiry-start')).status,200);
    const selected=await request('?page=inquiry-new&form='+id);assert.equal(selected.status,200);assert.match(selected.text,/<h1>Campus visit inquiry<\/h1>/);assert.match(selected.text,new RegExp('name="form_id" value="'+id+'"'));
    assert.doesNotMatch(selected.text,/Open the inquirer form in a new tab/);
    assert.equal((await request('?page=inquiry-new&form=missing')).status,404);
    assert.match((await request('')).text,/<h1>Recruitment<\/h1>/);
    await role('admissions');assert.equal((await request('?page=inquiry-start')).status,403);
    const admissions=await request('');assert.match(admissions.text,/<h1>Admissions<\/h1>/);assert.match(admissions.text,/aria-label="Admissions overview"/);
    await role('scholarships');assert.match((await request('')).text,/<h1>Scholarships<\/h1>/);
    assert.match((await request('?page=work')).text,/<h1>Choose a workspace<\/h1>/);
    await role('admin');assert.equal((await request('?page=recruitment-forms',{action:'delete-form',csrf:await token(),form_id:id,revision:'1'})).status,303);
    console.log('Module workspace HTTP passed: inquiry chooser/fallback, selected form identity, permissions, module landing pages and retired My Work navigation.');
})().catch(e=>{console.error(e);process.exitCode=1;});
