(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    async function request(data) {
        const response = await fetch(location.href, {method:'POST',body:data,credentials:'same-origin'});
        let result; try { result = await response.json(); } catch { throw new Error('The server did not return a workflow result. Reload and try again.'); }
        if(!response.ok || result.errors) throw new Error((result.errors || ['The request could not be completed.']).join('\n'));
        return result;
    }
    const create = $('workflow-create');
    if(create) {
        document.querySelector('[data-workflow-create]').onclick = () => create.showModal();
        create.querySelector('[data-dialog-close]').onclick = () => create.close();
        create.querySelector('form').onsubmit = async event => {
            event.preventDefault();const button=event.submitter;button.disabled=true;
            try { location.assign((await request(new FormData(event.target))).url); }
            catch(error){create.querySelector('[data-create-error]').textContent=error.message;button.disabled=false;}
        };
    }
    document.querySelectorAll('[data-workflow-status-form]').forEach(form=>form.onsubmit=async event=>{
        event.preventDefault();try{await request(new FormData(form));location.reload();}catch(error){form.querySelector('[role=alert]').textContent=error.message;}
    });
    if(!$('workflow-data')) return;
    const config=JSON.parse($('workflow-data').textContent), fields=Object.entries(config.fields), targets=Object.entries(config.targets);
    let definition=structuredClone(config.definition), baseline=JSON.stringify(definition), history=[], busy=false;
    const node=(tag,text,className)=>{const element=document.createElement(tag);if(text!==undefined)element.textContent=text;if(className)element.className=className;return element;};
    function checkpoint(){history.push(JSON.stringify(definition));if(history.length>50)history.shift();$('workflow-undo').disabled=false;}
    function change(fn,redraw=false){checkpoint();fn();if(redraw)render();state();}
    function input(value,update,multiline=false){const element=node(multiline?'textarea':'input');element.value=value??'';element.maxLength=multiline?4000:4000;element.onchange=()=>change(()=>update(element.value));return element;}
    function select(options,value,update){const element=node('select');for(const [key,label] of options){const option=node('option',label);option.value=key;element.append(option);}element.value=value??'';element.onchange=()=>change(()=>update(element.value),true);return element;}
    function label(text,control){const element=node('label',text);control.setAttribute('aria-label',text);element.append(control);return element;}
    function button(text,fn){const element=node('button',text,'btn');element.type='button';element.onclick=fn;return element;}
    function destinationPicker(action){
        const search=node('input'), destination=node('select'), status=node('div',undefined,'muted small');
        search.type='search';
        search.autocomplete='off';
        status.setAttribute('role','status');
        function renderOptions(){
            const terms=search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
            const matches=targets.filter(([id,item])=>{
                const searchable=[item.label,id,item.resource,(item.path||[]).join('.')].join(' ').toLowerCase();
                return terms.every(term=>searchable.includes(term));
            });
            const visible=new Set(matches.map(([id])=>id));
            visible.add(action.target);
            const placeholder=node('option','Choose a mapped destination');
            placeholder.value='';
            destination.replaceChildren(placeholder);
            for(const [id,item] of targets){
                if(!visible.has(id))continue;
                const option=node('option',item.label||id);
                option.value=id;
                destination.append(option);
            }
            destination.value=action.target;
            status.textContent=!targets.length?'Map a field on the Admissions form to make it available here.':
                !matches.length?'No matching destinations.':'';
        }
        search.oninput=renderOptions;
        destination.onchange=()=>{change(()=>action.target=destination.value);renderOptions();};
        renderOptions();
        const picker=node('div',undefined,'workflow-grid');
        picker.append(label('Search destinations',search),label('ERP mapping destination',destination),status);
        return picker;
    }
    const fieldOptions=()=>fields.map(([id,field])=>[id,field.label]);
    function choices(field){if(field.type==='checkbox')return [['1','Checked / Yes'],['0','Unchecked / No']];return (field.options||[]).map(code=>[code,(field.optionDetails?.[code]?.label||code)+' ('+code+')']);}
    function condition(){return {field:fields[0]?.[0]||'',operator:'filled',value:''};}
    function groupView(group,depth=0){
        const wrap=node('div',undefined,'workflow-group');
        wrap.append(label('Match',select([['all','All conditions (AND)'],['any','Any condition (OR)']],group.mode,value=>group.mode=value)));
        group.items.forEach((item,index)=>{
            if(item.mode){const nested=groupView(item,depth+1);nested.append(button('Remove group',()=>change(()=>group.items.splice(index,1),true)));wrap.append(nested);return;}
            const row=node('div',undefined,'workflow-condition'),field=config.fields[item.field]||{},opEntries=Object.entries(config.operators).filter(([key])=>{
                if(['select','radio','checkbox'].includes(field.type))return ['eq','neq','in','not_in','filled','empty'].includes(key);
                return ['number','date'].includes(field.type)||!['gt','gte','lt','lte'].includes(key);
            });
            row.append(label('Question',select(fieldOptions(),item.field,value=>{item.field=value;item.operator='filled';item.value='';})),label('Comparison',select(opEntries,item.operator,value=>{item.operator=value;item.value='';})));
            if(!['empty','filled'].includes(item.operator)){
                const codes=choices(field);let value;
                if(codes.length&&['eq','neq'].includes(item.operator)){value=select([['','Choose an answer'],...codes],item.value,newValue=>item.value=newValue);}
                else if(codes.length&&['in','not_in'].includes(item.operator)){
                    value=node('select');value.multiple=true;value.size=Math.min(6,codes.length);const selected=item.value.split(',').map(code=>code.trim());
                    for(const [code,title]of codes){const option=node('option',title);option.value=code;option.selected=selected.includes(code);value.append(option);}
                    value.onchange=()=>change(()=>item.value=Array.from(value.selectedOptions,option=>option.value).join(','));
                }
                else{value=input(item.value,newValue=>item.value=newValue);if(field.type==='date')value.type='date';if(['in','not_in'].includes(item.operator))value.placeholder='Answer codes, separated by commas';}
                row.append(label('Answer',value));
            }else row.append(node('span'));
            row.append(button('Remove',()=>change(()=>group.items.splice(index,1),true)));wrap.append(row);
        });
        const controls=node('div',undefined,'workflow-actions');controls.append(button('+ Condition',()=>change(()=>group.items.push(condition()),true)));
        if(depth<3)controls.append(button('+ Condition group',()=>change(()=>group.items.push({mode:'all',items:[condition()]}),true)));
        wrap.append(controls);return wrap;
    }
    function actionsView(actions){
        const wrap=node('div');
        actions.forEach((action,index)=>{
            const card=node('div',undefined,'workflow-action'),head=node('div',undefined,'workflow-actions');
            head.append(node('strong',{'set_colleague':'ERP mapping','require_item':'Require supplemental item','email':'Create email draft'}[action.type]),button('Remove action',()=>change(()=>actions.splice(index,1),true)));card.append(head);
            if(action.type==='set_colleague'){
                card.append(destinationPicker(action));
                card.append(label('Use',select([['constant','A fixed value'],['answer','An answer to another question']],action.source,value=>{action.source=value;action.value='';})));
                card.append(label(action.source==='answer'?'Source question':'Export value / choice code',action.source==='answer'?select([['','Choose a question'],...fieldOptions()],action.value,value=>action.value=value):input(action.value,value=>action.value=value)));
                card.append(node('p','Use the saved choice code for list destinations. Existing mapping checks still apply. Applicant identity fields are protected.','muted small'));
            }else if(action.type==='require_item'){
                card.append(label('Item name',input(action.title,value=>action.title=value)),label('Instructions',input(action.instructions,value=>action.instructions=value,true)));
            }else{
                card.append(label('Recipient',select([['applicant','Applicant email'],['staff','Staff email address']],action.recipient,value=>action.recipient=value)));
                if(action.recipient==='staff')card.append(label('Staff email',input(action.address,value=>action.address=value)));
                card.append(label('Subject',input(action.subject,value=>action.subject=value)),label('Message',input(action.body,value=>action.body=value,true)));
                const help=node('details'),summary=node('summary','Insert answer placeholders');help.append(summary,node('p','Copy a placeholder into the subject or message. Values are inserted as plain text.','muted small'));
                fields.forEach(([id,field])=>help.append(node('div',field.label+': {{'+id+'}}','small')));card.append(help,node('p','Draft only. This action does not send email.','muted small'));
            }
            wrap.append(card);
        });
        const add=node('div',undefined,'workflow-action-add');
        for(const [type,title] of [['set_colleague','+ ERP mapping'],['require_item','+ Supplemental item'],['email','+ Email draft']]){
            add.append(button(title,()=>change(()=>actions.push(type==='set_colleague'?{type,target:'',source:'constant',value:''}:type==='require_item'?{type,title:'',instructions:''}:{type,recipient:'applicant',address:'',subject:'',body:''}),true)));
        }wrap.append(add);return wrap;
    }
    function state(){
        $('workflow-undo').disabled=!history.length||busy;
        $('workflow-state').textContent=' · '+(config.enabled?'Enabled · version '+config.published:config.published?'Paused':'Draft')+(JSON.stringify(definition)!==baseline?' · Unsaved changes':'');
    }
    function render(){
        $('workflow-name').value=definition.name;
        document.querySelectorAll('[data-workflow-event]').forEach(control=>control.checked=definition.events.includes(control.dataset.workflowEvent));
        $('workflow-branches').replaceChildren();
        definition.branches.forEach((branch,index)=>{
            const card=node('section',undefined,'card workflow-panel'),head=node('div',undefined,'workflow-branch-head');
            head.append(node('strong',index===0?'IF':'ELSE IF'),label('Branch name',input(branch.name,value=>branch.name=value)));
            const up=button('↑',()=>change(()=>{[definition.branches[index-1],definition.branches[index]]=[definition.branches[index],definition.branches[index-1]];},true));up.disabled=index===0;up.setAttribute('aria-label','Move branch up');head.append(up);
            const down=button('↓',()=>change(()=>{[definition.branches[index+1],definition.branches[index]]=[definition.branches[index],definition.branches[index+1]];},true));down.disabled=index===definition.branches.length-1;down.setAttribute('aria-label','Move branch down');head.append(down,button('Remove branch',()=>change(()=>definition.branches.splice(index,1),true)));
            card.append(head,groupView(branch.when),node('h2','Then'),actionsView(branch.actions));$('workflow-branches').append(card);
        });
        $('workflow-otherwise').replaceChildren(actionsView(definition.otherwise));state();
    }
    $('workflow-name').onchange=event=>change(()=>definition.name=event.target.value);
    document.querySelectorAll('[data-workflow-event]').forEach(control=>control.onchange=()=>change(()=>{definition.events=Array.from(document.querySelectorAll('[data-workflow-event]:checked'),item=>item.dataset.workflowEvent);}));
    $('workflow-add-branch').onclick=()=>change(()=>definition.branches.push({name:'New condition',when:{mode:'all',items:[condition()]},actions:[]}),true);
    $('workflow-undo').onclick=()=>{if(history.length){definition=JSON.parse(history.pop());render();}};
    function testFields(){
        fields.forEach(([id,field])=>{
            let control;const codes=choices(field);
            if(codes.length){control=node('select');for(const [code,title] of [['','No answer'],...codes]){const option=node('option',title);option.value=code;control.append(option);}}
            else{control=node('input');if(field.type==='date')control.type='date';control.maxLength=4000;}
            control.dataset.testField=id;$('workflow-test-fields').append(label(field.label,control));
        });
    }
    $('workflow-test-record').onchange=()=>{$('workflow-test-answers').hidden=!!$('workflow-test-record').value;};
    async function execute(action,extras={}){
        if(busy)return;busy=true;document.querySelectorAll('#workflow-editor button').forEach(control=>control.disabled=true);
        const data=new FormData();data.set('csrf',config.csrf);data.set('revision',config.revision);data.set('form_revision',config.formRevision);data.set('action',action);data.set('definition',JSON.stringify(definition));for(const [key,value]of Object.entries(extras))data.set(key,value);
        $('workflow-feedback').textContent='Working…';
        try{
            const result=await request(data);
            if(result.reload){location.reload();return;}
            if(result.test){
                const out=result.test,results=$('workflow-test-results');results.replaceChildren(node('h3','Matched branch: '+(out.matchedBranch||'Event not selected')));
                for(const branch of out.trace){results.append(node('div',branch.branch+': '+(branch.matched?'Matched':'Did not match'),'workflow-test-item'));for(const check of branch.conditions)results.append(node('div',check.question+' '+check.operator+': '+(check.visible?(check.matched?'Yes':'No'):'Question hidden'),'small'));}
                for(const [target,value]of Object.entries(out.colleagueValues))results.append(node('div','ERP mapping · '+(config.targets[target]?.label||target)+' → '+value,'workflow-test-item'));
                for(const item of Object.values(out.requirements))results.append(node('div','Required · '+item.title+'\n'+item.instructions,'workflow-test-item'));
                for(const item of Object.values(out.emails))results.append(node('div','Email draft · '+item.to+'\n'+item.subject+'\n'+item.body,'workflow-test-item'));
                if(!Object.keys(out.colleagueValues).length&&!Object.keys(out.requirements).length&&!Object.keys(out.emails).length)results.append(node('p','No actions for this event and these answers.'));
                $('workflow-feedback').textContent='Test complete. Nothing was saved or sent.';results.scrollIntoView({behavior:'smooth',block:'center'});
            }else{
                config.revision=result.revision;config.published=result.published;config.enabled=result.enabled;baseline=JSON.stringify(definition);
                $('workflow-feedback').textContent=action==='publish-workflow'?'Published and enabled. Future evaluations use this version.':'Draft saved. The published version is unchanged.';
                if(action==='publish-workflow'){
                    const option=node('option','Version '+result.published+' · just published');option.value=result.published;$('workflow-version').prepend(option);$('workflow-version').value=String(result.published);
                }
            }
        }catch(error){$('workflow-feedback').textContent=error.message;$('workflow-feedback').scrollIntoView({behavior:'smooth',block:'center'});}
        finally{busy=false;document.querySelectorAll('#workflow-editor button').forEach(control=>control.disabled=false);render();$('workflow-enable').disabled=!config.published;$('workflow-pause').disabled=!config.enabled;}
    }
    $('workflow-save').onclick=()=>execute('save-workflow');$('workflow-publish').onclick=()=>execute('publish-workflow');
    $('workflow-test').onclick=()=>{const answers={};document.querySelectorAll('[data-test-field]').forEach(control=>answers[control.dataset.testField]=control.value);execute('test-workflow',{event:$('workflow-test-event').value,record_id:$('workflow-test-record').value,answers:JSON.stringify(answers)});};
    $('workflow-enable').onclick=()=>execute('workflow-status',{enabled:'1',version:$('workflow-version').value});
    $('workflow-pause').onclick=()=>execute('workflow-status',{enabled:'0',version:$('workflow-version').value});
    window.addEventListener('beforeunload',event=>{if(JSON.stringify(definition)!==baseline){event.preventDefault();event.returnValue='';}});
    testFields();render();
})();
