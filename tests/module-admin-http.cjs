// Run with the local PHP preview on port 8000. Uses an isolated fictional session.
const assert = require('node:assert/strict');
const base = process.env.CRM_TEST_BASE_URL || 'http://127.0.0.1:8000/';
let cookie = '';
async function request(path, fields) {
    const response = await fetch(base + path, {method: fields ? 'POST' : 'GET', redirect: 'manual',
        headers: {...(cookie ? {Cookie: cookie} : {}), ...(fields ? {'Content-Type': 'application/x-www-form-urlencoded'} : {})},
        body: fields ? new URLSearchParams(fields) : undefined});
    if (response.headers.get('set-cookie')) cookie = response.headers.get('set-cookie').split(';')[0];
    const body = await response.text();
    assert.doesNotMatch(body, /Warning:|Fatal error:|Deprecated:/);
    return {status: response.status, body, location: response.headers.get('location')};
}
function field(body, name) { const match = body.match(new RegExp('name="' + name + '" value="([^"]*)"')); assert.ok(match, name); return match[1]; }
function json(body, id) { const match = body.match(new RegExp('<script[^>]*id="' + id + '"[^>]*>([\\s\\S]*?)</script>')); assert.ok(match, id); return JSON.parse(match[1]); }
async function token() { return field((await request('?page=work')).body, 'csrf'); }
async function role(value) {
    assert.equal((await request('?page=work', {action: 'demo-role', role: value, csrf: await token()})).status, 303);
    assert.equal((await request('?page=work')).status, 200);
}
async function saveForm(page, schema, csrf) { return request('?page=' + page, {action: 'save-form', csrf: csrf || await token(), revision: String(schema.revision), schema: JSON.stringify(schema)}); }
async function saveList(id, list) { return request('?page=validation-list-edit' + (id ? '&id=' + id : ''), {action: 'save-list', csrf: await token(), revision: String(list.revision || 0), list: JSON.stringify(list)}); }
(async () => {
    const roles = ['admin', 'admissions_admin', 'admissions', 'recruitment_admin', 'recruitment', 'scholarships_admin', 'scholarships'];
    const config = {'application-forms': ['admin', 'admissions_admin'], 'application-form': ['admin', 'admissions_admin'], 'application-form-preview': ['admin','admissions_admin'], 'recruitment-form': ['admin', 'recruitment_admin'], 'recruitment-forms': ['admin', 'recruitment_admin'], 'recruitment-form-preview': ['admin','recruitment_admin'],
        'validation-lists': ['admin', 'admissions_admin'], 'validation-list-edit': ['admin', 'admissions_admin'],
        users: ['admin'], theme: ['admin'], email: ['admin'], signin: ['admin'], migrations: ['admin'], 'api-config': ['admin']};
    for (const selected of roles) {
        await role(selected);
        for (const [page, allowed] of Object.entries(config)) {
            const response = await request('?page=' + page);
            assert.equal(response.status, allowed.includes(selected) ? 200 : 403, selected + ': GET ' + page);
            if (page === 'validation-lists') {
                const deletion = {action:'delete-list', csrf:allowed.includes(selected) ? 'invalid' : await token(), list_id:'terms', revision:'1'};
                assert.equal((await request('?page=validation-lists', deletion)).status,403, selected + ': delete list permission/CSRF');
                if (allowed.includes(selected)) {
                    assert.match(response.body, /id="validation-list-delete"/);
                    const created = await saveList('', {name:'Unused deletion fixture',description:'',source:'local',resource:'',items:[]});
                    assert.equal(created.status,200);
                    const listUrl = JSON.parse(created.body).url;
                    const listId = new URL(listUrl,base).searchParams.get('id');
                    const deleteFields = {action:'delete-list',csrf:await token(),list_id:listId,revision:'0'};
                    assert.equal((await request('?page=validation-lists',deleteFields)).status,409);
                    assert.equal((await request('?page=validation-lists',{...deleteFields,revision:'1'})).status,200);
                    assert.equal((await request('?page=validation-list-edit&id='+listId)).status,404);
                    const terms = json((await request('?page=validation-list-edit&id=terms')).body,'validation-list-data');
                    assert.equal((await request('?page=validation-lists',{...deleteFields,list_id:'terms',revision:String(terms.revision)})).status,422);
                }
            }
            if (['application-form','recruitment-form'].includes(page)) {
                const mappingPage=await request('?page='+page+'&tab=mapping');
                assert.equal(mappingPage.status,allowed.includes(selected)?200:403);
                for(const action of ['save-field-mapping','validate-field-mapping','preview-field-mapping']) {
                    if(!allowed.includes(selected)){assert.equal((await request('?page='+page,{action,csrf:await token(),revision:'1',mapping:'{}'})).status,403);}
                    else {assert.equal((await request('?page='+page,{action,csrf:'invalid',revision:'1',mapping:'{}'})).status,403);}
                }
                if(allowed.includes(selected)) {
                    assert.doesNotMatch(mappingPage.body, /<input data-mapping-crm list=/);
                    assert.match(mappingPage.body, /Assigned automatically/);
                    assert.doesNotMatch(mappingPage.body, /<select data-mapping-crm/);
                    assert.match(mappingPage.body, /type="hidden" data-mapping-crm/);
                    const mapModel=json(mappingPage.body,'field-mapping-data');
                    const revision=mappingPage.body.match(/id="field-mapping"[^>]*data-revision="(\d+)"/)[1];
                    const checked=await request('?page='+page,{action:'validate-field-mapping',csrf:await token(),revision,mapping:JSON.stringify(mapModel.mapping)});
                    assert.equal(checked.status,200);assert.ok(Array.isArray(JSON.parse(checked.body).errors));
                    assert.equal((await request('?page='+page,{action:'validate-field-mapping',csrf:await token(),revision:'0',mapping:JSON.stringify(mapModel.mapping)})).status,409);
                }
            }
            if (page === 'theme') {
                if (selected === 'admin') {
                    assert.match(response.body, />Save theme</);
                    assert.doesNotMatch(response.body, /<form data-admin-preview/);
                    assert.equal((await request('?page=theme', {action:'save-theme', csrf:'invalid'})).status,403);
                    assert.equal((await request('?page=theme', {action:'save-theme', csrf:await token(), site_name:'Synthetic', privacy_email:'', palette:'navy', theme_revision:'stale'})).status,409);
                } else assert.equal((await request('?page=theme', {action:'save-theme', csrf:await token()})).status,403);
            }
            if (page === 'validation-list-edit' && allowed.includes(selected)) {
                assert.match(response.body, /<select id="api-resource">/);
                assert.doesNotMatch(response.body, /value="academic-periods"/);
                assert.doesNotMatch(response.body, /value="academic-programs"/);
                assert.match(response.body, /id="api-preview-panel"/);
                assert.doesNotMatch(response.body, /id="api-preview-version"/);
                assert.match(response.body, /<div[^>]*id="api-sample"/);
                assert.match(response.body, /id="map-active-value"/);
                assert.doesNotMatch(response.body, /Map nested or saved fields|id="map-code"|id="map-label"/);
                assert.match(response.body, /id="api-connection"/);
                const termsEditor = (await request('?page=validation-list-edit&id=terms')).body;
                assert.match(termsEditor, /value="academic-periods" selected/);
                assert.doesNotMatch(termsEditor, /value="academic-programs"/);
                const terms=json(termsEditor,'validation-list-data');
                const pageFields={action:'list-choice-page',csrf:await token(),revision:String(terms.revision),page:'1',query:''};
                const choicePage=await request('?page=validation-list-edit&id=terms',pageFields);
                assert.equal(choicePage.status,200);assert.ok(JSON.parse(choicePage.body).items.length<=50);
                assert.equal((await request('?page=validation-list-edit&id=terms',{...pageFields,revision:'0'})).status,409);
                assert.equal((await request('?page=validation-list-edit&id=terms',{...pageFields,csrf:'invalid'})).status,403);
                assert.equal((await request('?page=validation-list-edit', {action:'api-resources',csrf:await token(),connection:'../ethos.local'})).status,500);
                assert.match(response.body, /id="load-api-choices"/);
                assert.match(response.body, /id="load-api-resources"[^>]*hidden>Retry loading resources/);
                assert.match(response.body, /id="api-preview-panel"[\s\S]*id="api-preview-table"[\s\S]*id="api-mapping-actions"[\s\S]*Save mapping &amp; load choices[\s\S]*id="api-import-status" role="status"/);
                assert.doesNotMatch(response.body.match(/<section[^>]*id="validation-list-choices"[\s\S]*?<\/section>/)[0],/id="load-api-choices"/);
                assert.doesNotMatch(response.body,/id="reference-import-form"/);
                assert.equal((await request('?page=validation-list-edit', {action:'load-list-choices',csrf:'invalid',revision:'0',list:'{}'})).status,403);
                assert.equal((await request('?page=validation-list-edit', {action:'load-list-choices',csrf:await token(),revision:'0',list:JSON.stringify({source:'local'})})).status,422);
                assert.equal((await request('?page=validation-list-edit', {action:'api-resources', csrf:'invalid'})).status,403);
                assert.equal((await request('?page=validation-list-edit', {action:'api-preview', csrf:await token(),resource:'../persons',version:''})).status,422);
            }
            if (page === 'validation-list-edit' && !allowed.includes(selected)) {
                for (const action of ['api-resources','api-preview','load-list-choices','list-choice-page']) assert.equal((await request('?page=validation-list-edit', {action,csrf:await token(),resource:'student-types'})).status,403);
            }
            if (page === 'api-config') {
                if (selected === 'admin') {
                    assert.doesNotMatch(response.body, /id="api-key"/);
                    const editConnection = await request('?page=api-config&connection=ethos-default');
                    assert.equal(editConnection.status,200);
                    assert.match(editConnection.body, /Test connection/);
                    assert.match(response.body, /API connections/);
                    assert.match(editConnection.body, /value="banner"/);
                    const newConnection = await request('?page=api-config&connection=new');
                    assert.equal(newConnection.status,200);assert.match(newConnection.body,/name="connection_name"/);
                    assert.match(newConnection.body,/config_revision" value="new"/);
                    assert.doesNotMatch(newConnection.body,/placeholder="\*{8}"/,'New connection reused the saved key indicator');
                    assert.match(editConnection.body, /type="password" name="api_key" maxlength="200" autocomplete="new-password"/);
                    assert.match(editConnection.body, /aria-describedby="api-key-help" placeholder="(?:\*{8})?"/);
                    assert.equal((await request('?page=api-config', {action:'test-api', csrf:'invalid'})).status,403);
                    assert.equal((await request('?page=api-config', {action:'save-api', csrf:await token(), config_revision:'stale'})).status,409);
                } else {
                    for (const action of ['save-api', 'test-api', 'refresh-api']) assert.equal((await request('?page=api-config', {action, csrf:await token()})).status,403);
                }
            }
            if (!allowed.includes(selected)) {
                assert.equal((await request('?page=' + page, {action: page.includes('list') ? 'save-list' : 'save-form', csrf: await token(), revision: '1', schema: '{}', list: '{}'})).status, 403, selected + ': POST ' + page);
            }
        }
        const work = await request('?page=work');
        const migrationPage = await request('?page=migrations');
        if (selected === 'admin') {
            assert.equal(migrationPage.status, 200);
            assert.match(migrationPage.body, /Check database connection/);
            assert.match(migrationPage.body, />Not checked<\/span>/);
        } else {
            assert.equal(migrationPage.status, 403);
        }
        const csrf = selected === 'admin' ? 'invalid' : await token();
        assert.equal((await request('?page=migrations', {action:'check-database', csrf})).status, 403);
        if (selected !== 'admin') assert.doesNotMatch(work.body, /href="[^"]*page=(users|theme|email|signin|migrations|api-config)(?:&|%26|")/);
        for (const page of ['application-form', 'recruitment-form']) {
            if (!config[page].includes(selected)) { assert.doesNotMatch(work.body, new RegExp('href="[^\\"]*page=' + page + '"')); continue; }
            const editor = await request('?page=' + page);
            const schema = json(editor.body, 'application-schema');
            assert.ok(json(editor.body, 'form-core-fields').head.length > 0);
            assert.ok(json(editor.body, 'validation-list-catalog').length >= 3);
            assert.equal((await saveForm(page, schema, 'invalid')).status, 403);
            const saved = await saveForm(page, schema);
            assert.equal(saved.status, 200, selected + ': save ' + page);
            assert.equal(JSON.parse(saved.body).schema.revision, schema.revision + 1);
            assert.equal((await saveForm(page, schema)).status, 409);
            if (selected === 'recruitment_admin') {
                assert.match(editor.body, /data-manage-lists="false"/);
                assert.doesNotMatch(editor.body, /href="[^"]*page=validation-list/);
            }
        }
        if (selected === 'admissions' || selected === 'admissions_admin') {
            const legacy = await request('?page=applications'); assert.equal(legacy.status, 303); assert.match(legacy.location, /page=admissions/);
            const admissions = await request('?page=admissions'); assert.equal(admissions.status, 200); assert.match(admissions.body, /Saved applications/);
            if (selected === 'admissions') assert.doesNotMatch(admissions.body, /href="[^"]*page=application-form/);
            assert.equal((await request('?page=prospects')).status, 403);
        }
        if (selected.startsWith('recruitment')) {
            assert.equal((await request('?page=prospects')).status, 200);
            assert.equal((await request('?page=people')).status, 403);
            assert.equal((await request('?page=applications')).status, 403);
            assert.doesNotMatch(work.body, /href="[^"]*page=person(?:&|%26)/);
        }
        if (selected.startsWith('scholarships')) {
            assert.equal((await request('?page=scholarships')).status, 200);
            assert.equal((await request('?page=applications')).status, 403);
            assert.equal((await request('?page=prospects')).status, 403);
        }
    }
    await role('admissions_admin');
    const list = {name: 'Visit options', description: 'Choose your campus visit.', source: 'local', resource: '', revision: 0,
        items: [{code: 'TOUR', label: 'Campus tour', description: 'Visit campus with a guide.', active: true}, {code: 'ONLINE', label: 'Online visit', description: 'Meet online.', active: true}]};
    const created = await saveList('', list); assert.equal(created.status, 200);
    const listId = new URL(JSON.parse(created.body).url, base).searchParams.get('id');
    await role('recruitment_admin');
    let editor = await request('?page=recruitment-form');
    let schema = json(editor.body, 'application-schema');
    schema.fields.push({id: 'visit', type: 'select', label: 'Choose a visit', help: 'Tell us how you would like to visit.', required: true, listId,
        options: ['FORGED'], optionDetails: [{code: 'FORGED', label: 'Forged'}]});
    let saved = await saveForm('recruitment-form', schema); assert.equal(saved.status, 200);
    schema = JSON.parse(saved.body).schema;
    assert.deepEqual(schema.fields.at(-1).options, [], 'Saving editor definitions eagerly returned choice rows');
    const deferred = JSON.parse(saved.body).lists.find(list=>list.id===listId);
    assert.equal(deferred.deferred,true);assert.deepEqual(deferred.items,[]);assert.equal(deferred.activeCount,2);
    const loadedChoices = await request('?page=recruitment-form',{action:'editor-list-choices',csrf:await token(),lists:JSON.stringify([{id:listId,revision:1}])});
    assert.equal(loadedChoices.status,200);assert.deepEqual(JSON.parse(loadedChoices.body).lists[0].items.map(item=>item.code),['TOUR','ONLINE']);
    assert.equal((await request('?page=recruitment-form',{action:'editor-list-choices',csrf:'wrong',lists:JSON.stringify([{id:listId,revision:1}])})).status,403);
    assert.equal((await request('?page=recruitment-form',{action:'editor-list-choices',csrf:await token(),lists:JSON.stringify([{id:listId,revision:0}])})).status,409);
    assert.equal((await saveList(listId, {...list, revision: 1})).status, 403);
    let visitor = await request('inquire.php');
    const searchRequest={action:'search-form-choices',csrf:await token(),field_id:'visit',list_id:listId,list_revision:'1',query:'tour'};
    const previewSearch=await request('?page=recruitment-form-preview',searchRequest);
    assert.equal(previewSearch.status,200);assert.deepEqual(JSON.parse(previewSearch.body).items.map(item=>item.code),['TOUR']);
    assert.equal((await request('?page=recruitment-form-preview',{...searchRequest,csrf:'wrong'})).status,403);
    assert.equal((await request('?page=recruitment-form-preview',{...searchRequest,list_id:'student_type'})).status,403);
    assert.equal((await request('?page=recruitment-form-preview',{...searchRequest,list_revision:'0'})).status,409);
    const visitorSearch=await request('inquire.php',{...searchRequest,csrf:field(visitor.body,'csrf')});
    assert.equal(visitorSearch.status,200);assert.equal(JSON.parse(visitorSearch.body).items.length,1);
    assert.match(visitor.body, /name="answers\[visit\]" required/);
    assert.match(visitor.body, /Visit campus with a guide/);
    const submission = {csrf: field(visitor.body, 'csrf'), submission: field(visitor.body, 'submission'), form_revision: field(visitor.body, 'form_revision'),
        first_name: 'Module', last_name: 'Visitor', email: 'module.visitor@example.com', subject: 'Module form HTTP', message: 'Please arrange a visit.', contact_preference: 'Email'};
    assert.equal((await request('inquire.php', submission)).status, 422);
    assert.equal((await request('inquire.php', {...submission, 'answers[visit]': 'FORGED'})).status, 422);
    assert.equal((await request('inquire.php', {...submission, 'answers[visit]': 'TOUR', 'answers[program]': 'NURS'})).status, 303);
    assert.match((await request('inquire.php')).body, /Thanks for reaching out/);
    let inbox = await request('?page=recruiting');
    const match = inbox.body.match(/href="[^"]*page=inquiry&amp;id=([^"&]+)"[^>]*>Module form HTTP/); assert.ok(match);
    const inquiryPath = '?page=inquiry&id=' + match[1];
    let historical = await request(inquiryPath); assert.match(historical.body, /<dd[^>]*>Campus tour</);
    visitor = await request('inquire.php');
    const staleSubmission = {...submission, submission: field(visitor.body, 'submission'), form_revision: field(visitor.body, 'form_revision')};
    await role('admissions_admin');
    let listPage = await request('?page=validation-list-edit&id=' + listId);
    let current = json(listPage.body, 'validation-list-data');
    current.items[0].label = 'Guided campus tour'; current.items[0].description = 'Updated visit guide'; current.items[1].active = false;
    assert.equal((await saveList(listId, current)).status, 200);
    current = json((await request('?page=validation-list-edit&id=' + listId)).body, 'validation-list-data');
    current.items[0].active = false;
    assert.equal((await saveList(listId, current)).status, 422, 'List used only by Recruitment was emptied');
    visitor = await request('inquire.php');
    assert.match(visitor.body, /Guided campus tour/); assert.doesNotMatch(visitor.body, /value="ONLINE"/);
    assert.equal((await request('inquire.php', {...staleSubmission, csrf: field(visitor.body, 'csrf'), 'answers[visit]': 'TOUR'})).status, 409);
    await role('recruitment_admin');
    historical = await request(inquiryPath);
    assert.match(historical.body, /<dd[^>]*>Campus tour</);
    assert.match(historical.body, /Visit campus with a guide/);
    assert.doesNotMatch(historical.body, /Updated visit guide|Guided campus tour/);
    assert.equal((await saveForm('recruitment-form', schema)).status, 409);
    await role('admissions_admin');
    current = json((await request('?page=validation-list-edit&id=' + listId)).body, 'validation-list-data');
    assert.deepEqual(current.usedCodes, ['tour']);
    current.items = current.items.filter(item => item.code !== 'ONLINE');
    assert.equal((await saveList(listId, current)).status, 200, 'Unused saved choice could not be removed over HTTP');
    current = json((await request('?page=validation-list-edit&id=' + listId)).body, 'validation-list-data');
    current.usedCodes = []; current.items = [];
    const forbiddenRemoval = await saveList(listId, current);
    assert.equal(forbiddenRemoval.status, 422);
    assert.match(JSON.parse(forbiddenRemoval.body).error, /has been used/);
    await role('recruitment_admin');
    schema = json((await request('?page=recruitment-form')).body, 'application-schema');
    schema.firstStep = 'About you';
    schema.fields.push({id: 'question_stage', type: 'step', label: 'Visit details', help: 'One more step.', required: false, options: []});
    schema.fields.push({id: 'goal', type: 'text', label: 'Visit goal', help: '', required: true, options: []});
    saved = await saveForm('recruitment-form', schema); assert.equal(saved.status, 200);
    visitor = await request('inquire.php');
    assert.match(visitor.body, /data-staged-form data-first-step="About you"/);
    assert.match(visitor.body, /data-step-title="Visit details"/);
    assert.match(visitor.body, /form-steps\.js/);
    const staged = {csrf: field(visitor.body, 'csrf'), submission: field(visitor.body, 'submission'), form_revision: field(visitor.body, 'form_revision'),
        first_name: 'Staged', last_name: 'Visitor', email: 'staged@example.com', subject: 'Staged HTTP', message: 'Planning a visit', contact_preference: 'Email', 'answers[visit]': 'TOUR'};
    assert.equal((await request('inquire.php', staged)).status, 422, 'Later-step requirement was bypassed');
    assert.equal((await request('inquire.php', {...staged, 'answers[goal]': 'Meet faculty'})).status, 303);
    await role('admissions_admin');
    schema = json((await request('?page=application-form')).body, 'application-schema');
    schema.firstStep = 'Student details'; schema.fields.unshift({id: 'plans_stage', type: 'step', label: 'College plans', help: '', required: false, options: []});
    assert.equal((await saveForm('application-form', schema)).status, 200);
    const application = await request('?page=application-edit');
    assert.equal(application.status, 200); assert.match(application.body, /data-step-title="College plans"/);
    assert.match(application.body, /data-step-draft formnovalidate/);
    assert.match(application.body, /name="applicant_first_name" value="Sam"/);
    assert.match(application.body, /name="applicant_last_name" value="Taylor"/);
    assert.match(application.body, /name="applicant_email" value="sam.taylor@example.com"/);
    const draftKey = application.body.match(/data-draft-key="([^"]+)"/)[1];
    const edited = await request('?page=application-edit', {action: 'save-application', csrf: field(application.body, 'csrf'), revision: field(application.body, 'revision'),
        applicant_first_name: 'Changed', applicant_last_name: 'Legal Name', applicant_email: 'edited@example.com', status: 'Draft'});
    assert.equal(edited.status, 303);
    const savedApplication = await request(new URL(edited.location, base).search);
    assert.match(savedApplication.body, /name="applicant_first_name" value="Changed"/);
    assert.match(savedApplication.body, /name="applicant_last_name" value="Legal Name"/);
    assert.match(savedApplication.body, /name="applicant_email" value="edited@example.com"/);
    assert.ok(json(savedApplication.body, 'draft-recovery-receipts').includes(draftKey), 'Confirmed save did not acknowledge recovery copy');
    assert.match((await request('?page=application-edit')).body, /name="applicant_first_name" value="Sam"/, 'Application edits changed profile defaults');
    assert.doesNotMatch((await request('?page=admissions')).body, /href="[^"]*page=applications"/);
    console.log('Module admin HTTP checks passed: seven roles, GET/POST configuration boundaries, navigation, both builders, read-only shared lists, visitor submission, stale versions, and historical snapshots.');
})().catch(error => { console.error(error); process.exitCode = 1; });
