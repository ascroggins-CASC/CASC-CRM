const assert=require('node:assert/strict'),fs=require('node:fs');
const base=process.env.CRM_TEST_BASE_URL;
if(!base || !process.env.CRM_THEME_STORE)throw new Error('Use the isolated preview wrapper');
let cookie='';
async function request(route,body){const r=await fetch(base+route,{method:body?'POST':'GET',redirect:'manual',headers:cookie?{Cookie:cookie}:{},body});if(r.headers.get('set-cookie'))cookie=r.headers.get('set-cookie').split(';')[0];const text=await r.text();assert.doesNotMatch(text,/Warning|Fatal error|Deprecated/);return {status:r.status,text};}
function field(text,name){const m=text.match(new RegExp('name="'+name+'" value="([^"]*)"'));assert.ok(m,name);return m[1];}
async function upload({bad=false,csrf,revision,remove=false}={}){
    const page=await request('?page=theme');const data=new URLSearchParams();
    for(const [k,v] of Object.entries({action:'save-theme',csrf:csrf??field(page.text,'csrf'),theme_revision:revision??field(page.text,'theme_revision'),site_name:'Example College CRM',palette:'navy',privacy_email:''}))data.set(k,v);
    if(remove){data.set('remove_favicon','1');data.set('remove_brand_icon','1');}
    else {
        // Exceeds PHP's in-memory request buffer, exercising temporary-file spillover.
        const png=Buffer.concat([Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6zKsAAAAASUVORK5CYII=','base64'),Buffer.alloc(180000)]);
        data.set('favicon_data','data:image/png;base64,'+(bad?Buffer.from('<svg onload="alert(1)"></svg>'):png).toString('base64'));
        data.set('brand_icon_data','data:image/png;base64,'+png.toString('base64'));
    }
    return request('?page=theme',data);
}
(async()=>{
    let page=await request('?page=theme');assert.equal(page.status,200);assert.match(page.text,/data-icon-upload="favicon"/);assert.match(page.text,/<label for="site-name">Campus name<\/label>/);assert.match(page.text,/name="site_name" value=""/);
    const oldRevision=field(page.text,'theme_revision');
    const denied=await upload({csrf:'invalid'});assert.equal(denied.status,403,denied.text.slice(0,500));
    assert.equal((await upload()).status,303);
    page=await request('?page=work');assert.match(page.text,/<link rel="icon" href="data:image\/png;base64,/);assert.match(page.text,/<img src="data:image\/png;base64,/);
    assert.match(page.text,/>Example College CRM<\/span>/);
    assert.match(page.text,/<footer class="staff-attribution">CoCampus<\/footer>/);
    const saved=fs.readFileSync(process.env.CRM_THEME_STORE,'utf8');
    assert.equal(JSON.parse(saved).palette,'navy');
    assert.equal((await upload({bad:true})).status,422);assert.equal(fs.readFileSync(process.env.CRM_THEME_STORE,'utf8'),saved);
    assert.equal((await upload({revision:oldRevision})).status,409);
    page=await request('?page=work');
    await request('?page=work',new URLSearchParams({action:'demo-role',role:'admissions',csrf:field(page.text,'csrf')}));
    const forged=new URLSearchParams();forged.set('action','save-theme');forged.set('csrf',field((await request('?page=work')).text,'csrf'));
    assert.equal((await request('?page=theme',forged)).status,403);
    await request('?page=work',new URLSearchParams({action:'demo-role',role:'admin',csrf:field((await request('?page=work')).text,'csrf')}));
    assert.equal((await upload({remove:true})).status,303);
    page=await request('?page=work');assert.match(page.text,/<link rel="icon" href="static\/favicon.svg"/);assert.doesNotMatch(page.text,/<img src="data:image\/png;base64,/);
    page = await request('?page=theme');
    assert.match(page.text, /aria-label="Information about Privacy contact email"/);
    const custom = new URLSearchParams({action:'preview-theme-palette', csrf:field(page.text,'csrf')});
    custom.set('brand_colors[accent]', '#003366');
    custom.set('brand_colors[flare]', '#d61552');
    const preview = await request('?page=theme', custom);
    assert.equal(preview.status, 200);
    assert.match(JSON.parse(preview.text).css, /--accent: #003366;/);
    assert.equal(JSON.parse(fs.readFileSync(process.env.CRM_THEME_STORE,'utf8')).palette, 'navy');
    const invalidPreview = new URLSearchParams(custom);
    invalidPreview.set('brand_colors[flare]', '#ffffff;');
    assert.equal(JSON.parse((await request('?page=theme', invalidPreview)).text).css, '');
    custom.set('action','save-theme');
    custom.set('theme_revision',field(page.text,'theme_revision'));
    custom.set('site_name','Example College CRM');
    custom.set('privacy_email','');
    custom.set('palette','custom');
    assert.equal((await request('?page=theme', custom)).status, 303);
    assert.match((await request('?page=work')).text, /--accent: #003366;/);
    assert.match((await request('applicant.php')).text, /--accent: #003366;/);
    assert.match((await request('?page=signin&tab=applicant')).text, /data-registration-accent="#003366"/);
    console.log('Theme HTTP passed: icon uploads and removal, authorization, custom preview and saved palette rendering.');
})().catch(e=>{console.error(e);process.exitCode=1;});
