const assert = require('node:assert/strict');
const fs = require('node:fs');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const {spawn} = require('node:child_process');

const root = path.resolve(__dirname, '..');
const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'cocampus-setup-http-'));
const windowsPhp = path.join(process.env.TEMP || os.tmpdir(), 'crm-php-runtime', 'php', 'php.exe');
const php = process.env.CRM_TEST_PHP || (fs.existsSync(windowsPhp) ? windowsPhp : 'php');
const setupKey = 'fixture_key_xxHnjPpZvRt5SuvM7N7RKR';
const databaseName = process.env.CRM_SETUP_TEST_DATABASE || '';
const children = [];
const router = path.join(fixture, 'router.php');
const databaseFile = path.join(fixture, 'database.local.json');
const staffFile = path.join(fixture, 'staff-users.json');
const password = 'A fixture passphrase 5LZ7';
const env = {...process.env, CRM_SETUP_TEST_ROOT: root, CRM_SETUP_TEST_KEY: setupKey,
    CRM_STAFF_STORE: staffFile, CRM_WORKSPACE_CONFIG: path.join(fixture, 'workspace-configuration.json'),
    CRM_THEME_STORE: path.join(fixture, 'site-theme.json'), CRM_DATABASE_CONFIG: databaseFile};
fs.writeFileSync(router, '<?php\n' + [
    // The Windows fixture emulates only trusted FastCGI parameters. The unmodified
    // built-in server is also tested and must reject direct or header-forged setup.
    "define('App\\\\Core\\\\PHP_SAPI', 'fpm-fcgi');",
    "$mode = getenv('CRM_SETUP_TEST_MODE');",
    "if ($mode === 'key') { putenv('CRM_STAFF_FPM=1'); } else { $_SERVER['CRM_STAFF_SITE'] = '1'; }",
    "$_SERVER['HTTPS'] = 'on';",
    "$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);",
    "$file = ['/' => 'index.php', '/setup.php' => 'setup.php', '/login.php' => 'login.php'][$path] ?? null;",
    "if ($file === null) { http_response_code(404); exit; }",
    "if ($file === 'setup.php' && $mode === 'key') { $_SERVER['CRM_SETUP_KEY'] = getenv('CRM_SETUP_TEST_KEY'); }",
    "if ($file === 'setup.php' && $mode === 'trusted') { $_SERVER['CRM_SETUP_INSTALLER_IP'] = '127.0.0.1'; }",
    "if ($file === 'setup.php' && $mode === 'blocked') { $_SERVER['CRM_SETUP_INSTALLER_IP'] = '192.0.2.10'; }",
    "require getenv('CRM_SETUP_TEST_ROOT') . '/public/' . $file;"
].join('\n'));

async function start(useRouter, mode = 'key') {
    const port = await new Promise(resolve => {
        const server = net.createServer();
        server.listen(0, '127.0.0.1', () => {
            const {port} = server.address();
            server.close(() => resolve(port));
        });
    });
    const options = JSON.parse(process.env.CRM_SETUP_TEST_PHP_OPTIONS || '[]');
    const child = spawn(php, [...options, '-S', '127.0.0.1:' + port, '-t', path.join(root, 'public'),
        ...(useRouter ? [router] : [])], {cwd: root, env: {...env, CRM_SETUP_TEST_MODE: mode}, stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true});
    children.push(child);
    let errors = '';
    child.stderr.on('data', message => { errors = (errors + message).slice(-5000); });
    const base = 'http://127.0.0.1:' + port;
    for (let i = 0; i < 50; i++) {
        const ready = await fetch(base + '/setup.php').catch(() => null);
        if (ready) { await ready.arrayBuffer(); return {base, errors: () => errors}; }
        await new Promise(resolve => setTimeout(resolve, 40));
    }
    throw Error('PHP fixture did not start: ' + errors);
}
function token(html) {
    const match = html.match(/name="csrf" value="([^"]+)"/);
    assert.ok(match, 'Missing CSRF token');
    return match[1];
}

(async () => {
    if (databaseName && !/^cocampus_setup_test_[a-z0-9_]+$/.test(databaseName)) {
        throw Error('Use a dedicated empty database named cocampus_setup_test_…');
    }
    const normal = await start(false);
    const denied = await fetch(normal.base + '/setup.php', {headers: {HTTPS:'on', CRM_SETUP_KEY:setupKey}});
    assert.equal(denied.status, 404);
    const blocked = await start(true, 'blocked');
    const forged = await fetch(blocked.base + '/setup.php', {
        headers: {CRM_SETUP_INSTALLER_IP: '127.0.0.1', 'X-Forwarded-For': '192.0.2.10'}
    });
    assert.equal(forged.status, 404);
    const legacy = await start(true, 'key');
    assert.match(await (await fetch(legacy.base + '/setup.php')).text(), /name="setup_key"/);
    const fixtureServer = await start(true, 'trusted');
    let cookie = '';
    let loginCookie = '';
    async function request(route, form) {
        const response = await fetch(fixtureServer.base + route, {
            method: form ? 'POST' : 'GET', body: form ? new URLSearchParams(form) : undefined,
            redirect: 'manual', headers: {Cookie: [cookie, loginCookie].filter(Boolean).join('; ')}
        });
        const setCookie = (response.headers.get('set-cookie') || '').split(';')[0];
        if (setCookie.startsWith('cocampus_setup=')) cookie = setCookie;
        if (setCookie.startsWith('cocampus_staff=')) loginCookie = setCookie;
        return {status:response.status, location:response.headers.get('location'), body:await response.text()};
    }
    const initial = await request('/');
    assert.equal(initial.status,303,fixtureServer.errors());
    assert.match(initial.location,/setup\.php$/);
    const form = await request('/setup.php');
    assert.match(form.body, /First administrator/);
    assert.doesNotMatch(form.body, /name="setup_key"/);
    const csrf = token(form.body);
    assert.equal((await request('/setup.php', {action:'install', csrf:'wrong'})).status,403);
    assert.equal((await request('/setup.php', {action:'unlock', csrf, setup_key:''})).status,403);
    const validation = await request('/setup.php', {action:'install', csrf});
    assert.ok([422, 503].includes(validation.status), validation.body);
    assert.match(validation.body, /Enter the database name|Enable PHP|must support Argon2id/);
    assert.equal(fs.existsSync(databaseFile),false);
    if (databaseName) {
        const install = {action:'install',csrf:token(form.body),database:databaseName,
            db_username:process.env.CRM_SETUP_TEST_DATABASE_USER, db_password:process.env.CRM_SETUP_TEST_DATABASE_PASSWORD,
            db_port:process.env.CRM_SETUP_TEST_DATABASE_PORT||'3306',
            setup_db_username:process.env.CRM_SETUP_TEST_MIGRATION_USER||'',setup_db_password:process.env.CRM_SETUP_TEST_MIGRATION_PASSWORD||'',
            first_name:'Setup',last_name:'Fixture',username:'setup-admin',email:'setup@example.test',
            admin_password:password,admin_confirmation:password,site_name:'Example Campus'};
        const wrongPassword = await request('/setup.php',{...install,admin_confirmation:'other'});
        assert.equal(wrongPassword.status,422,fixtureServer.errors());
        assert.equal(fs.existsSync(databaseFile),false);
        if (process.env.CRM_SETUP_TEST_PARTIAL_SCHEMA_USER) {
            const partial = await request('/setup.php', {...install,
                setup_db_username:process.env.CRM_SETUP_TEST_PARTIAL_SCHEMA_USER,
                setup_db_password:process.env.CRM_SETUP_TEST_PARTIAL_SCHEMA_PASSWORD});
            assert.equal(partial.status,422,fixtureServer.errors());
            assert.match(partial.body,/Could not apply 002_module_forms\.sql/);
            assert.equal(fs.existsSync(databaseFile),false);
            assert.equal(fs.existsSync(staffFile),false);
        }
        const complete = await request('/setup.php',install);
        assert.equal(complete.status,303,complete.body.replace(/<[^>]+>/g,' ').trim().slice(0,500));
        assert.match(complete.location,/login\.php$/);
        assert.ok(fs.existsSync(path.join(fixture,'sample-data-disabled')));
        const workspace = JSON.parse(fs.readFileSync(env.CRM_WORKSPACE_CONFIG, 'utf8')).configuration;
        assert.equal(workspace.include_examples, false);
        for (const key of ['admissions_schema', 'admissions_forms', 'recruitment_schema', 'recruitment_forms', 'additional_forms', 'validation_lists']) {
            assert.deepEqual(workspace[key], [], key + ' was seeded during installation');
        }
        assert.equal(JSON.parse(fs.readFileSync(databaseFile,'utf8')).username,install.db_username);
        assert.ok(!fs.readFileSync(staffFile,'utf8').includes(password));
        assert.equal((await request('/setup.php')).status,404);
        assert.equal((await request('/setup.php',install)).status,404);
        const login = await request('/login.php');
        assert.equal((await request('/login.php',{csrf:token(login.body),username:install.username,password})).status,303);
        assert.equal((await request('/')).status,200);
        const migrations = await request('/?page=migrations');
        assert.match(migrations.body, /Check database connection/);
        assert.equal((await request('/?page=migrations',{action:'check-database',csrf:'invalid'})).status,403);
        const status = await request('/?page=migrations',{action:'check-database',csrf:token(migrations.body)});
        assert.equal(status.status,200);
        assert.match(status.body,/Database connected\. The migration journal was read\./);
        assert.equal((status.body.match(/>Applied<\/span>/g)||[]).length,7);
        console.log('MariaDB schema, private files, one-time lockout, and first administrator sign-in passed.');
    }
    console.log('Initial setup HTTP passed: shared pool, installer IP, forged-header rejection, legacy setup key, CSRF, and initial redirect.');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(async()=>{
    for(const child of children){
        if(child.exitCode!==null)continue;
        const exited = new Promise(resolve=>child.once('exit',resolve));
        child.kill();
        await exited;
    }
    const temp = path.resolve(os.tmpdir())+path.sep;
    if(!path.resolve(fixture).startsWith(temp) || !path.basename(fixture).startsWith('cocampus-setup-http-')) {
        throw Error('Invalid setup test cleanup path');
    }
    fs.rmSync(fixture,{recursive:true,force:true});
});
