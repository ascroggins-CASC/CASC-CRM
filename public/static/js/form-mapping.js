(function () {
    'use strict';
    var root=document.getElementById('field-mapping'); if(!root) { return; }
    var model=JSON.parse(document.getElementById('field-mapping-data').textContent);
    var rows=Array.from(root.querySelectorAll('[data-mapping-field]'));
    var state=document.getElementById('mapping-save-state'), dirty=false, busy=false;
    var undoButton=document.getElementById('undo-field-mapping'), history=[], savedSnapshot, previousSnapshot;
    var cleanLabel=state.textContent;
    var editableParts=['crm','target','existing','reference','crosswalk'];
    function constants() { return Array.from(root.querySelectorAll('[data-mapping-constant]')); }
    function capture() {
        return JSON.stringify({rows:rows.map(function(row){return {id:row.dataset.mappingField,values:editableParts.map(function(part){var control=row.querySelector('[data-mapping-'+part+']');return control?control.value:null;})};}),constants:constants().map(function(control){return [control.dataset.mappingConstant,control.value];})});
    }
    function updateUndo() { undoButton.disabled=busy || history.length===0; }
    function updateState() { state.textContent=dirty?'Unsaved mapping changes':cleanLabel;updateUndo(); }
    function restore(snapshot) {
        var saved=JSON.parse(snapshot);
        saved.rows.forEach(function(entry){var row=rows.find(function(candidate){return candidate.dataset.mappingField===entry.id;});if(!row)return;editableParts.forEach(function(part,index){var control=row.querySelector('[data-mapping-'+part+']');if(control && entry.values[index]!==null)control.value=entry.values[index];});describe(row);});
        saved.constants.forEach(function(entry){var control=constants().find(function(candidate){return candidate.dataset.mappingConstant===entry[0];});if(control)control.value=entry[1];});
    }
    undoButton.addEventListener('click',function(){
        if(busy || !history.length)return;
        previousSnapshot=history.pop();restore(previousSnapshot);dirty=previousSnapshot!==savedSnapshot;updateState();
    });
    var technicalDetails=document.getElementById('mapping-technical-details');
    var detailsDialog=document.getElementById('mapping-details-dialog');
    technicalDetails.addEventListener('click',function(){
        if(!technicalDetails.hidden && !detailsDialog.open) detailsDialog.showModal();
    });
    document.getElementById('close-mapping-details').addEventListener('click',function(){detailsDialog.close();});
    detailsDialog.addEventListener('close',function(){if(!technicalDetails.hidden) technicalDetails.focus();});
    function changed() {
        var current=capture();
        if(current!==previousSnapshot){history.push(previousSnapshot);if(history.length>50)history.shift();previousSnapshot=current;}
        dirty=current!==savedSnapshot;updateState();
    }
    function describe(row) {
        var target=model.targets[row.querySelector('[data-mapping-target]').value];
        var crmOnly=!target && model.module==='admissions';row.dataset.crmOnly=String(crmOnly);
        var badge=row.querySelector('[data-mapping-crm-only]');if(badge)badge.hidden=!crmOnly;
        row.querySelector('[data-mapping-conversion]').textContent=target ? target.resource+' · '+target.path.join('.')+' · '+(target.conversion==='guid'?'Choice code → imported Ethos GUID':target.conversion) : 'Kept in CRM';
    }
    rows.forEach(function(row) {
        row.querySelectorAll('input, select, textarea').forEach(function(control) { if(!control.hasAttribute('data-mapping-sample')) { control.addEventListener('change',function(){describe(row);changed();});control.addEventListener('input',changed); } });
        describe(row);
    });
    if(model.module==='admissions')root.querySelectorAll('[data-mapping-constant]').forEach(function(control){control.addEventListener('change',changed);});
    function collect() {
        var mapping={version:1,rows:{}},samples={};
        rows.forEach(function(row) {
            var id=row.dataset.mappingField;
            mapping.rows[id]={crm:row.querySelector('[data-mapping-crm]').value.trim(),target:row.querySelector('[data-mapping-target]').value,existing:row.querySelector('[data-mapping-existing]').value};
            var reference=row.querySelector('[data-mapping-reference]'),translations=row.querySelector('[data-mapping-crosswalk]');
            if(reference?.value) mapping.rows[id].referenceList=reference.value;
            if(translations?.value.trim()) {
                var crosswalk={};translations.value.split('\n').forEach(function(line){if(!line.trim())return;var split=line.indexOf('=');if(split<1)throw new Error('Use source value = destination code for each translation.');var from=line.slice(0,split).trim(),to=line.slice(split+1).trim();if(!to||Object.hasOwn(crosswalk,from))throw new Error('Use unique source values and nonempty destination codes.');Object.defineProperty(crosswalk,from,{value:to,enumerable:true});});mapping.rows[id].crosswalk=crosswalk;
            }
            samples[id]=row.querySelector('[data-mapping-sample]').value;
        });
        if(model.module==='admissions')Array.from(root.querySelectorAll('[data-mapping-constant]')).forEach(function(select){if(select.value){mapping.constants??={};mapping.constants[select.dataset.mappingConstant]=JSON.parse(select.value);}});
        return {mapping:mapping,samples:samples};
    }
    savedSnapshot=previousSnapshot=capture();updateUndo();
    function issueDestination(location) {
        if(!location)return null;
        if(location.constant){var control=constants().find(function(candidate){return candidate.dataset.mappingConstant===location.constant;});if(control)return {element:control,focus:control};}
        var row=rows.find(function(candidate){return candidate.dataset.mappingField===location.field;});
        if(!row) {
            for(var target of location.targets||[]) {
                row=rows.find(function(candidate){return candidate.querySelector('[data-mapping-target]').value===target;}) || rows.find(function(candidate){return model.suggestions?.rows[candidate.dataset.mappingField]?.target===target;});
                if(row)break;
            }
        }
        return row?{element:row,focus:row.querySelector(location.control==='sample'?'[data-mapping-sample]':'[data-mapping-target]')}:null;
    }
    function appendIssue(list,message,location) {
        var item=document.createElement('li'),destination=issueDestination(location);
        if(destination) {
            var link=document.createElement('a');link.href='#'+destination.element.id;link.textContent=message;
            link.addEventListener('click',function(event){
                event.preventDefault();destination.element.scrollIntoView?.({block:'start'});destination.focus?.focus({preventScroll:true});
            });item.appendChild(link);
        } else item.textContent=message;
        list.appendChild(item);
    }
    document.getElementById('suggest-field-mapping').addEventListener('click',function() {
        rows.forEach(function(row) {
            var suggestion=model.suggestions.rows[row.dataset.mappingField]; if(!suggestion) { return; }
            var binding=model.crmBindings?.[row.dataset.mappingField];
            row.querySelector('[data-mapping-crm]').value=binding ? binding.key : suggestion.crm; row.querySelector('[data-mapping-target]').value=suggestion.target; row.querySelector('[data-mapping-existing]').value=suggestion.existing; describe(row);
        });changed();
    });
    document.getElementById('example-mapping-values').addEventListener('click',function() {
        rows.forEach(function(row) {
            var field=model.fields[row.dataset.mappingField], target=row.querySelector('[data-mapping-target]').value, value='';
            if(target==='person.first_name') value='Example'; else if(target==='person.last_name') value='Student';
            else if(field.type==='email') value='applicant@example.test'; else if(field.type==='tel') value='9185550100';
            else if(field.type==='date') value=target==='person.birth_date'?'2008-01-15':'2027-01-15';
            else if(target==='person.sex') value='Female'; else if(target==='person.marital_status') value='Single';
            row.querySelector('[data-mapping-sample]').value=value;
        });state.textContent='Fictional samples filled. Enter choice codes to preview reference mappings.';
    });
    var buttons=['save-field-mapping','validate-field-mapping','preview-field-mapping'].map(function(id){return document.getElementById(id);});
    async function request(action) {
        if(busy) return false;
        technicalDetails.hidden=true;if(detailsDialog.open) detailsDialog.close();
        var notes=document.getElementById('mapping-notes'),notesHeading=document.getElementById('mapping-notes-heading'),issuesHeading=document.getElementById('mapping-issues-heading');
        notes.replaceChildren();document.getElementById('mapping-issues').replaceChildren();notesHeading.hidden=true;issuesHeading.hidden=true;
        document.getElementById('mapping-preview-help').hidden=action!=='preview-field-mapping';
        var current;try{current=collect();}catch(error){document.getElementById('mapping-results').hidden=false;document.getElementById('mapping-result-summary').textContent=error.message;return false;}var data=new FormData();data.set('action',action);data.set('csrf',root.dataset.csrf);data.set('revision',root.dataset.revision);data.set('mapping',JSON.stringify(current.mapping));
        if(action==='preview-field-mapping')data.set('samples',JSON.stringify(current.samples));
        var results=document.getElementById('mapping-results'),issues=document.getElementById('mapping-issues'),payload=document.getElementById('mapping-payload');
        busy=true;buttons.forEach(function(button){button.disabled=true;});results.hidden=false;issues.replaceChildren();payload.hidden=true;
        updateUndo();
        results.scrollIntoView?.({block:'start'});
        var summary=document.getElementById('mapping-result-summary');summary.textContent=action==='save-field-mapping'?'Saving mapping…':'Checking mapping…';
        var requestSnapshot=capture();
        try {
            var response=await fetch(root.dataset.url,{method:'POST',body:data,credentials:'same-origin'}),result;
            try{result=await response.json();}catch(_){throw new Error('The request could not finish. Your mapping edits are kept.');}
            if(!response.ok)throw new Error(result.error||'The mapping could not be processed.');
            if(result.saved){root.dataset.revision=String(result.revision);savedSnapshot=requestSnapshot;previousSnapshot=capture();dirty=previousSnapshot!==savedSnapshot;cleanLabel='Saved mapping · Version '+result.revision;updateState();}
            summary.textContent=(result.saved?'Mapping saved. ':'')+(result.valid?'No issues found. ':'Review the items under Needs attention. ')+result.crmFields+' CRM fields; '+result.mappedDestinations+' fields mapped to Colleague.';
            issuesHeading.hidden=(result.errors||[]).length===0;notesHeading.hidden=(result.warnings||[]).length===0;
            (result.errors||[]).forEach(function(message){appendIssue(issues,message,result.issueLocations?.[message]);});
            (result.warnings||[]).forEach(function(message){appendIssue(notes,message,result.issueLocations?.[message]);});
            if(action==='preview-field-mapping'){
                summary.textContent+=' Preview only; nothing was sent to Colleague.';
                if(!Object.values(current.samples).some(function(value){return value.trim()!=='';})) summary.textContent+=' No sample values entered. Use Fill fictional samples or enter values in the Fictional sample column, then preview again.';
                payload.textContent=JSON.stringify({notice:result.notice,crm:result.crm,colleagueDrafts:result.payloads,coverage:result.coverage},null,2);payload.hidden=false;
                technicalDetails.hidden=false;
            }
            return !!result.saved && !dirty;
        }catch(error){summary.textContent=error.message;return false;}
        finally{busy=false;buttons.forEach(function(button){button.disabled=false;});updateUndo();}
    }
    buttons.forEach(function(button){button.addEventListener('click',function(){request(button.id);});});
    var leaveDialog=document.getElementById('leave-mapping-dialog'),pendingDestination='';
    if(leaveDialog) {
        var leaveStatus=document.getElementById('leave-mapping-status');
        function leaveMapping() {
            if(!pendingDestination || busy) return;
            var destination=pendingDestination;pendingDestination='';dirty=false;leaveDialog.close();window.location.assign(destination);
        }
        window.addEventListener('click',function(event) {
            if(!dirty || event.defaultPrevented || event.button!==0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            var link=event.target.closest?.('a[href]');
            if(!link || link.hasAttribute('download') || (link.target && link.target!=='_self')) return;
            var destination=new URL(link.href,window.location.href),current=new URL(window.location.href);
            if(!['http:','https:'].includes(destination.protocol) || (destination.origin===current.origin && destination.pathname===current.pathname && destination.search===current.search)) return;
            event.preventDefault();pendingDestination=destination.href;leaveStatus.textContent='';
            if(!leaveDialog.open) leaveDialog.showModal();
        });
        document.getElementById('keep-editing-mapping').addEventListener('click',function(){pendingDestination='';leaveDialog.close();});
        leaveDialog.addEventListener('cancel',function(){pendingDestination='';});
        document.getElementById('discard-mapping-and-leave').addEventListener('click',function(){
            if(busy){leaveStatus.textContent='A mapping request is finishing. Please try again when it completes.';return;}
            leaveMapping();
        });
        document.getElementById('save-mapping-and-leave').addEventListener('click',async function(){
            this.disabled=true;leaveStatus.textContent='Saving mapping...';
            try {
                if(await request('save-field-mapping')) leaveMapping();
                else leaveStatus.textContent=document.getElementById('mapping-result-summary').textContent+' Keep editing or choose Leave without saving.';
            } finally {this.disabled=false;}
        });
    }
    window.addEventListener('beforeunload',function(event){if(dirty){event.preventDefault();event.returnValue='';}});
})();
