const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
class Element{
    constructor(tag='div',text=''){this.tagName=tag.toUpperCase();this.textContent=text;this.children=[];this.dataset={};this.value='';this.disabled=false;this.hidden=false;this.isConnected=true;this.events={};}
    append(...items){this.children.push(...items);}replaceChildren(...items){this.children=items;}setAttribute(key,value){this[key]=value;}addEventListener(key,fn){this.events[key]=fn;}dispatchEvent(event){this.dispatched??=[];this.dispatched.push(event.type);this.events[event.type]?.(event);}
    before(item){item.wrapper=this.wrapper;this.wrapper.append(item);}after(item){this.wrapper.append(item);}
    focus(){this.focused=true;}getAttribute(key){return this[key]??null;}
    closest(selector){if(selector==='form')return this.form||null;if(selector==='[hidden]')return this.hidden?this:null;return null;}
    querySelector(){return this.control||null;}querySelectorAll(){return this.fields||[];}
    get options(){return this.children;}get selectedOptions(){return this.children.filter(option=>option.value===this.value);}
}
function fixture(behavior='suggest',custom=false,applicantRegistration=false){
    const zip=new Element('input'),city=new Element('input'),state=new Element('select'),country=new Element('select'),international=new Element('input');zip.id='zip';zip.value='10001';
    for(const [value,label]of [['','Choose'],['custom-ny','New York'],['AR','Arkansas']]){const option=new Element('option',label);option.value=value;state.append(option);}
    const usa=new Element('option','United States of America');usa.value='country-catalog-840';country.append(usa);country.value=usa.value;
    const wrappers=[zip,city,state,country,international].map((control,index)=>{const wrapper=new Element();wrapper.dataset.branchField=['zip','city','state','country','international'][index];wrapper.control=control;return wrapper;});
    zip.wrapper=wrappers[0];
    wrappers[0].dataset.postalBinding=JSON.stringify(applicantRegistration?{city:'city',state:'state',international:'international'}:{city:'city',state:'state',country:'country'});const form=new Element('form');form.fields=wrappers;wrappers[0].form=form;
    const setting=new Element('script',JSON.stringify({enabled:true,provider:custom?'postal_0123456789abcdef':'zippopotamus',custom,applicantRegistration,providerName:custom?'School postal service':'Zippopotam.us',countries:['US'],behavior,revision:4,csrf:'fixture-csrf'}));
    const document={getElementById:id=>id==='postal-service-settings'?setting:null,createElement:tag=>new Element(tag),createElementNS:(_,tag)=>new Element(tag),querySelectorAll:()=>[wrappers[0]]};
    const timers=new Map();let sequence=0;
    const context={document,window:{},Map,Set,Event,FormData,AbortController,
        setTimeout(fn,delay){timers.set(++sequence,{fn,delay});return sequence;},clearTimeout(id){timers.delete(id);},
        fetch:async(url,options)=>{context.calls.push({url,options});if(context.failure)throw new Error('offline');if(context.wait)return context.wait;return {ok:true,status:context.status||200,text:async()=>JSON.stringify(context.response)};},calls:[],response:{'post code':'10001','country abbreviation':'US',places:[{'place name':'New York',state:'New York','state abbreviation':'NY'}]}};
    vm.runInNewContext(fs.readFileSync('public/static/js/postal-lookup.js','utf8'),context);
    const [search,feedback]=wrappers[0].children,[message,results]=feedback.children;
    assert.equal(feedback.children.length,2,'ZIP feedback should only contain the result status and choices');
    const settle=()=>[...timers.values()].find(timer=>timer.delay===400)?.fn();
    return {context,zip,city,state,country,international,results,message,settle,search:search.children[1],api:context.window.CrmPostalLookup};
}
(async()=>{
    let f=fixture();assert.equal(f.api.zipCode('00901-1234'),'00901');assert.equal(f.api.zipCode('1000'),null);
    const enter=fixture();let prevented=false, stopped=false;
    const key={key:'Enter',preventDefault(){prevented=true;},stopPropagation(){stopped=true;}};
    await enter.zip.events.keydown(key);
    assert.ok(prevented && stopped,'ZIP Enter reached form navigation');assert.equal(enter.search.dataset.match,'true');
    await enter.zip.events.keydown(key);assert.equal(enter.city.value,'New York','Enter did not apply a match');
    enter.zip.value='100';enter.zip.events.input();prevented=stopped=false;
    await enter.zip.events.keydown(key);
    assert.ok(prevented && stopped,'An incomplete ZIP submitted the form');assert.match(enter.message.textContent,/five-digit/);
    f.country.value='';
    f.zip.events.input();assert.equal(f.context.calls.length,0,'Typing did not debounce');
    const searchIcon=f.search.children[0].children[0].d;
    await f.settle();assert.equal(f.search.dataset.match,'true');assert.notEqual(f.search.children[0].children[0].d,searchIcon);
    assert.equal(f.country.value,'country-catalog-840','US selection should use the school’s stored choice code');
    assert.deepEqual(f.country.dispatched,['input','change']);
    assert.equal(f.message.textContent,'New York, NY');assert.equal(f.search['aria-label'],'Apply New York, NY');
    await f.zip.events.change();assert.equal(f.context.calls.length,1,'Blur repeated the completed search');
    assert.equal(f.city.value,'','Suggestion overwrote answer');
    f.search.events.click();assert.equal(f.city.value,'New York');assert.equal(f.state.value,'custom-ny','Did not match school-owned list label');assert.equal(f.results.hidden,true);
    assert.equal(f.context.calls[0].url,'https://api.zippopotam.us/us/10001');assert.equal(f.context.calls[0].options.credentials,'omit');
    f.zip.value='1000';f.zip.events.input();assert.equal(f.search.children[0].children[0].d,searchIcon);assert.equal(f.settle(),undefined);
    f=fixture('fill_blank');f.city.value='Existing city';await f.zip.events.change();assert.equal(f.city.value,'Existing city');assert.equal(f.state.value,'custom-ny');
    assert.equal(f.search['aria-label'],'Apply New York, NY','An existing different city should still offer an explicit replacement');
    f=fixture('fill_blank');await f.zip.events.change();assert.equal(f.city.value,'New York');assert.equal(f.results.hidden,true,'Autofill should not require a second click');
    f=fixture('fill_blank');f.context.response.places.push({'place name':'Other place',state:'New York','state abbreviation':'NY'});await f.zip.events.change();assert.equal(f.city.value,'','Multiple places were auto-selected');assert.equal(f.results.children.length,3);
    f.search.events.click();assert.equal(f.results.focused,true);assert.equal(f.city.value,'');
    f.results.value='1';f.results.events.change();assert.equal(f.search['aria-label'],'Apply Other place, NY');f.search.events.click();assert.equal(f.city.value,'Other place');assert.equal(f.message.textContent,'Other place, NY');
    f=fixture();f.context.failure=true;await f.zip.events.change();assert.match(f.message.textContent,/unavailable/);assert.equal(f.search.dataset.match,'false');assert.equal(f.city.disabled,false);
    f=fixture();f.country.value='';f.context.status=404;await f.search.events.click();assert.match(f.message.textContent,/ZIP not found/);assert.equal(f.search.dataset.match,'false');assert.equal(f.country.value,'','An unmatched ZIP should leave country blank');
    f=fixture();f.country.value='CAN';await f.zip.events.change();assert.equal(f.context.calls.length,0,'International lookup sent as US');
    f=fixture();f.country.tagName='INPUT';f.country.value='';await f.search.events.click();assert.equal(f.country.value,'United States','Text country should use the country name');
    f.country.value='CAN';await f.country.events.change();assert.equal(f.search.dataset.match,'false','Selecting a non-US country should clear the match');
    f.country.value='USA';await f.country.events.change();assert.equal(f.search.dataset.match,'true','Selecting the country should run a valid ZIP search');assert.equal(f.country.value,'USA');
    f=fixture();f.country.value='';let finishCountry;
    f.context.wait=new Promise(resolve=>finishCountry=resolve);const pendingCountry=f.zip.events.change();
    f.country.value='CAN';await f.country.events.change();
    finishCountry({ok:true,status:200,text:async()=>JSON.stringify(f.context.response)});await pendingCountry;
    assert.equal(f.country.value,'CAN','A pending U.S. match overwrote the selected country');assert.equal(f.search.dataset.match,'false');
    f=fixture();f.city.hidden=true;await f.zip.events.change();f.search.events.click();assert.equal(f.city.value,'','Hidden field filled');
    f=fixture();f.context.response.places[0]['place name']='<img src=x onerror=bad>';await f.zip.events.change();assert.equal(f.message.textContent,'<img src=x onerror=bad>, NY');
    f=fixture();f.context.response['post code']='99999';await f.zip.events.change();assert.match(f.message.textContent,/unexpected/);
    f=fixture();let release;f.context.wait=new Promise(resolve=>release=resolve);const pending=f.zip.events.change();f.zip.value='90210';f.zip.events.input();release({ok:true,status:200,text:async()=>JSON.stringify(f.context.response)});await pending;assert.equal(f.results.children.length,0,'Stale result offered');assert.equal(f.search.dataset.match,'false');
    f=fixture('fill_blank',true);
    f.context.response={places:[{city:'New York',state:'NY',stateName:'New York'}]};
    await f.zip.events.change();
    assert.equal(f.city.value,'New York');assert.equal(f.state.value,'custom-ny');
    const customRequest=f.context.calls[0];
    assert.equal(customRequest.url,'postal-lookup.php');
    assert.deepEqual(Object.fromEntries(customRequest.options.body),{csrf:'fixture-csrf',revision:'4',zip:'10001',country:'US',provider:'postal_0123456789abcdef'});
    f=fixture('fill_blank',true,true);
    f.context.response={places:[{city:'New York',state:'NY',stateName:'New York'}]};
    let finishApplicant;
    f.context.wait=new Promise(resolve=>finishApplicant=resolve);
    const lookupInFlight=f.zip.events.change();
    f.international.checked=true;
    f.international.events.change();
    assert.equal(f.search.hidden,true);
    finishApplicant({ok:true,status:200,text:async()=>JSON.stringify(f.context.response)});
    await lookupInFlight;
    assert.equal(f.city.value,'','Pending ZIP lookup filled an international address');
    f.zip.events.input();
    assert.equal(f.settle(),undefined,'International postal code initiated a search');
    delete f.context.wait;
    f.international.checked=false;
    f.international.events.change();
    assert.equal(f.search.hidden,false);
    await f.zip.events.change();
    assert.equal(f.city.value,'New York');
    assert.equal(f.context.calls.length,1,'The unchanged ZIP should reuse the cached result');
    const applicantRequest=f.context.calls[0];
    assert.equal(applicantRequest.url,'applicant.php?view=register');
    assert.equal(applicantRequest.options.body.get('action'),'postal-lookup');
    console.log('Postal UI passed: inline search, debounce, match indicator, country prompts, explicit choice, blank-only fill, stale responses and same-origin custom lookups.');
})().catch(error=>{console.error(error);process.exitCode=1;});
