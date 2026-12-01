// Run against the local PHP preview: node tests/recruitment-http.cjs
const assert = require('node:assert/strict');
const base = 'http://127.0.0.1:8000/';
let cookie = '';
async function request(page, fields) {
    const headers = cookie ? {Cookie: cookie} : {};
    if (fields) headers['Content-Type'] = 'application/x-www-form-urlencoded';
    const response = await fetch(base + '?page=' + page, {method: fields ? 'POST' : 'GET', headers,
        body: fields ? new URLSearchParams(fields) : undefined, redirect: 'manual'});
    if (response.headers.get('set-cookie')) cookie = response.headers.get('set-cookie').split(';')[0];
    const body = await response.text();
    assert.doesNotMatch(body, /Fatal error:|Warning:|Deprecated:/);
    return {status: response.status, body, location: response.headers.get('location')};
}
function field(body, name) {
    const match = body.match(new RegExp('name="' + name + '" value="([^"]*)"'));
    assert.ok(match, 'Missing form field ' + name);
    return match[1];
}
async function role(value) {
    const page = await request('work');
    assert.equal((await request('work', {action: 'demo-role', role: value, csrf: field(page.body, 'csrf')})).status, 303);
}
async function createInquiry(identity) {
    const page = await request('inquiry-new');
    const response = await request('inquiry-new', {...identity, action: 'record-inquiry', csrf: field(page.body, 'csrf'), form_revision: field(page.body, 'form_revision'),
        subject: 'HTTP <script> example', message: 'A fictional question', contact_preference: 'Email'});
    assert.equal(response.status, 303);
    return new URL(response.location, base).searchParams.get('id');
}
async function begin(identity) {
    const page = await request('prospect-link-preview');
    assert.equal((await request('prospect-link-preview', {...identity, action: 'preview-match', csrf: field(page.body, 'csrf')})).status, 303);
    return request('prospect-link-preview');
}
(async () => {
    for (const selected of ['admin', 'recruitment', 'admissions', 'scholarships']) {
        await role(selected);
        for (const page of ['recruiting', 'recruiting-events', 'event&id=E101', 'prospects', 'prospect&id=PR-1001', 'inquiry-new', 'inquiry&id=INQ-1001']) {
            assert.equal((await request(page)).status, ['admin', 'recruitment'].includes(selected) ? 200 : 403, selected + ': ' + page);
        }
        assert.equal((await request('prospect-link-preview')).status, selected === 'admin' ? 200 : 403);
        if (selected !== 'admin') {
            const page = await request('work');
            assert.equal((await request('prospect-link-preview', {action: 'preview-match', csrf: field(page.body, 'csrf')})).status, 403);
        }
        if (['admissions', 'scholarships'].includes(selected)) {
            const page = await request('work');
            assert.equal((await request('inquiry-new', {action: 'record-inquiry', csrf: field(page.body, 'csrf')})).status, 403);
            assert.doesNotMatch(page.body, /Inquiry received:|Visit the welding lab/);
        }
        if (selected === 'recruitment') {
            assert.equal((await request('people')).status, 403);
            assert.equal((await request('applications')).status, 403);
            assert.equal((await request('person&id=P1001')).status, 403);
            assert.doesNotMatch((await request('work')).body, /page=person(?:&|%26)/);
        }
    }
    await role('admin');
    const identity = {first_name: 'HTTP', last_name: 'Prospect', email: 'http.prospect@example.com', date_of_birth: '2004-07-18'};
    const id = await createInquiry(identity);
    let page = await request('inquiry&id=' + id);
    assert.match(page.body, /HTTP &lt;script&gt; example/);
    assert.equal((await request('inquiry&id=' + id, {action: 'update-inquiry', csrf: 'invalid', revision: '1', status: 'Closed', assigned_to: '', notes: ''})).status, 403);
    const update = {action: 'update-inquiry', csrf: field(page.body, 'csrf'), revision: '1', status: 'Contacted', assigned_to: 'Recruiter', notes: 'Followed up'};
    assert.equal((await request('inquiry&id=' + id, update)).status, 303);
    assert.equal((await request('inquiry&id=' + id, update)).status, 409);
    page = await begin(identity);
    assert.match(page.body, /We found a previous inquiry/);
    const no = {action: 'preview-link', csrf: field(page.body, 'csrf'), nonce: field(page.body, 'nonce'), decision: 'no'};
    assert.equal((await request('prospect-link-preview', no)).status, 303);
    assert.match((await request('prospect-link-preview')).body, /Inquiry left separate/);
    page = await begin(identity);
    const yes = {action: 'preview-link', csrf: field(page.body, 'csrf'), nonce: field(page.body, 'nonce'), decision: 'yes'};
    assert.equal((await request('prospect-link-preview', {...yes, csrf: 'invalid'})).status, 403);
    assert.equal((await request('prospect-link-preview', yes)).status, 303);
    assert.match((await request('prospect-link-preview')).body, /Demo link confirmed/);
    assert.equal((await request('prospect-link-preview', yes)).status, 409);
    assert.match((await request('inquiry&id=' + id)).body, /Followed up/);
    const duplicate = {...identity, email: 'duplicate@example.com'};
    await createInquiry(duplicate); await createInquiry(duplicate);
    assert.match((await begin(duplicate)).body, /More than one inquiry record matches/);
    assert.doesNotMatch((await request('prospect-link-preview')).body, /name="decision"/);
    for (const page of ['prospect&id=missing', 'inquiry&id=missing', 'inquiry-new&prospect=missing']) assert.equal((await request(page)).status, 404);
    const externalStatus = await new Promise((resolve, reject) => {
        require('node:http').get(base, {headers: {Host: 'campus.example.com'}}, response => {
            response.resume(); response.on('end', () => resolve(response.statusCode));
        }).on('error', reject);
    });
    assert.equal(externalStatus, 403, 'Non-loopback Host received workspace access');
    console.log('HTTP Recruitment checks passed: four roles, GET/POST access, CSRF, escaping, stale saves, confirmation, replay, ambiguity, history, and host boundary.');
})().catch(error => { console.error(error); process.exitCode = 1; });
