// Local visitor preview: node tests/inquirer-http.cjs
const assert = require('node:assert/strict');
const base = 'http://127.0.0.1:8000/';
let cookie = '';
async function request(path, fields) {
    const response = await fetch(base + path, {method: fields ? 'POST' : 'GET', redirect: 'manual',
        headers: {...(cookie ? {Cookie: cookie} : {}), ...(fields ? {'Content-Type': 'application/x-www-form-urlencoded'} : {})},
        body: fields ? new URLSearchParams(fields) : undefined});
    if (response.headers.get('set-cookie')) cookie = response.headers.get('set-cookie').split(';')[0];
    const body = await response.text();
    assert.doesNotMatch(body, /Warning:|Fatal error:|Deprecated:/);
    return {status: response.status, body};
}
const field = (body, name) => { const match = body.match(new RegExp('name="' + name + '" value="([^"]*)"')); assert.ok(match, name); return match[1]; };
(async () => {
    let page = await request('inquire.php');
    assert.equal(page.status, 200);
    assert.match(page.body, /No account needed/);
    assert.doesNotMatch(page.body, /Preview access as|INQ-1001|Jamie Reed|name="prospect_id"|>Administration</);
    const input = {csrf: field(page.body, 'csrf'), submission: field(page.body, 'submission'), form_revision: field(page.body, 'form_revision'), first_name: 'Visitor', last_name: 'Example',
        email: 'visitor@example.com', subject: 'Visitor <script> test', message: 'Tell me about campus visits.', contact_preference: 'Email', prospect_id: 'PR-1001'};
    assert.equal((await request('inquire.php', {...input, csrf: 'invalid'})).status, 403);
    page = await request('inquire.php', {...input, email: 'invalid'});
    assert.equal(page.status, 422);
    assert.match(page.body, /Visitor &lt;script&gt; test/);
    assert.equal((await request('inquire.php', input)).status, 303);
    page = await request('inquire.php');
    assert.match(page.body, /Thanks for reaching out/);
    assert.doesNotMatch(page.body, /PR-1001|INQ-|Administration/);
    assert.equal((await request('inquire.php', input)).status, 409);
    page = await request('?page=recruiting');
    assert.match(page.body, /Visitor &lt;script&gt; test/);
    const match = page.body.match(/href="[^"]*page=inquiry&amp;id=([^"&]+)"[^>]*>Visitor &lt;script&gt; test/);
    assert.ok(match, 'Visitor inquiry not in staff inbox');
    page = await request('?page=inquiry&id=' + match[1]);
    assert.match(page.body, /Visitor Example/);
    assert.doesNotMatch(page.body, /Avery Morgan/);
    // Visitor form remains independent of the staff preview role and does not change it.
    let workspace = await request('?page=work');
    assert.equal((await request('?page=work', {action: 'demo-role', role: 'scholarships', csrf: field(workspace.body, 'csrf')})).status, 303);
    assert.equal((await request('inquire.php')).status, 200);
    assert.equal((await request('?page=recruiting')).status, 403);
    const externalStatus = await new Promise((resolve, reject) => require('node:http').get(base + 'inquire.php', {headers: {Host: 'campus.example.com'}}, response => {
        response.resume(); response.on('end', () => resolve(response.statusCode));
    }).on('error', reject));
    assert.equal(externalStatus, 404);
    console.log('Inquirer preview passed: visitor view, CSRF, validation, escaping, replay prevention, staff inbox, no forged prospect attachment, role independence, and local-only boundary.');
})().catch(error => { console.error(error); process.exitCode = 1; });
