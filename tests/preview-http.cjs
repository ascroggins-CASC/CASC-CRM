// Compatibility checks run in an isolated loopback-only simulator, never against named accounts.
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),net=require('node:net');
const {spawn,execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
const php=path.join(process.env.TEMP,'crm-php-runtime','php','php.exe');
const directory=fs.mkdtempSync(path.join(os.tmpdir(),'crm-preview-http-'));
let server;
(async()=>{
    const port=await new Promise(resolve=>{const probe=net.createServer();probe.listen(0,'127.0.0.1',()=>{const port=probe.address().port;probe.close(()=>resolve(port));});});
    const base='http://127.0.0.1:'+port+'/';
    const env={...process.env,CRM_STAFF_STORE:path.join(directory,'uninitialized-accounts.json'),CRM_THEME_STORE:path.join(directory,'site-theme.json'),CRM_TEST_BASE_URL:base};
    const runtimeTmp=path.join(root,'storage','runtime-tmp');fs.mkdirSync(runtimeTmp,{recursive:true});
    server=spawn(php,['-d','sys_temp_dir='+runtimeTmp,'-d','upload_tmp_dir='+runtimeTmp,'-S','127.0.0.1:'+port,'-t','public'],{cwd:root,env,windowsHide:true,stdio:'ignore'});
    let ready=false;for(let i=0;i<50;i++){try{await (await fetch(base)).arrayBuffer();ready=true;break;}catch{await new Promise(resolve=>setTimeout(resolve,50));}}
    if(!ready)throw new Error('Isolated preview server did not start');
    for(const suite of ['postal-lookup-http.cjs','workflows-http.cjs','module-admin-http.cjs','users-http.cjs','admissions-forms-http.cjs','applicant-signin-http.cjs','crm-modules-http.cjs','theme-icons-http.cjs','additional-module-forms-http.cjs','module-workspaces-http.cjs','recruitment-events-http.cjs','application-import-http.cjs','field-group-library-http.cjs','configuration-navigation-http.cjs','form-choice-customization-http.cjs','validation-list-status-http.cjs'])execFileSync(process.execPath,[path.join(__dirname,suite)],{cwd:root,env,stdio:'inherit'});
})().catch(error=>{console.error(error.message);process.exitCode=1;}).finally(async()=>{
    if(server){const stopped=new Promise(resolve=>{server.once('exit',resolve);setTimeout(resolve,2000);});server.kill();await stopped;}
    const resolved=path.resolve(directory),temp=path.resolve(os.tmpdir())+path.sep;
    if(!resolved.startsWith(temp)||!path.basename(resolved).startsWith('crm-preview-http-'))throw new Error('Unsafe test cleanup path');
    fs.rmSync(resolved,{recursive:true,force:true});
});
