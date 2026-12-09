const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const code = fs.readFileSync(require('node:path').join(__dirname,'../public/static/js/session-warning.js'),'utf8');

function fixture(extendable) {
    const extend = {addEventListener(_, fn){ this.click = fn; }};
    const signIn = {};
    const message = {};
    const root = {dataset:{remaining:'600',warning:'120',extendable:String(extendable),statusUrl:extendable ? '?page=session-status' : '',csrf:'synthetic'},
        querySelector: selector=>({'[data-session-message]':message,'[data-session-extend]':extend,'[data-session-sign-in]':signIn}[selector])};
    const pending = [];
    let now = 0;
    let scheduled;
    const announcement = {};
    const document = {getElementById:id=>id==='session-warning' ? root : announcement,addEventListener(_, fn){ this.show = fn; }};
    vm.runInNewContext(code,{document,Date:{now:()=>now},URLSearchParams,clearTimeout(){},
        setTimeout(fn,delay){ scheduled={fn,delay}; },fetch:async (_url,options)=> {
            pending.push(options);
            if (options.method==='POST') return {ok:true,json:async()=>({remaining:600,warning:120,extendable:true})};
            return now >= 600000 ? {ok:false,status:401} : {ok:true,json:async()=>({remaining:100,warning:120,extendable:true})};
        }});
    return {root,extend,signIn,message,announcement,document,pending,get timer(){return scheduled;},set now(value){now=value;}};
}
const tick = () => new Promise(resolve=>setImmediate(resolve));
(async()=>{
    const staff = fixture(true);
    assert.equal(staff.root.hidden,true);
    assert.equal(staff.timer.delay,480000);
    staff.now=500000;staff.timer.fn();await tick();
    assert.equal(staff.pending[0].method,undefined,'Warning renewal happened without an explicit click');
    assert.match(staff.message.textContent,/Save your work/);
    assert.equal(staff.announcement.textContent,staff.message.textContent);
    assert.equal(staff.extend.hidden,false);
    staff.extend.click();await tick();
    assert.equal(staff.pending[1].method,'POST');
    assert.equal(staff.pending[1].body.get('csrf'),'synthetic');
    assert.equal(staff.root.hidden,true);
    staff.now=1100000;staff.timer.fn();await tick();
    assert.equal(staff.signIn.hidden,false);
    assert.equal(staff.extend.hidden,true);
    assert.match(staff.message.textContent,/new tab/);

    const applicant = fixture(false);
    applicant.now=480000;applicant.timer.fn();await tick();
    assert.equal(applicant.root.hidden,false);
    assert.equal(applicant.extend.hidden,true);
    assert.equal(applicant.pending.length,0,'The fixed applicant session started polling');
    applicant.now=600000;applicant.timer.fn();await tick();
    assert.equal(applicant.signIn.hidden,false);
    console.log('Session warning passed: staff and applicant notices, explicit renewal, expiry, and preserved page.');
})().catch(error=>{console.error(error);process.exitCode=1;});
