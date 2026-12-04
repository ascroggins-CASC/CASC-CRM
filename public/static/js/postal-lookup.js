(() => {
    'use strict';
    const settingsNode=document.getElementById('postal-service-settings');
    const settings=settingsNode?JSON.parse(settingsNode.textContent):{enabled:false};
    const cache=new Map();
    const node=(tag,text,className)=>{const element=document.createElement(tag);if(text!==undefined)element.textContent=text;if(className)element.className=className;return element;};
    // Built-in browser adapters. Custom providers use the same-origin postal endpoint.
    const providers={zippopotamus:{
        url:(country,zip)=>'https://api.zippopotam.us/'+country.toLowerCase()+'/'+zip,
        parse:(data,zip)=>{
            if(!data||data['post code']!==zip||data['country abbreviation']!=='US'||!Array.isArray(data.places)||data.places.length>100)throw new Error('The provider returned an unexpected result. Enter city and state manually.');
            const places=[],seen=new Set();
            for(const item of data.places){
                const city=item['place name'],state=item['state abbreviation'],stateName=item.state;
                if(typeof city!=='string'||!city.trim()||city.length>160||typeof state!=='string'||!/^[A-Z]{2}$/.test(state)||typeof stateName!=='string'||!stateName||stateName.length>160)throw new Error('The provider returned an incomplete result. Enter city and state manually.');
                const key=city+'|'+state;if(!seen.has(key)){seen.add(key);places.push({city:city.trim(),state,stateName});}
            }
            return places;
        }
    }};
    function zipCode(value){const match=String(value).trim().match(/^(\d{5})(?:-\d{4})?$/);return match?match[1]:null;}
    async function lookup(value,country='US',provider=settings.provider||'zippopotamus'){
        const zip=zipCode(value),adapter=providers[provider];
        const custom=!adapter&&/^postal_[a-f0-9]{16}$/.test(provider);
        if(!zip||country!=='US'||(!adapter&&!custom))throw new Error('Enter a U.S. ZIP code with five digits, or ZIP+4.');
        const key=provider+':'+country+':'+zip;if(cache.has(key))return cache.get(key);
        const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),custom?10000:5000);
        try{
            let response;
            if(custom){
                const fields=new FormData();fields.set('csrf',settings.csrf||'');fields.set('revision',settings.revision);fields.set('zip',zip);fields.set('country',country);fields.set('provider',provider);
                const endpoint=settings.applicantRegistration?'applicant.php?view=register':'postal-lookup.php';
                if(settings.applicantRegistration)fields.set('action','postal-lookup');
                else if(document.getElementById('postal-provider-select'))fields.set('test','1');
                response=await fetch(endpoint,{method:'POST',body:fields,signal:controller.signal,credentials:'same-origin',redirect:'error'});
            }else response=await fetch(adapter.url(country,zip),{signal:controller.signal,credentials:'omit',referrerPolicy:'no-referrer',redirect:'error'});
            if(response.status===404)return [];
            const text=await response.text();if(text.length>64000)throw new Error('Response too large');
            const data=JSON.parse(text);
            if(!response.ok||data.errors)throw new Error(custom?(data.errors||['Provider unavailable']).join(' '):'Provider unavailable');
            const places=custom?data.places:adapter.parse(data,zip);
            if(!Array.isArray(places)||places.length>100||places.some(place=>typeof place.city!=='string'||place.city.length>160||typeof place.stateName!=='string'||place.stateName.length>160||! /^[A-Z]{2}$/.test(place.state)))throw new Error('Invalid result');
            if(cache.size>=100)cache.delete(cache.keys().next().value);cache.set(key,places);return places;
        }catch(error){
            if(error.message?.startsWith('The provider returned')||custom&&error.name!=='AbortError')throw error;
            throw new Error('ZIP lookup is unavailable. You can enter city and state manually.');
        }finally{clearTimeout(timer);}
    }
    const normalized=value=>String(value).trim().toLowerCase();
    const isUnitedStates=value=>['us','usa','united states','united states of america'].includes(normalized(value));
    function countryCode(control){
        if(!control||!control.value.trim())return 'US';
        const values=[control.value];if(control.tagName==='SELECT')values.push(control.selectedOptions[0]?.textContent||'');
        return values.some(isUnitedStates)?'US':'';
    }
    function uniqueChoiceValue(control,matches){
        const options=Array.from(control.options).filter(option=>!option.disabled&&option.value!==''&&matches(option));
        const values=[...new Set(options.map(option=>option.value))];return values.length===1?values[0]:null;
    }
    function desiredValue(control,code,label){
        if(control.tagName!=='SELECT')return code;
        return uniqueChoiceValue(control,option=>normalized(option.value)===normalized(code)||normalized(option.textContent)===normalized(label));
    }
    function setValue(control,value){
        if(control.value===value)return;
        control.value=value;
        control.dispatchEvent(new Event('input',{bubbles:true}));
        control.dispatchEvent(new Event('change',{bubbles:true}));
    }
    function init(root=document){
        if(!settings.enabled||(!providers[settings.provider]&&!settings.custom)||!settings.countries?.includes('US'))return;
        root.querySelectorAll('[data-postal-binding]').forEach(wrapper=>{
            if(wrapper.dataset.postalInitialized)return;
            const scope=wrapper.closest('[data-postal-scope]')||wrapper.closest('form');if(!scope)return;
            let binding;try{binding=JSON.parse(wrapper.dataset.postalBinding);}catch{return;}
            const fields=Array.from(scope.querySelectorAll('[data-branch-field]'));
            const target=id=>{const field=fields.find(item=>item.dataset.branchField===id);return field?.querySelector('select, input:not([type="search"]), textarea')||null;};
            const zip=wrapper.querySelector('input:not([type="search"])'),city=target(binding.city),state=target(binding.state),country=binding.country?target(binding.country):null;
            if(!zip||!city||!state||(binding.country&&!country))return;
            const international=binding.international?target(binding.international):null;
            if(binding.international&&!international)return;
            const isDomestic=()=>!international?.checked&&countryCode(country)==='US';
            wrapper.dataset.postalInitialized='1';
            const search=node('div',undefined,'postal-search');
            const trigger=node('button',undefined,'postal-search-button');trigger.type='button';
            const icon=document.createElementNS('http://www.w3.org/2000/svg','svg');
            for(const [key,value] of Object.entries({viewBox:'0 0 24 24',fill:'none',stroke:'currentColor','stroke-width':'2','stroke-linecap':'round','stroke-linejoin':'round','aria-hidden':'true'}))icon.setAttribute(key,value);
            const path=document.createElementNS('http://www.w3.org/2000/svg','path');icon.append(path);trigger.append(icon);
            zip.before(search);search.append(zip,trigger);
            const feedback=node('div',undefined,'postal-feedback');
            const status=node('p',undefined,'postal-status small');
            status.setAttribute('role','status');status.setAttribute('aria-atomic','true');
            const results=node('select',undefined,'postal-options');results.hidden=true;
            results.setAttribute('aria-label','City and state for this ZIP');
            feedback.append(status,results);search.after(feedback);
            let generation=0,queuedSearch,searchKey,match,fillingCountry=false;
            const usable=control=>!control.disabled&&!control.closest('[hidden]');
            const location=place=>place.city+', '+place.state;
            function selectedPlace(){
                if(!match)return null;
                return match.places.length===1?match.places[0]:(results.value===''?null:match.places[Number(results.value)]);
            }
            function updateButton(){
                const place=selectedPlace();
                const label=place?'Apply '+location(place):match?'Choose a city to apply':'Search ZIP code';
                trigger.dataset.match=match?'true':'false';
                trigger.setAttribute('aria-label',label);trigger.title=label;
                path.setAttribute('d',match?'m5 12 4 4L19 6':'M21 21l-4.35-4.35M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0');
            }
            function show(text){status.textContent=text;}
            function clearMatch(){match=undefined;results.replaceChildren();results.hidden=true;updateButton();}
            function updateAvailability(){
                trigger.hidden=!!international?.checked;
                feedback.hidden=trigger.hidden;
            }
            updateButton();
            updateAvailability();
            function apply(place,blankOnly){
                if(!usable(city)||!usable(state)){
                    if(!blankOnly)show('City or state is unavailable on this step. Enter it manually.');
                    return false;
                }
                const cityValue=city.tagName==='SELECT'?desiredValue(city,place.city,place.city):place.city;
                const stateValue=desiredValue(state,place.state,place.stateName);
                if(cityValue===null||stateValue===null){show('City or state is unavailable on this form. Enter the address manually.');return false;}
                for(const [control,value]of [[city,cityValue],[state,stateValue]]){
                    if(!usable(control))continue;
                    if(blankOnly&&control.value.trim()!=='')continue;
                    setValue(control,value);
                }
                return city.value===cityValue&&state.value===stateValue;
            }
            function fillCountry(){
                if(!country||!usable(country)||country.value.trim())return;
                const value=country.tagName==='SELECT'
                    ? uniqueChoiceValue(country,option=>isUnitedStates(option.value)||isUnitedStates(option.textContent))
                    : 'United States';
                if(value===null)return;
                fillingCountry=true;
                try{setValue(country,value);}
                finally{fillingCountry=false;}
            }
            async function run(explicit=false){
                clearTimeout(queuedSearch);
                if(!usable(zip)||country&&!usable(country))return;
                if(!isDomestic()){
                    if(explicit)show('ZIP lookup is available for United States addresses.');
                    return;
                }
                const originalZip=zip.value,code=zipCode(originalZip);
                if(!code){if(explicit)show('Enter a five-digit ZIP or ZIP+4.');return;}
                if(!explicit&&searchKey===originalZip)return;
                searchKey=originalZip;
                const sequence=++generation;
                const current=()=>sequence===generation&&zip.value===originalZip&&wrapper.isConnected&&usable(zip)&&(!country||usable(country))&&isDomestic();
                clearMatch();show('Searching…');trigger.disabled=true;
                try{
                    const places=await lookup(code,'US');
                    if(!current())return;
                    if(!places.length){show('ZIP not found. Enter city and state manually.');return;}
                    fillCountry();
                    if(!current())return;
                    match={places,current};
                    if(places.length===1){
                        show(location(places[0]));
                        if(settings.behavior==='fill_blank')apply(places[0],true);
                    }else{
                        const prompt=node('option','Choose a city');prompt.value='';
                        results.append(prompt);
                        places.forEach((place,index)=>{
                            const option=node('option',location(place));option.value=String(index);results.append(option);
                        });
                        results.value='';results.hidden=false;
                        show('Choose a city, then use the checkmark to apply it.');
                    }
                    updateButton();
                }catch(error){if(current()){searchKey=undefined;show(error.message);}}
                finally{if(sequence===generation)trigger.disabled=false;}
            }
            function invalidate(){clearTimeout(queuedSearch);generation++;searchKey=undefined;clearMatch();show('');trigger.disabled=false;}
            function activate(){
                if(!match)return run(true);
                if(!match.current())return;
                const place=selectedPlace();
                if(!place){results.focus();return;}
                if(apply(place,false))show(location(place));
            }
            zip.addEventListener('input',()=>{
                invalidate();
                if(zipCode(zip.value)&&isDomestic())queuedSearch=setTimeout(run,400);
            });
            zip.addEventListener('change',()=>run());
            zip.addEventListener('keydown',event=>{
                if(event.key!=='Enter'||event.isComposing||international?.checked)return;
                event.preventDefault();event.stopPropagation();
                if(!trigger.disabled)return activate();
            });
            country?.addEventListener('change',()=>{if(!fillingCountry){invalidate();return run();}});
            international?.addEventListener('change',()=>{invalidate();updateAvailability();});
            results.addEventListener('change',updateButton);
            trigger.addEventListener('click',activate);
        });
    }
    const dialog=document.getElementById('postal-test-dialog'),openTest=document.getElementById('open-postal-test');
    if(dialog&&openTest){
        openTest.addEventListener('click',()=>{dialog.showModal();document.getElementById('postal-test-zip').focus();});
        document.getElementById('close-postal-test').addEventListener('click',()=>dialog.close());
        dialog.addEventListener('close',()=>openTest.focus());
    }
    const test=document.getElementById('postal-test-button');
    if(test)test.addEventListener('click',async()=>{
        const result=document.getElementById('postal-test-result');test.disabled=true;result.textContent='Looking up ZIP…';
        try{const places=await lookup(document.getElementById('postal-test-zip').value,'US',document.getElementById('postal-provider-select')?.value||settings.provider||'zippopotamus');result.textContent=places.length?places.map(place=>place.city+', '+place.state+' - '+place.stateName).join('; '):'No suggestion found. Manual entry remains available.';}
        catch(error){result.textContent=error.message;}finally{test.disabled=false;}
    });
    window.CrmPostalLookup={init,lookup,zipCode,desiredValue};init();
})();
