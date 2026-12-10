// Real authentication against isolated synthetic accounts on a temporary localhost server.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const {spawn,execFileSync} = require('node:child_process');
const root=path.resolve(__dirname,'..');
const php=path.join(process.env.TEMP,'crm-php-runtime','php','php.exe');
const directory=fs.mkdtempSync(path.join(os.tmpdir(),'crm-staff-http-'));
const env={...process.env,CRM_STAFF_STORE:path.join(directory,'staff-users.json'),CRM_THEME_STORE:path.join(directory,'site-theme.json')};
const lanIp=process.env.CRM_TEST_LAN_IP || '';
const httpsStaff=process.env.CRM_TEST_HTTPS_STAFF === '1';
assert.ok(!lanIp || !httpsStaff, 'Use either the HTTPS staff fixture or the LAN fixture');
const router=path.join(directory,'staff-router.php');
if (httpsStaff) {
    env.CRM_TEST_ROOT=root;
    delete env.CRM_STAFF_FPM;
    delete env.CRM_APPLICANT_FPM;
    fs.writeFileSync(router, "<?php\n"
        + "define('App\\\\Core\\\\PHP_SAPI', 'fpm-fcgi');\n"
        + "$_SERVER['HTTPS'] = 'on';\n"
        + "$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);\n"
        + "$file = $path === '/' ? 'index.php' : basename($path);\n"
        + "if (!in_array($file, ['index.php', 'login.php', 'logout.php', 'applicant.php'], true)) { http_response_code(404); exit; }\n"
        + "if ($file === 'applicant.php' && isset($_GET['test_plain_http'])) { $_SERVER['HTTPS'] = 'off'; }\n"
        + "require getenv('CRM_TEST_ROOT') . '/public/' . $file;\n");
}
if(lanIp){assert.ok(net.isIPv4(lanIp));env.CRM_LAN_PREVIEW_IP=lanIp;env.CRM_LAN_PREVIEW_SUBNET=lanIp+'/32';}
const password='Synthetic test passphrase 2026!';
let server,base;
function lanRequest(url,options){return new Promise((resolve,reject)=>{
    const request=require('node:http').request(url,{method:options.method,headers:{...options.headers,Host:lanIp+':8000'}},response=>{
        let body='';response.setEncoding('utf8');response.on('data',chunk=>body+=chunk);response.on('end',()=>resolve({status:response.statusCode,headers:{get:key=>{const value=response.headers[key.toLowerCase()];return Array.isArray(value)?value[0]:value||null;}},text:async()=>body}));
    });request.on('error',reject);if(options.body)request.write(options.body.toString());request.end();
});}
async function availablePort(){return new Promise(resolve=>{const probe=net.createServer();probe.listen(0,'127.0.0.1',()=>{const port=probe.address().port;probe.close(()=>resolve(port));});});}
class Browser {
    cookie='';
    async request(route, fields){
        const form=new URLSearchParams();
        Object.entries(fields||{}).forEach(([key,value])=>(Array.isArray(value)?value:[value]).forEach(item=>form.append(key,item)));
        const response=await (lanIp?lanRequest:fetch)(base+route,{method:fields?'POST':'GET',redirect:'manual',headers:{...(this.cookie?{Cookie:this.cookie}:{}),...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{})},body:fields?form:undefined});
        if(response.headers.get('set-cookie'))this.cookie=response.headers.get('set-cookie').split(';')[0];
        const body=await response.text();
        if(/Fatal error:|Warning:|Deprecated:/.test(body))throw new Error('PHP error on authentication route '+route);
        return {status:response.status,body,location:response.headers.get('location')};
    }
    async login(username, secret=password){const page=await this.request('/login.php');return this.request('/login.php',{username,password:secret,csrf:field(page.body,'csrf')});}
    async csrf(){return field((await this.request('/?page=work')).body,'csrf');}
}
function field(body,name){const match=body.match(new RegExp('name="'+name+'" value="([^"]*)"'));assert.ok(match,name);return match[1];}
(async()=>{
    execFileSync(php,[path.join(__dirname,'auth-fixture.php')],{env,stdio:'pipe'});
    execFileSync(php,[path.join(root,'scripts','initialize-workspace-configuration.php')],{env,stdio:'pipe'});
    const port=await availablePort();const bind=lanIp||'127.0.0.1';base='http://'+bind+':'+port;
    server=spawn(php,['-S',bind+':'+port,'-t','public',...(httpsStaff?[router]:[])],{cwd:root,env,windowsHide:true,stdio:'ignore'});
    let ready=false;
    for(let i=0;i<50;i++){try{await (await fetch(base+'/login.php')).arrayBuffer();ready=true;break;}catch{await new Promise(resolve=>setTimeout(resolve,50));}}
    assert.ok(ready,'Isolated auth server did not start');
    if (httpsStaff) {
        const plain = await fetch(base+'/applicant.php?test_plain_http=1', {headers:{HTTPS:'on'}});
        assert.equal(plain.status,404,'A client header enabled applicant mode over HTTP');
        const enabled = await fetch(base+'/applicant.php');
        assert.equal(enabled.status,503);
        assert.match(await enabled.text(),/The applicant portal is temporarily unavailable/,'HTTPS FastCGI did not reach applicant-provider configuration');
    }
    const admin=new Browser();
    assert.equal((await admin.request('/?page=work')).status,303);
    assert.equal((await admin.request('/?page=users',{action:'save-user',csrf:'fake'})).status,401);
    let page=await admin.request('/login.php');const before=admin.cookie;
    assert.equal((await admin.request('/login.php',{username:'admin',password,csrf:'invalid'})).status,403);
    assert.equal((await admin.login('admin','wrong')).status,401);
    assert.equal((await admin.login('admin')).status,303);assert.notEqual(admin.cookie,before);
    assert.match(admin.cookie,/^cocampus_staff=/);
    const existingSession=new Browser();
    existingSession.cookie=admin.cookie.replace(/^cocampus_staff=/,'best_crm_staff=');
    assert.equal((await existingSession.request('/?page=work')).status,200,'The old staff session was lost after the rename');
    page=await admin.request('/?page=work');assert.equal(page.status,200);assert.match(page.body,/Synthetic Admin/);assert.match(page.body,/Sign out/);
    assert.match(page.body, /id="session-warning"/);
    const policyRoute = '/?page=crm-config&tab=sessions';
    const sessionRoute = '/?page=session-status';
    assert.equal((await new Browser().request(sessionRoute)).status,401);
    const policyPage = await admin.request(policyRoute);
    assert.equal(policyPage.status,200);
    assert.match(policyPage.body, /Session timeouts/);
    assert.match(policyPage.body, /name="staff_idle"[^>]*value="60"/);
    const policy = {
        action:'save-session-policy', csrf:field(policyPage.body,'csrf'), revision:field(policyPage.body,'revision'),
        staff_idle:'10', staff_maximum:'90', applicant_maximum:'20', warning:'2',
    };
    assert.equal((await admin.request(policyRoute,{...policy,csrf:'invalid'})).status,403);
    assert.equal((await admin.request(policyRoute,{...policy,warning:'20'})).status,422);
    assert.equal((await admin.request(policyRoute,policy)).status,303);
    assert.equal((await admin.request(policyRoute,policy)).status,409);
    assert.equal(JSON.parse((await admin.request(sessionRoute)).body).warning,300,'New settings changed an active session');

    const newSession = new Browser();
    assert.equal((await newSession.login('admin')).status,303);
    const newPage = await newSession.request('/?page=work');
    const newToken = field(newPage.body,'csrf');
    const initial = JSON.parse((await newSession.request(sessionRoute)).body);
    assert.equal(initial.warning,120);
    assert.ok(initial.remaining >= 598 && initial.remaining <= 600);
    await new Promise(resolve=>setTimeout(resolve,1200));
    const checked = JSON.parse((await newSession.request(sessionRoute)).body);
    assert.ok(checked.remaining < initial.remaining,'Checking the session extended staff inactivity');
    assert.equal((await newSession.request(sessionRoute,{csrf:'invalid'})).status,403);
    const renewed = JSON.parse((await newSession.request(sessionRoute,{csrf:newToken})).body);
    assert.ok(renewed.remaining > checked.remaining,'Stay signed in did not extend the idle session');
    const listCreated=await admin.request('/?page=validation-list-edit',{action:'save-list',csrf:await admin.csrf(),revision:'0',list:JSON.stringify({name:'Synthetic attribution list',description:'',source:'local',resource:'',items:[],createdBy:{name:'Forged'},createdAt:'1999-01-01T00:00:00Z'})});
    assert.equal(listCreated.status,200);
    const auditEditor=await admin.request('/'+JSON.parse(listCreated.body).url);
    const listAudit=JSON.parse(auditEditor.body.match(/id="validation-list-data"[^>]*>([\s\S]*?)<\/script>/)[1]);
    assert.equal(listAudit.createdBy.name,'Synthetic Admin');assert.ok(listAudit.createdBy.id);assert.notEqual(listAudit.createdAt,'1999-01-01T00:00:00Z');
    assert.equal(listAudit.modifiedBy.name,'Synthetic Admin');assert.ok(listAudit.modifiedAt);
    const listIndex=await admin.request('/?page=validation-lists');assert.match(listIndex.body,/Last modified/);assert.match(listIndex.body,/id="validation-list-history"/);assert.match(listIndex.body,/validation-list-table\.js/);
    assert.doesNotMatch(listIndex.body,/data-sort-column="sortCreated"|data-sort-column="sortCreator"/);
    assert.match(page.body, /<header class="topbar">[\s\S]*?class="demo-role-form"[\s\S]*?data-theme-toggle[\s\S]*?<\/header>/);
    const sidebar=page.body.match(/<aside[\s\S]*?<\/aside>/)[0];assert.doesNotMatch(sidebar,/demo-role-form|Change password/);assert.match(sidebar,/data-profile-open/);
    assert.match(page.body, /<dialog id="profile-dialog"[\s\S]*?Change password[\s\S]*?<\/dialog>/);
    const apiEditor=await admin.request('/?page=api-config&connection=ethos-default');
    assert.doesNotMatch(apiEditor.body,/value="test-api"[^>]*disabled/,'Authorized test button is disabled');
    assert.equal((await admin.request('/?page=api-config&connection=api_missing_test',{action:'test-api',csrf:await admin.csrf()})).status,404,'Authorized connection test was blocked before connection lookup');
    assert.equal((await admin.request('/?page=api-config&connection=api_missing_test',{action:'test-api',csrf:'invalid'})).status,403);
    assert.equal((await admin.request('/?page=validation-list-edit',{action:'api-preview',resource:'../persons',csrf:await admin.csrf()})).status,422,'Authorized preview was blocked before input validation');
    if(lanIp){
        for(const action of ['save-api','refresh-api'])assert.equal((await admin.request('/?page=api-config',{action,csrf:await admin.csrf()})).status,403,'LAN credential/import restrictions changed');
    }
    if(httpsStaff){
        assert.doesNotMatch(apiEditor.body,/value="save-api"[^>]*disabled/,'HTTPS Administrator cannot save a connection');
        const route='/?page=api-config&connection=new';
        const save={action:'save-api', csrf:await admin.csrf(), config_revision:'stale'};
        assert.equal((await admin.request(route,{...save,csrf:'invalid'})).status,403);
        assert.equal((await admin.request(route,save)).status,409,'HTTPS Administrator could not reach credential revision validation');
        assert.equal((await admin.request('/?page=validation-list-edit',{action:'load-list-choices',csrf:await admin.csrf(),revision:'0',list:JSON.stringify({source:'local'})})).status,422,'HTTPS Administrator could not reach import validation');
        const users = await admin.request('/?page=users');
        assert.doesNotMatch(users.body, /LAN workspace|Local CRM|Staff accounts and password hashes/);
        const portalRoute = '/?page=signin&tab=applicant';
        const emailRoute = '/?page=email';
        const editor = await admin.request(portalRoute);
        assert.doesNotMatch(editor.body, /name="portal_url"/);
        assert.match(editor.body, /static\/css\/crm\.css\?v=\d+/);
        assert.match(editor.body, /href="[^"]*page=email#smtp-portal"[^>]*>Set portal URL<\/a>/);
        const portalForm = (await admin.request(emailRoute)).body.match(/<form[^>]*action="[^"]*page=email#smtp-portal"[\s\S]*?<\/form>/)[0];
        const url = 'https://apply.example.test/applicant.php';
        const address = {action:'save-applicant-portal-url', csrf:field(portalForm,'csrf'), revision:field(portalForm,'revision'), portal_url:url};
        assert.equal((await admin.request(emailRoute,{...address,csrf:'invalid'})).status,403);
        const invalid = await admin.request(emailRoute,{...address,portal_url:'http://apply.example.test/applicant.php'});
        assert.equal(invalid.status,422);
        assert.match(invalid.body,/id="smtp-portal-error"[^>]*>Enter the HTTPS applicant portal address/);
        assert.match(invalid.body,/id="smtp-portal"[^>]*value="http:\/\/apply\.example\.test\/applicant\.php"[^>]*aria-invalid="true"/);
        const saved = await admin.request(emailRoute,address);
        assert.equal(saved.status,303);
        assert.match(saved.location,/page=email#smtp-portal$/);
        const updatedPortal = await admin.request(portalRoute+'&screen=register');
        assert.match(updatedPortal.body,/href="https:\/\/apply\.example\.test\/applicant\.php"[^>]*>Open portal<\/a>/);
        assert.doesNotMatch(updatedPortal.body,/name="portal_url"/);
        const mail = await admin.request(emailRoute);
        assert.match(mail.body,/Applicant portal URL saved/);
        assert.match(mail.body,/name="portal_url"[^>]*value="https:\/\/apply\.example\.test\/applicant\.php"/);
        assert.equal((await admin.request(emailRoute,address)).status,409);
        const smtp = {action:'save-smtp',csrf:field(mail.body,'csrf'),revision:field(mail.body,'revision'),
            host:'smtp.example.test',port:'587',security:'starttls',from_email:'sender@example.test',from_name:'Example'};
        assert.equal((await admin.request(emailRoute,smtp)).status,303);
        assert.match((await admin.request(portalRoute)).body,/href="https:\/\/apply\.example\.test\/applicant\.php"[^>]*>Open portal<\/a>/);
        const verificationUrl = execFileSync(php,['-r',"require 'modules/Signin/ApplicantEmailVerification.php'; echo App\\Modules\\Signin\\ApplicantEmailVerification::configuration()['portal_url'];"],{cwd:root,env,encoding:'utf8'});
        assert.equal(verificationUrl,url);
    }
    assert.equal((await admin.request('/?page=work',{action:'demo-role',role:'admissions',csrf:await admin.csrf()})).status,303);
    for(const route of ['users','api-config','email','theme','signin','migrations'])assert.equal((await admin.request('/?page='+route)).status,200,'Admin lost global page while viewing department: '+route);
    assert.equal((await admin.request('/?page=work',{action:'demo-role',role:'admin',csrf:await admin.csrf()})).status,303);
    const created=await admin.request('/?page=recruitment-forms',{action:'create-form',name:'Shared campus visit',csrf:await admin.csrf()});
    assert.equal(created.status,303);assert.match(created.location,/recruitment-form/);
    const editorUrl=new URL(created.location,base+'/');
    const editorRoute=editorUrl.pathname+editorUrl.search;
    const formId=editorUrl.searchParams.get('id');assert.ok(formId);
    const editor=await admin.request(editorRoute);
    const schema=JSON.parse(editor.body.match(/<script[^>]*id="application-schema"[^>]*>([\s\S]*?)<\/script>/)[1]);
    schema.description='A shared visit form';
    schema.fields=[
        {id:'attending',type:'select',label:'Would you like to visit?',help:'',required:true,options:['Yes','No']},
        {id:'visit_details',type:'section',label:'Visit details',help:'',required:false,options:[],showWhen:{field:'attending',operator:'equals',value:'Yes'}},
        {id:'visit_day',type:'text',label:'Preferred day',help:'',required:true,options:[]}
    ];
    assert.equal((await admin.request(editorRoute,{action:'save-form',csrf:await admin.csrf(),revision:String(schema.revision),schema:JSON.stringify(schema)})).status,200);
    assert.equal((await admin.request(editorRoute,{action:'save-form',csrf:await admin.csrf(),revision:String(schema.revision),schema:JSON.stringify(schema)})).status,409,'Stale named form was accepted');
    const intakeRoute='/?page=inquiry-new&form='+formId;
    const recruitmentBeforePreview=(await admin.request('/?page=recruiting')).body.match(/<tr data-record/g)||[];
    const recruitmentPreview=await admin.request('/?page=recruitment-form-preview&id='+formId);
    assert.equal(recruitmentPreview.status,200);assert.match(recruitmentPreview.body,/data-readonly-preview/);assert.match(recruitmentPreview.body,/data-branch-rule=/);
    assert.doesNotMatch(recruitmentPreview.body,/name="action" value="record-inquiry"|data-draft-key=/);
    assert.equal((await admin.request('/?page=recruitment-form-preview&id='+formId,{action:'record-inquiry',csrf:await admin.csrf()})).status,405);
    assert.equal(((await admin.request('/?page=recruiting')).body.match(/<tr data-record/g)||[]).length,recruitmentBeforePreview.length,'Preview created an inquiry');
    const formsPage=await admin.request('/?page=recruitment-forms');assert.match(formsPage.body,/page=recruitment-form-preview/);assert.doesNotMatch(formsPage.body,/>Use form<|>Default form</);
    const intake=await admin.request(intakeRoute);assert.equal(field(intake.body,'form_id'),formId);
    assert.match(intake.body,/data-branch-rule=/);assert.match(intake.body,/form-branching\.js/);
    const inquiry={action:'record-inquiry',csrf:await admin.csrf(),form_id:formId,form_revision:field(intake.body,'form_revision'),first_name:'Synthetic',last_name:'Visitor',email:'visit@example.test',subject:'Visit request',message:'Please arrange a campus visit.',contact_preference:'Email','answers[attending]':'No','answers[visit_day]':'This hidden value must be ignored'};
    assert.equal((await admin.request(intakeRoute,{...inquiry,'answers[attending]':'Yes','answers[visit_day]':''})).status,422,'Visible branch required answer was skipped');
    assert.equal((await admin.request(intakeRoute,{...inquiry,form_id:'general'})).status,409,'Cross-form intake was accepted');
    assert.equal((await admin.request(intakeRoute,inquiry)).status,303,'Selected named form intake failed');
    const secondAdmin=new Browser();await secondAdmin.login('admin');
    assert.match((await secondAdmin.request('/?page=recruitment-forms')).body,/Shared campus visit/,'Forms were not shared across logins');
    assert.equal((await secondAdmin.request('/?page=recruitment-forms',{action:'delete-form',csrf:await secondAdmin.csrf(),form_id:formId,revision:'2'})).status,422,'Used form deleted from another login');
    const unused=await admin.request('/?page=application-forms',{action:'create-form',name:'Unused form to delete',csrf:await admin.csrf()});
    const unusedId=new URL(unused.location,base+'/').searchParams.get('id');assert.ok(unusedId);
    const deletion={action:'delete-form',csrf:await admin.csrf(),form_id:unusedId,revision:'1'};
    assert.equal((await admin.request('/?page=application-forms',{...deletion,csrf:'invalid'})).status,403);
    assert.equal((await admin.request('/?page=application-forms',{...deletion,revision:'0'})).status,409);
    assert.equal((await admin.request('/?page=application-forms',deletion)).status,303);
    assert.doesNotMatch((await secondAdmin.request('/?page=application-forms')).body,/Unused form to delete/);
    const newList=await admin.request('/?page=validation-list-edit',{action:'save-list',csrf:await admin.csrf(),revision:'0',list:JSON.stringify({name:'Shared visit choices',description:'Synthetic choices',source:'local',resource:'',items:[{code:'TOUR',label:'Tour',description:'',active:true}]})});
    assert.equal(newList.status,200);assert.match((await secondAdmin.request('/?page=validation-lists')).body,/Shared visit choices/,'Validation list not shared across sessions');
    const roles={admissions_admin:['admissions','application-form','validation-lists'],admissions:['admissions'],recruitment_admin:['recruiting','recruitment-form','recruitment-forms'],recruitment:['recruiting'],scholarships_admin:['scholarships'],scholarships:['scholarships']};
    for(const [role,pages] of Object.entries(roles)){
        const member=new Browser();assert.equal((await member.login(role)).status,303);
        assert.doesNotMatch((await member.request('/?page=work')).body,/aria-label="Administration"/,'Normal staff sees Administration navigation');
        for(const allowed of pages)assert.equal((await member.request('/?page='+allowed)).status,200,role+' '+allowed);
        assert.equal((await member.request('/?page=users')).status,403);
        assert.equal((await member.request(policyRoute)).status,403);
        assert.equal((await member.request(policyRoute,{...policy,csrf:await member.csrf()})).status,403);
        assert.equal((await member.request('/?page=api-config',{action:'test-api',csrf:await member.csrf()})).status,403,'Department role can run global connection tests');
        if(httpsStaff && role==='admissions_admin'){
            assert.equal((await member.request('/?page=api-config&connection=new',{action:'save-api',csrf:await member.csrf(),config_revision:'new'})).status,403);
            assert.equal((await member.request('/?page=validation-list-edit',{action:'load-list-choices',csrf:await member.csrf(),revision:'0',list:'{}'})).status,403);
            assert.equal((await member.request('/?page=email',{action:'save-applicant-portal-url',csrf:await member.csrf(),revision:'new',portal_url:'https://apply.example.test/applicant.php'})).status,403);
        }
        const csrf=await member.csrf();
        assert.equal((await member.request('/?page=work',{action:'demo-role',role:'admin',csrf})).status,403);
        assert.equal((await member.request('/?page=users',{action:'save-user',csrf})).status,403);
        if(role!=='admissions_admin')assert.equal((await member.request('/?page=application-forms',{action:'delete-form',form_id:'general',revision:'1',csrf})).status,403);
        if(role!=='recruitment_admin')assert.equal((await member.request('/?page=recruitment-forms',{action:'delete-form',form_id:'general',revision:'1',csrf})).status,403);
        if(role==='admissions')assert.equal((await member.request('/?page=application-form')).status,403);
    }
    const input={action:'save-user',revision:'0',first_name:'Synthetic',last_name:'Director',username:'director',email:'director@example.test','roles[]':['admissions_admin','scholarships'],password,password_confirm:password,csrf:await admin.csrf()};
    assert.equal((await admin.request('/?page=users&mode=new',input)).status,303);
    const director=new Browser(), other=new Browser();assert.equal((await director.login('director')).status,303);assert.equal((await other.login('director')).status,303);
    const profilePage=await director.request('/?page=profile');assert.equal(profilePage.status,200);
    const profileInput={action:'save-profile',csrf:await director.csrf(),revision:field(profilePage.body,'revision'),first_name:'Synthetic',last_name:'Director',email:'director-updated@example.test','roles[]':'admin',username:'admin',password:'Injected password must be ignored'};
    assert.equal((await director.request('/?page=profile',{...profileInput,csrf:'invalid'})).status,403);
    assert.equal((await director.request('/?page=profile&id=some-other-account',profileInput)).status,303);
    assert.equal((await director.request('/?page=users')).status,403,'Profile edit escalated roles');
    assert.equal((await director.request('/?page=profile',profileInput)).status,409,'Stale profile edit accepted');
    assert.equal((await other.request('/?page=work')).status,200,'Ordinary profile edit revoked another session');
    assert.equal((await director.request('/?page=work',{action:'demo-role',role:'scholarships',csrf:await director.csrf()})).status,303);
    assert.equal((await director.request('/?page=scholarships')).status,200);
    assert.equal((await director.request('/?page=work',{action:'demo-role',role:'recruitment_admin',csrf:await director.csrf()})).status,403);
    assert.equal((await director.request('/?page=password')).status,200);
    const replacement='Replacement synthetic passphrase!';
    assert.equal((await director.request('/?page=password',{action:'change-password',csrf:await director.csrf(),current_password:'wrong',password:replacement,password_confirm:replacement})).status,422);
    assert.equal((await director.request('/?page=password',{action:'change-password',csrf:await director.csrf(),current_password:password,password:replacement,password_confirm:replacement})).status,303);
    assert.match((await director.request('/?page=password')).body,/class="application-success" role="status">Password changed/);
    assert.equal((await director.request('/?page=work')).status,200);
    assert.equal((await other.request('/?page=work')).status,303,'Password change did not revoke the other session');
    assert.equal((await other.login('director')).status,401);assert.equal((await other.login('director',replacement)).status,303);
    const list=await admin.request('/?page=users');assert.doesNotMatch(list.body,/password_hash|argon2id/);
    const raw=JSON.parse(fs.readFileSync(env.CRM_STAFF_STORE,'utf8'));
    let account=Object.values(raw.users).find(user=>user.username==='director');
    const resetPassword='Administrator reset passphrase!';
    assert.equal((await admin.request('/?page=users&id='+account.id,{...input,revision:String(account.revision),csrf:await admin.csrf(),password:resetPassword,password_confirm:resetPassword})).status,303);
    assert.equal((await other.request('/?page=work')).status,303,'Administrator password reset did not revoke the user session');
    assert.equal((await director.login('director',replacement)).status,401);
    assert.equal((await director.login('director',resetPassword)).status,303);
    account=Object.values(JSON.parse(fs.readFileSync(env.CRM_STAFF_STORE,'utf8')).users).find(user=>user.username==='director');
    assert.equal((await admin.request('/?page=users&id='+account.id,{action:'set-user-active',csrf:await admin.csrf(),revision:String(account.revision),active:'0'})).status,303);
    assert.equal((await director.request('/?page=work')).status,303,'Deactivation did not revoke an existing session');
    assert.equal((await other.login('director',resetPassword)).status,401);
    const csrf=await admin.csrf();assert.equal((await admin.request('/logout.php',{csrf:'invalid'})).status,403);
    assert.equal((await admin.request('/logout.php',{csrf})).status,303);assert.equal((await admin.request('/?page=work')).status,303);
    assert.equal((await admin.request('/storage/staff-users.json')).body.includes('argon2id'),false);
    const stopping=new Promise(resolve=>server.once('exit',resolve));server.kill();await stopping;
    server=spawn(php,['-S',bind+':'+port,'-t','public',...(httpsStaff?[router]:[])],{cwd:root,env,windowsHide:true,stdio:'ignore'});
    ready=false;for(let i=0;i<50;i++){try{await (await fetch(base+'/login.php')).arrayBuffer();ready=true;break;}catch{await new Promise(resolve=>setTimeout(resolve,50));}}
    assert.ok(ready);assert.equal((await new Browser().login('admin')).status,303,'Password did not persist after a server restart');
    execFileSync(php,[path.join(root,'scripts','clear-sample-data.php')],{cwd:root,env,stdio:'pipe'});
    const cleanBrowser=new Browser();assert.equal((await cleanBrowser.login('admin')).status,303);
    for(const route of ['work','people','admissions','prospects','recruiting','recruiting-events','scholarships']){
        const clean=await cleanBrowser.request('/?page='+route);assert.equal(clean.status,200,'Empty workspace failed: '+route);
        assert.doesNotMatch(clean.body,/Avery Morgan|Jordan Ellis|Casey Bennett|Pine Valley|Fall Campus Preview Day|STEM Scholars Award/,'Fixture remains on '+route);
    }
    assert.match((await cleanBrowser.request('/?page=people')).body,/No people yet/);
    assert.match((await cleanBrowser.request('/?page=prospects')).body,/No prospects yet/);
    assert.match((await cleanBrowser.request('/?page=application-edit')).body,/id="applicant-first-name"[^>]*value=""/,'Fictional identity still prefills applications');
    assert.equal((await cleanBrowser.request('/?page=person&id=P1001')).status,404);
    assert.equal((await cleanBrowser.request('/?page=prospect&id=PR-1001')).status,404);
    assert.equal((await cleanBrowser.request('/?page=prospect-link-preview')).status,403);
    assert.match((await cleanBrowser.request('/?page=recruitment-forms')).body,/Shared campus visit/,'Cleanup removed custom form configuration');
    assert.match((await cleanBrowser.request('/?page=validation-lists')).body,/Shared visit choices/,'Cleanup removed custom list configuration');
    console.log('Staff auth HTTP passed: authentication, permissions, profile edits, branching, shared configuration, revocation and clean workspace without fixture reseeding.');
})().catch(error=>{console.error(error.stack);process.exitCode=1;}).finally(async()=>{
    if(server){server.kill();await new Promise(resolve=>{server.once('exit',resolve);setTimeout(resolve,2000);});}
    const resolved=path.resolve(directory),temp=path.resolve(os.tmpdir())+path.sep;
    if(!resolved.startsWith(temp)||!path.basename(resolved).startsWith('crm-staff-http-'))throw new Error('Refusing cleanup outside isolated test storage');
    fs.rmSync(resolved,{recursive:true,force:true});
});
