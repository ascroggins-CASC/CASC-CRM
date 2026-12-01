(function () {
    'use strict';
    function create(settings) {
        var dialog=document.getElementById('customize-choices-dialog');
        if(!dialog)return null;
        var title=document.getElementById('customize-choices-title');
        var search=document.getElementById('customize-choices-search');
        var rows=document.getElementById('customize-choices-rows');
        var status=document.getElementById('customize-choices-status');
        var error=document.getElementById('customize-choices-error');
        var previous=document.getElementById('customize-choices-previous');
        var next=document.getElementById('customize-choices-next');
        var paging=document.getElementById('customize-choices-page');
        var apply=document.getElementById('apply-customize-choices');
        var excluded=new Set(), context=null, page=1, pages=1, total=0, hiddenCount=0, sequence=0, busy=false, available=false;
        function update() {
            status.textContent=(total-hiddenCount)+' of '+total+' choices included for this question.';
            previous.disabled=busy||page<=1;next.disabled=busy||page>=pages;
            apply.disabled=busy||!available||total-hiddenCount<1;
        }
        function close() {sequence++;context=null;dialog.close();settings.returnFocus();}
        function render(items) {
            rows.replaceChildren();
            items.forEach(function(item){
                var label=document.createElement('label');label.className='customize-choice-row';
                var checkbox=document.createElement('input');checkbox.type='checkbox';checkbox.checked=!excluded.has(item.code);
                checkbox.addEventListener('change',function(){
                    if(checkbox.checked){if(excluded.delete(item.code))hiddenCount--;}
                    else if(!excluded.has(item.code)){excluded.add(item.code);hiddenCount++;}
                    update();error.textContent=total-hiddenCount<1?'Keep at least one choice selected.':'';
                });
                var text=document.createElement('span');
                var name=document.createElement('strong');name.textContent=item.label;
                var code=document.createElement('small');code.className='muted';code.textContent=item.code;
                text.append(name,code);label.append(checkbox,text);rows.appendChild(label);
            });
            if(!items.length){var empty=document.createElement('p');empty.className='muted small';empty.textContent='No available choices match your search.';rows.appendChild(empty);}
        }
        async function load(number) {
            var current=++sequence;busy=true;available=false;error.textContent='';update();rows.replaceChildren();paging.textContent='Loading choices...';
            var data=new FormData();data.set('action','editor-choice-page');data.set('csrf',settings.csrf);
            data.set('list_id',context.list.id);data.set('revision',String(context.list.revision));data.set('query',search.value);data.set('page',String(number));data.set('excluded_choices',JSON.stringify(Array.from(excluded)));
            try {
                var response=await fetch(settings.url,{method:'POST',body:data,credentials:'same-origin'}),result;
                try{result=await response.json();}catch(_){throw new Error('Choices could not be loaded. Close this window and try again.');}
                if(current!==sequence||!context)return;
                if(!response.ok)throw new Error(result.error||'Choices could not be loaded.');
                if(!Array.isArray(result.items)||result.revision!==context.list.revision)throw new Error('The list changed. Reload the form editor before customizing its choices.');
                page=result.page;pages=result.pages;total=result.total;hiddenCount=result.hiddenCount;available=true;
                render(result.items);paging.textContent='Page '+page+' of '+pages+' · '+result.matches+' matching choices';
            }catch(problem){if(current===sequence){error.textContent=problem.message;paging.textContent='Choices unavailable';}}
            finally{if(current===sequence){busy=false;update();}}
        }
        document.getElementById('customize-choices-search-form').addEventListener('submit',function(event){event.preventDefault();load(1);});
        previous.addEventListener('click',function(){if(!busy)load(page-1);});
        next.addEventListener('click',function(){if(!busy)load(page+1);});
        document.getElementById('customize-choices-all').addEventListener('click',function(){
            if(busy||!available)return;excluded.clear();hiddenCount=0;
            rows.querySelectorAll('input').forEach(function(input){input.checked=true;});error.textContent='';update();
        });
        document.getElementById('cancel-customize-choices').addEventListener('click',close);
        document.getElementById('close-customize-choices').addEventListener('click',close);
        dialog.addEventListener('cancel',function(event){event.preventDefault();close();});
        apply.addEventListener('click',function(){
            if(busy||!available||total-hiddenCount<1||!context)return;
            var problem=settings.apply(context.fieldId,context.list.id,Array.from(excluded).sort());
            if(problem){error.textContent=problem;return;}close();
        });
        return {open:function(field,list){
            context={fieldId:field.id,list:list};excluded=new Set(field.excludedChoices||[]);page=1;pages=1;total=list.activeCount??list.items.length;hiddenCount=0;search.value='';
            title.textContent='Customize choices · '+field.label;dialog.showModal();search.focus();load(1);
        }};
    }
    window.CrmChoiceCustomizer={create:create};
})();
