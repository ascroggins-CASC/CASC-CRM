(() => {
    'use strict';const dataNode=document.getElementById('postal-provider-data');if(!dataNode)return;
    const data=JSON.parse(dataNode.textContent),dialog=document.getElementById('postal-provider-dialog'),form=document.getElementById('postal-provider-form'),select=document.getElementById('postal-provider-select'),save=document.getElementById('save-postal-provider'),feedback=document.getElementById('postal-provider-feedback'),results=document.getElementById('postal-provider-results');
    const input=name=>form.elements.namedItem(name);let providerId='',busy=false,returnFocus;
    function auth(){form.querySelector('[data-provider-header]').hidden=input('auth').value!=='header';form.querySelector('[data-provider-secret]').hidden=input('auth').value==='none';}
    function editState(){document.getElementById('edit-postal-provider').hidden=!data.providers[select.value];}select.addEventListener('change',editState);editState();
    function open(id,button){
        providerId=id;returnFocus=button;form.reset();const provider=data.providers[id];
        document.getElementById('postal-provider-title').textContent=provider?'Edit lookup provider':'Add lookup provider';
        for(const key of ['name','url','auth','header','results','city','state','stateName'])input(key).value=provider?.[key]??(key==='auth'?'none':'');
        input('secret').value='';input('secret').placeholder=provider?.keyConfigured?'Leave blank to keep saved key':'Enter key';document.getElementById('postal-provider-key-status').textContent=provider?.keyConfigured?'A key is saved. It is never displayed.':'';
        feedback.textContent='';results.replaceChildren();save.disabled=true;auth();dialog.showModal();input('name').focus();
    }
    const add=document.getElementById('add-postal-provider'),edit=document.getElementById('edit-postal-provider');add.addEventListener('click',()=>open('',add));edit.addEventListener('click',()=>open(select.value,edit));
    document.getElementById('close-postal-provider').addEventListener('click',()=>{if(!busy)dialog.close();});dialog.addEventListener('close',()=>{input('secret').value='';returnFocus?.focus();});dialog.addEventListener('cancel',event=>{if(busy)event.preventDefault();});
    form.addEventListener('input',()=>{save.disabled=true;results.replaceChildren();});input('auth').addEventListener('change',()=>{save.disabled=true;auth();});
    function definition(){const result={};for(const key of ['name','url','auth','header','secret','results','city','state','stateName'])result[key]=input(key).value;return result;}
    async function submit(action){
        if(busy||!form.reportValidity())return;busy=true;save.disabled=true;const test=document.getElementById('test-postal-provider');test.disabled=true;document.getElementById('close-postal-provider').disabled=true;
        const fields=new FormData();fields.set('action',action);fields.set('csrf',data.csrf);fields.set('postal_revision',data.revision);fields.set('provider_id',providerId);fields.set('definition',JSON.stringify(definition()));fields.set('zip',input('zip').value);
        // Freeze the tested values until the server finishes checking them.
        Array.from(form.elements).forEach(control=>{if(control.tagName!=='BUTTON')control.disabled=true;});feedback.textContent=action==='test-postal-provider'?'Testing connection and response mappings…':'Saving provider…';
        try{
            const response=await fetch('./?page=api-config',{method:'POST',body:fields,credentials:'same-origin'});const out=await response.json();if(!response.ok||out.errors)throw new Error((out.errors||['Provider setup failed.']).join(' '));
            if(out.url){location.assign(out.url);return;}
            results.replaceChildren();for(const place of out.places){const row=document.createElement('p');row.textContent=place.city+', '+place.state+' — '+place.stateName;results.append(row);}feedback.textContent=out.message;save.disabled=false;
        }catch(error){feedback.textContent=error.message;}
        finally{busy=false;test.disabled=false;document.getElementById('close-postal-provider').disabled=false;Array.from(form.elements).forEach(control=>{if(control.tagName!=='BUTTON')control.disabled=false;});}
    }
    form.addEventListener('submit',event=>{event.preventDefault();submit('test-postal-provider');});save.addEventListener('click',()=>submit('save-postal-provider'));
})();
