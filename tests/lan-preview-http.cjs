// Uses an isolated fictional session against an already-running LAN launcher. No upstream API requests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const staffStore=process.env.CRM_STAFF_STORE || path.join(__dirname,'../storage/staff-users.json');
if(fs.existsSync(staffStore)||fs.existsSync(staffStore+'.enabled')) {
    (async()=>{
        const metadata=JSON.parse(fs.readFileSync(path.join(__dirname,'../storage/lan-preview-server.json'),'utf8').replace(/^\uFEFF/,''));
        assert.match(metadata.address,/^\d+\.\d+\.\d+\.\d+$/);
        const origin='http://'+metadata.address+':8000';
        let response=await fetch(origin+'/?page=work',{redirect:'manual'});
        assert.equal(response.status,303);assert.equal(response.headers.has('www-authenticate'),false);
        response=await fetch(origin+'/login.php');assert.equal(response.status,200);assert.match(await response.text(),/Staff sign in/);
        response=await fetch(origin+'/?page=api-config',{method:'POST',body:'action=test-api',headers:{'Content-Type':'application/x-www-form-urlencoded'},redirect:'manual'});
        assert.equal(response.status,401);
        console.log('Named LAN sign-in gate passed: login form replaces Basic authentication; anonymous workspace and API actions are denied. Full account authorization is tested by staff-auth-http.cjs.');
    })().catch(error=>{console.error(error.stack);process.exitCode=1;});
} else {
const details = fs.readFileSync(path.join(__dirname,'../storage/lan-preview-access.txt'),'utf8');
const base = details.match(/^URL: (http:\/\/[^/]+)/m)[1];
const password = details.match(/^Password: ([^\r\n]+)/m)[1];
const auth = 'Basic ' + Buffer.from('preview:' + password).toString('base64');
let cookie = '';
async function request(route, {authenticated=true, fields, headers={}}={}) {
    const response = await fetch(base + '/' + route, {method:fields?'POST':'GET', redirect:'manual',
        headers:{...(authenticated?{Authorization:auth}:{}), ...(cookie?{Cookie:cookie}:{}), ...(fields?{'Content-Type':'application/x-www-form-urlencoded'}:{}), ...headers},
        body: fields?new URLSearchParams(fields):undefined});
    if (response.headers.get('set-cookie')) cookie=response.headers.get('set-cookie').split(';')[0];
    const body=await response.text();
    if (/Warning:|Fatal error:|Deprecated:/.test(body)) throw new Error('PHP error in LAN response');
    return {status:response.status,body,challenge:response.headers.get('www-authenticate')};
}
function token(body) {const match=body.match(/name="csrf" value="([^"]+)"/);assert.ok(match);return match[1];}
(async()=>{
    let result=await request('?page=work',{authenticated:false}); assert.equal(result.status,401);assert.match(result.challenge,/Basic/);
    result=await request('?page=work',{headers:{Authorization:'Basic '+Buffer.from('preview:wrong').toString('base64')}});assert.equal(result.status,401);
    result=await request('?page=work'); assert.equal(result.status,200);assert.match(cookie,/^best_crm_lan_demo=/);
    assert.doesNotMatch(result.body,/class="nav admin-nav"/);
    const csrf=token(result.body);
    for(const page of ['api-config','users','theme','email','signin','migrations']) {
        assert.equal((await request('?page='+page)).status,403);
    }
    for(const action of ['test-api','save-api','refresh-api']) {
        assert.equal((await request('?page=api-config',{fields:{action,csrf}})).status,403);
    }
    for(const action of ['api-resources','api-preview','import-reference','load-list-choices']) {
        assert.equal((await request('?page=validation-list-edit',{fields:{action,csrf,resource:'academic-periods'}})).status,403);
    }
    assert.equal((await request('?page=work',{fields:{action:'demo-role',role:'admissions',csrf:'invalid'}})).status,403);
    assert.equal((await request('?page=work',{fields:{action:'demo-role',role:'admissions',csrf}})).status,303);
    result=await request('?page=work'); assert.equal(result.status,200);
    assert.equal((await request('?page=validation-lists')).status,403);
    assert.equal((await request('?page=work',{authenticated:false})).status,401,'A session cookie bypassed the LAN password');
    // Use node:http here; fetch may replace a custom Host header with the URL host.
    const forgedHostStatus = await new Promise((resolve,reject)=>{
        const req=require('node:http').request(base+'/?page=work',{headers:{Host:'localhost:8000',Authorization:auth,Cookie:cookie}},response=>{response.resume();response.on('end',()=>resolve(response.statusCode));});
        req.on('error',reject);req.end();
    });
    assert.equal(forgedHostStatus,403);
    assert.equal((await request('?page=work',{authenticated:false,headers:{'X-Forwarded-For':'127.0.0.1'}})).status,401);
    for(const route of ['inquire.php','config/ethos.local.json','storage/lan-preview-access.txt']) {
        assert.equal((await request(route)).status,404);
    }
    assert.equal((await request('static/css/crm.css',{authenticated:false})).status,200);
    console.log('LAN HTTP passed: password gate, isolated sessions, CSRF, role boundaries, host/header checks, localhost-only admin/API actions and private-file isolation.');
})().catch(error=>{console.error('LAN HTTP test failed: '+error.stack);process.exitCode=1;});

}
