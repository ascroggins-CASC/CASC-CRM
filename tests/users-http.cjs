// Isolated fictional session; never provisions real accounts or sends invitations.
const assert = require('node:assert/strict');
const base = process.env.CRM_TEST_BASE_URL || 'http://127.0.0.1:8000/';
let cookie = '';
async function request(path, fields) {
    const bodyFields = new URLSearchParams();
    Object.entries(fields || {}).forEach(([key, value]) => (Array.isArray(value) ? value : [value]).forEach(item => bodyFields.append(key, item)));
    const response = await fetch(base + path, {method: fields ? 'POST' : 'GET', redirect: 'manual',
        headers: {...(cookie ? {Cookie: cookie} : {}), ...(fields ? {'Content-Type':'application/x-www-form-urlencoded'} : {})},
        body: fields ? bodyFields : undefined});
    if (response.headers.get('set-cookie')) cookie = response.headers.get('set-cookie').split(';')[0];
    const body = await response.text();
    assert.doesNotMatch(body, /Warning:|Fatal error:|Deprecated:/);
    return {status:response.status, body};
}
function field(body, name) {
    const match = body.match(new RegExp('name="' + name + '" value="([^"]*)"'));
    assert.ok(match, name); return match[1];
}
async function token() { return field((await request('?page=work')).body, 'csrf'); }
(async () => {
    const csrf = await token();
    let listing = await request('?page=users');
    assert.equal(listing.status, 200); assert.match(listing.body, /Create user/); assert.match(listing.body, /Deactivate/); assert.match(listing.body, /Reactivate/);
    assert.doesNotMatch(listing.body, /id="user-first_name"/);
    let editor = await request('?page=users&mode=new');
    assert.equal(editor.status,200); assert.match(editor.body,/name="roles\[\]"/); assert.match(editor.body,/value="admissions_admin"/);
    const values = {action:'save-user',csrf,revision:'0',first_name:'<script>Synthetic</script>',last_name:'Staff',username:'http_test_staff',email:'http-test@example.com','roles[]':['admissions_admin','scholarships']};
    assert.equal((await request('?page=users&mode=new', {...values,csrf:'invalid'})).status,403);
    assert.equal((await request('?page=users&mode=new', values)).status,303);
    listing = await request('?page=users');
    assert.match(listing.body,/&lt;script&gt;Synthetic&lt;\/script&gt;/); assert.doesNotMatch(listing.body,/<script>Synthetic<\/script>/);
    const row = listing.body.match(/<tr data-record[^>]*>[^]*?http_test_staff[^]*?<\/tr>/)[0];
    const ids = [...row.matchAll(/page=users&amp;id=(user_[a-f0-9]+)/g)];
    const id = ids.at(-1)[1];
    editor = await request('?page=users&id=' + id);
    assert.equal(editor.status,200); assert.equal(field(editor.body,'revision'),'1');
    assert.equal((await request('?page=users&id=' + id, {...values,revision:'1','roles[]':['recruitment_admin','recruitment','scholarships']})).status,303);
    assert.equal((await request('?page=users&id=' + id, {...values,revision:'1'})).status,409);
    assert.equal((await request('?page=users&mode=new', values)).status,422);
    assert.equal((await request('?page=users&id=' + id,{action:'set-user-active',csrf,revision:'2',active:'0'})).status,303);
    editor = await request('?page=users&id=' + id); assert.match(editor.body,/Inactive/);
    assert.equal((await request('?page=users&id=' + id,{action:'set-user-active',csrf,revision:'2',active:'1'})).status,409);
    assert.equal((await request('?page=users&id=' + id,{action:'set-user-active',csrf,revision:'3',active:'1'})).status,303);
    assert.equal((await request('?page=users&id=user_1',{action:'set-user-active',csrf,revision:'1',active:'0'})).status,422);
    assert.equal((await request('?page=users&id=unknown')).status,404);
    for (const role of ['admissions_admin','admissions','recruitment_admin','recruitment','scholarships_admin','scholarships']) {
        assert.equal((await request('?page=work',{action:'demo-role',role,csrf:await token()})).status,303);
        assert.equal((await request('?page=users')).status,403);
        assert.equal((await request('?page=users&mode=new',{...values,csrf:await token()})).status,403);
        assert.equal((await request('?page=users&id=' + id,{action:'set-user-active',csrf:await token(),revision:'4',active:'0'})).status,403);
    }
    console.log('Users HTTP passed: create/edit/deactivate/reactivate, role boundaries, CSRF, escaping, duplicates, stale saves and last Administrator protection.');
})().catch(error=>{console.error(error);process.exitCode=1;});
