const assert = require('node:assert/strict');
const base = process.env.CRM_TEST_BASE_URL;
if (!base || !process.env.CRM_STAFF_STORE) throw new Error('Run through the isolated preview wrapper');
let cookie = '';
async function request(route, fields) {
    const response = await fetch(base + route, {method: fields ? 'POST' : 'GET', redirect: 'manual',
        headers: {...(cookie ? {Cookie: cookie} : {}), ...(fields ? {'Content-Type': 'application/x-www-form-urlencoded'} : {})},
        body: fields ? new URLSearchParams(fields) : undefined});
    if (response.headers.get('set-cookie')) cookie = response.headers.get('set-cookie').split(';')[0];
    const body = await response.text();
    assert.doesNotMatch(body, /Warning:|Fatal error:|Deprecated:/);
    return {status: response.status, body, location: response.headers.get('location')};
}
function field(body, key) { const match = body.match(new RegExp('name="' + key + '" value="([^"]*)"')); assert.ok(match, key); return match[1]; }
async function token() { return field((await request('?page=work')).body, 'csrf'); }
async function role(role) { assert.equal((await request('?page=work', {action: 'demo-role', role, csrf: await token()})).status, 303); }
async function modules(enabled) {
    const settings = await request('?page=crm-config&tab=modules');
    const fields = new URLSearchParams({action: 'save-crm-config', csrf: await token(), module_revision: field(settings.body, 'module_revision')});
    enabled.forEach(module => fields.append('enabled[]', module));
    assert.equal((await request('?page=crm-config', fields)).status, 303);
}
function cards(body) { return [...body.matchAll(/data-form-module="([^"]+)"/g)].map(match => match[1]); }
const catalog = {admissions: 'application', recruitment: 'recruitment', scholarships: 'scholarship', employment: 'employment'};
(async () => {
    await role('admin'); await modules(Object.keys(catalog));
    const initial = await request('?page=form-editor');
    assert.equal(initial.status, 200); assert.deepEqual(cards(initial.body), Object.keys(catalog));
    assert.equal((initial.body.match(/<h1>/g) || []).length, 1);
    for (const [module, prefix] of Object.entries(catalog)) {
        const selected = await request('?page=form-editor&module=' + module);
        assert.equal(selected.status, 200);
        assert.match(selected.body, new RegExp('data-form-module="' + module + '" aria-current="page"'));
        assert.match(selected.body, new RegExp('action="\\./\\?page=' + prefix + '-forms"'));
        assert.equal((await request('?page=' + prefix + '-forms')).status, 200, 'Legacy list remains compatible');
        await role(module + '_admin');
        const restricted = await request('?page=form-editor');
        assert.equal(restricted.status, 200); assert.deepEqual(cards(restricted.body), []);
        assert.doesNotMatch(restricted.body, /aria-label="Form modules"|Choose a module/);
        assert.match(restricted.body, new RegExp('action="\\./\\?page=' + prefix + '-forms"'));
        for (const other of Object.keys(catalog).filter(key => key !== module)) {
            assert.equal((await request('?page=form-editor&module=' + other)).status, 403);
            assert.equal((await request('?page=' + catalog[other] + '-forms', {action:'create-form', csrf:await token()})).status, 403);
        }
        await role(module);
        assert.equal((await request('?page=form-editor')).status, 403);
        assert.equal((await request('?page=form-editor', {action:'create-form', csrf:await token()})).status, 403);
        assert.doesNotMatch((await request('?page=work')).body, /<span>Form Editor<\/span>/);
        await role('admin');
    }
    for (const query of ['missing', 'admissions%2F..', 'admissions&module[]=recruitment']) {
        assert.equal((await request('?page=form-editor&module=' + query)).status, 404);
    }
    const landing = await request('?page=crm-config');
    assert.equal(landing.status, 302);
    assert.equal(landing.location, './?page=theme');
    for (const page of ['crm-config&tab=modules','crm-config&tab=sessions','theme','email','signin','signin&tab=applicant','api-config']) {
        const config = await request('?page=' + page);
        assert.equal(config.status, 200);
        const tabs = config.body.match(/<nav class="configuration-tabs"[\s\S]*?<\/nav>/)[0];
        for (const tab of ['theme','email','signin','signin&amp;tab=applicant','api-config']) assert.ok(tabs.includes('page=' + tab + '"'));
        for (const label of ['Site Management', 'Google sign-in', 'Applicant sign-in']) assert.ok(tabs.includes('<span>' + label + '</span>'));
        assert.doesNotMatch(tabs, /<span>(Theme|Modules)<\/span>/);
        const siteTabs = config.body.match(/<nav[^>]+aria-label="Site Management"[\s\S]*?<\/nav>/)?.[0];
        if (page.startsWith('crm-config&tab=') || page === 'theme') {
            assert.match(tabs, /page=theme" aria-current="true"/);
            assert.match(siteTabs, /page=crm-config&amp;tab=modules"[^>]*>Modules/);
            assert.deepEqual([...siteTabs.matchAll(/<a\b[^>]*>([^<]+)<\/a>/g)].map(match => match[1]), ['Theme', 'Modules', 'Session timeouts']);
            assert.ok(siteTabs.includes('page=' + page.replace('&', '&amp;') + '" aria-current="page"'));
        } else {
            assert.equal(siteTabs, undefined);
            assert.ok(tabs.includes('page=' + page.replace('&', '&amp;') + '" aria-current="page"'));
        }
        if (page === 'signin&tab=applicant') assert.match(config.body, /id="applicant-editor"/);
        if (page === 'signin') {
            assert.match(config.body, /Save Google settings/);
            assert.doesNotMatch(config.body, /id="applicant-editor"|Preview sign-in settings/);
        }
        assert.equal((config.body.match(/<h1>/g) || []).length, 1);
        const sidebar = config.body.match(/<nav class="nav admin-nav"[\s\S]*?<\/nav>/)[0];
        assert.match(sidebar, /class="nav-link is-active" href="\.\/\?page=crm-config"/);
        for (const removed of ['theme','email','signin','api-config']) assert.ok(!sidebar.includes('page=' + removed));
    }
    await role('admissions_admin');
    for (const page of ['crm-config','crm-config&tab=modules','crm-config&tab=sessions','theme','email','signin','signin&tab=applicant','api-config']) {
        assert.equal((await request('?page=' + page)).status, 403);
        assert.equal((await request('?page=' + page, {action:'save-crm-config', csrf:await token()})).status, 403);
    }
    await role('admin'); await modules(['recruitment']);
    const onlyRecruitment = await request('?page=form-editor');
    assert.equal(onlyRecruitment.status, 200); assert.deepEqual(cards(onlyRecruitment.body), []);
    assert.match(onlyRecruitment.body, /Create and manage forms for Recruitment/);
    assert.equal((await request('?page=form-editor&module=admissions')).status, 403);
    await role('admissions_admin'); assert.equal((await request('?page=form-editor')).status, 403);
    await role('admin'); await modules([]);
    assert.equal((await request('?page=form-editor')).status, 403);
    await modules(['admissions','recruitment','scholarships']);
    console.log('Configuration navigation HTTP passed: module cards, role isolation, direct URLs/actions, legacy lists, configuration tabs and disabled modules.');
})().catch(error => {console.error(error); process.exitCode = 1;});
