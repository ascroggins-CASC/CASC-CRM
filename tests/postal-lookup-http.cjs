const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Use isolated preview wrapper');let cookie='';
async function request(route,fields){const response=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});if(response.headers.get('set-cookie'))cookie=response.headers.get('set-cookie').split(';')[0];const body=await response.text();assert.doesNotMatch(body,/Warning:|Fatal error:|Parse error:|Deprecated:/);return {body,status:response.status,location:response.headers.get('location')};}
function field(body,name){const result=body.match(new RegExp('name="'+name+'" value="([^"]+)"'));assert.ok(result,name);return result[1];}
async function token(){return field((await request('?page=work')).body,'csrf');}
async function role(value){assert.equal((await request('?page=work',{action:'demo-role',role:value,csrf:await token()})).status,303);}
function schema(body){return JSON.parse(body.match(/<script[^>]*id="application-schema"[^>]*>([\s\S]*?)<\/script>/)[1]);}
(async()=>{
    await role('admin');const page=await request('?page=api-config');assert.equal(page.status,200);assert.match(page.body,/id="postal-test-button"/);const revision=field(page.body,'postal_revision');
    assert.match(page.body,/<div class="postal-settings-actions">\s*<button[^>]*id="open-postal-test"[^>]*>Test lookup<\/button>\s*<button[^>]*id="add-postal-provider"[^>]*>[^]*?Add New<\/button>/);
    const definitionInput={name:'Fixture postal service',url:'https://postal.example.com/{country}/{zip}',auth:'bearer',secret:'fixture-private-token',city:'/city',state:'/state',stateName:'/stateName'};
    const providerRequest={action:'test-postal-provider',postal_revision:revision,csrf:await token(),definition:JSON.stringify(definitionInput),zip:'invalid'};
    assert.equal((await request('?page=api-config',{...providerRequest,csrf:'invalid'})).status,403);
    const invalidTest=await request('?page=api-config',providerRequest);assert.equal(invalidTest.status,422);assert.match(invalidTest.body,/five-digit/);
    const untested=await request('?page=api-config',{...providerRequest,action:'save-postal-provider'});
    assert.equal(untested.status,422);assert.match(untested.body,/Test these exact settings/);assert.doesNotMatch(untested.body,/fixture-private-token/);
    const settings={action:'save-postal-settings',postal_revision:revision,provider:'zippopotamus',country:'US',behavior:'suggest',enabled:'1',csrf:await token()};
    assert.equal((await request('?page=api-config',{...settings,csrf:'invalid'})).status,403);
    const saved=await request('?page=api-config',settings);assert.equal(saved.status,303,saved.body);
    assert.equal((await request('?page=api-config',settings)).status,409);
    const after=await request('?page=api-config'),newRevision=field(after.body,'postal_revision');assert.equal((await request('?page=api-config',{...settings,postal_revision:newRevision,provider:'http://internal'})).status,422);
    await role('admissions_admin');assert.equal((await request('?page=api-config',settings)).status,403);
    assert.equal((await request('?page=api-config',{...providerRequest,csrf:await token(),postal_revision:newRevision})).status,403);
    const created=await request('?page=application-forms',{action:'create-form',name:'Postal fixture',csrf:await token()});assert.equal(created.status,303);const route=new URL(created.location,base).search,id=new URL(created.location,base).searchParams.get('id');
    const definition=schema((await request(route)).body);definition.fields=['zip','city','state','country'].map(id=>({id,type:'text',label:id,help:'',options:[],required:false}));definition.fields[0].postalLookup={city:'city',state:'state',country:'country'};
    const formSaved=await request(route,{action:'save-form',csrf:await token(),revision:String(definition.revision),schema:JSON.stringify(definition)});assert.equal(formSaved.status,200,formSaved.body);
    const savedDefinition=schema((await request(route)).body);assert.deepEqual(savedDefinition.fields[0].postalLookup,definition.fields[0].postalLookup);
    const preview=await request('?page=application-form-preview&id='+id);assert.equal(preview.status,200);assert.match(preview.body,/data-postal-binding=/);assert.match(preview.body,/postal-lookup\.js/);assert.match(preview.body,/"enabled":true/);
    const registration=await request('applicant.php?view=register');
    assert.equal(registration.status,200);
    assert.match(registration.body,/data-postal-scope/);
    assert.match(registration.body,/data-postal-binding=[^>]+international/);
    assert.match(registration.body,/"applicantRegistration":true/);
    assert.match(registration.body,/"enabled":true/);
    const lookup={action:'postal-lookup',zip:'10001',country:'US',csrf:field(registration.body,'csrf'),revision:'0'};
    assert.equal((await request('applicant.php?view=register',{...lookup,csrf:'invalid'})).status,403);
    assert.equal((await request('applicant.php',lookup)).status,403);
    assert.equal((await request('applicant.php?view=register',lookup)).status,409);
    const bad=structuredClone(savedDefinition);bad.fields[0].postalLookup.state='missing';assert.equal((await request(route,{action:'save-form',csrf:await token(),revision:String(savedDefinition.revision),schema:JSON.stringify(bad)})).status,422);
    for(const value of ['admissions','recruitment_admin','employment_admin','scholarships_admin']){await role(value);assert.equal((await request('?page=api-config',settings)).status,403);}
    await role('admin');assert.equal((await request('?page=api-config',{...settings,postal_revision:newRevision,enabled:'0',csrf:await token()})).status,303);
    console.log('Postal HTTP passed: Administrator settings, CSRF, revisions, custom provider test requirement, editor bindings, preview assets and department restrictions.');
})().catch(error=>{console.error(error);process.exitCode=1;});
