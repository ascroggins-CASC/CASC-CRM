const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Use isolated preview wrapper');let cookie='';
async function request(route,fields){const r=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});if(r.headers.get('set-cookie'))cookie=r.headers.get('set-cookie').split(';')[0];const text=await r.text();assert.doesNotMatch(text,/Warning:|Fatal error:|Deprecated:/);return {status:r.status,text,location:r.headers.get('location')};}
async function token(){const r=await request('?page=work');return r.text.match(/name="csrf" value="([^"]+)"/)[1];}
async function role(value){assert.equal((await request('?page=work',{action:'demo-role',role:value,csrf:await token()})).status,303);}
(async()=>{
    await role('admin');
    const saved=await request('?page=application-edit',{action:'save-application',csrf:await token(),revision:'1',form_id:'general',applicant_first_name:'Synthetic',applicant_last_name:'Import',applicant_email:'import@example.test',status:'Draft'});
    // General form revisions can have changed in earlier suites; read the real revision and retry once.
    let location=saved.location;
    if(saved.status!==303){const page=await request('?page=application-edit');const revision=page.text.match(/name="revision" value="([^"]+)"/)[1];const retry=await request('?page=application-edit',{action:'save-application',csrf:await token(),revision,form_id:'general',applicant_first_name:'Synthetic',applicant_last_name:'Import',applicant_email:'import@example.test',status:'Draft'});assert.equal(retry.status,303);location=retry.location;}
    const id=location.match(/id=([^&]+)/)[1];
    const edit=await request('?page=application-edit&id='+id);assert.match(edit.text,/Review Colleague import/);
    const review=await request('?page=application-import&id='+id);assert.equal(review.status,200);assert.match(review.text,/Question coverage/);assert.match(review.text,/Resolved Colleague person GUID/);assert.match(review.text,/No value; omitted|Saved value/);
    assert.equal((await request('?page=application-import&id='+id,{action:'prepare-application-import',csrf:await token(),revision:'1',mapping_revision:'1',person_guid:'10000000-0000-4000-8000-000000000001'})).status,403,'Role simulator prepared an executable package');
    for(const value of ['admissions','admissions_admin','recruitment','scholarships','employment']){await role(value);assert.equal((await request('?page=application-import&id='+id)).status,403);}
    await role('admin');assert.equal((await request('?page=application-import&id=APP-MISSING')).status,404);
    console.log('Application import HTTP passed: saved-answer coverage, admin review, missing records, department restrictions and simulator write denial.');
})().catch(error=>{console.error(error);process.exitCode=1;});
