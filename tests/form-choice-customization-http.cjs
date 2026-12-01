const assert=require('node:assert/strict');
const base=process.env.CRM_TEST_BASE_URL;
if(!base||!process.env.CRM_STAFF_STORE)throw new Error('Run with the isolated preview wrapper');
let cookie='';
async function request(route,fields){
    const response=await fetch(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(cookie?{Cookie:cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?new URLSearchParams(fields):undefined});
    if(response.headers.get('set-cookie'))cookie=response.headers.get('set-cookie').split(';')[0];
    const body=await response.text();assert.doesNotMatch(body,/Warning:|Fatal error:|Deprecated:/);return {status:response.status,body,location:response.headers.get('location')};
}
function json(body,id){const match=body.match(new RegExp('id="'+id+'">([\\s\\S]*?)<\\/script>'));assert.ok(match,id);return JSON.parse(match[1]);}
async function token(){return (await request('?page=work')).body.match(/name="csrf" value="([^"]*)"/)[1];}
async function role(role){assert.equal((await request('?page=work',{action:'demo-role',role,csrf:await token()})).status,303);}
(async()=>{
    await role('admissions_admin');
    const created=await request('?page=application-forms',{action:'create-form',name:'Scoped choice fixture',csrf:await token()});assert.equal(created.status,303);
    const route=new URL(created.location,base).search;
    const editor=await request(route);assert.equal(editor.status,200);assert.match(editor.body,/choice-customizer\.js/);assert.match(editor.body,/id="customize-choices-dialog"/);
    const schema=json(editor.body,'application-schema');const list=json(editor.body,'validation-list-catalog').find(list=>list.id==='student_type');
    const popup={action:'editor-choice-page',csrf:await token(),list_id:list.id,revision:String(list.revision),excluded_choices:'["TRANSFER"]',page:'1'};
    const before=await request(route,popup);assert.equal(before.status,200);assert.equal(JSON.parse(before.body).hiddenCount,1);assert.equal(JSON.parse(before.body).items.length,3);
    assert.equal((await request(route,{...popup,csrf:'invalid'})).status,403);
    assert.equal((await request(route,{...popup,revision:'0'})).status,409);
    schema.fields=[{id:'student_kind',type:'select',label:'Student type',help:'',required:false,options:[],listId:'student_type',excludedChoices:['TRANSFER']}];
    const saved=await request(route,{action:'save-form',csrf:await token(),revision:String(schema.revision),schema:JSON.stringify(schema)});assert.equal(saved.status,200);
    const returned=JSON.parse(saved.body).schema;assert.deepEqual(returned.fields[0].options,[],'Definitions should keep a list reference, not duplicate shared choices');assert.deepEqual(returned.fields[0].excludedChoices,['TRANSFER']);
    const id=new URL(created.location,base).searchParams.get('id');
    const previewRoute='?page=application-form-preview&id='+id;
    const preview=await request(previewRoute);assert.equal(preview.status,200);assert.doesNotMatch(preview.body,/<option value="TRANSFER"/);assert.match(preview.body,/<option value="FIRST"/);
    const search=await request(previewRoute,{action:'search-form-choices',csrf:await token(),list_id:'student_type',list_revision:String(list.revision),field_id:'student_kind',code:'TRANSFER',query:'',excluded_choices:'[]'});
    assert.equal(search.status,200);assert.deepEqual(JSON.parse(search.body).items,[]);
    const after=await request(route,{...popup,csrf:await token()});assert.equal(after.body,before.body,'Form customization modified source choices');
    for(const selected of ['admissions','recruitment_admin','scholarships_admin']){await role(selected);assert.equal((await request(route,{...popup,csrf:await token()})).status,403,selected+' accessed another module editor');}
    await role('recruitment_admin');
    const recruitment=await request('?page=recruitment-form');const recruitmentList=json(recruitment.body,'validation-list-catalog').find(list=>list.id==='student_type');
    assert.equal((await request('?page=recruitment-form',{...popup,csrf:await token(),revision:String(recruitmentList.revision)})).status,200,'Recruitment Admin cannot customize shared choices');
    assert.equal((await request('?page=validation-lists')).status,403,'Choice customization granted shared-list management');
    await role('admissions_admin');
    assert.equal((await request('?page=application-forms',{action:'delete-form',csrf:await token(),form_id:id,revision:String(returned.revision)})).status,303);
    console.log('Form choice HTTP passed: read-only popup, CSRF/stale checks, scoped saves and previews, hidden search choices, source immutability and module permissions.');
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
