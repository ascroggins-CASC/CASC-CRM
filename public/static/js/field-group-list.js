(function () {
    'use strict';
    var button=document.getElementById('create-field-group');
    var dialog=document.getElementById('create-field-group-dialog');
    if(!button||!dialog)return;
    var name=document.getElementById('new-field-group-name');
    function open(){dialog.showModal();name.focus();}
    button.addEventListener('click',open);
    document.getElementById('cancel-create-field-group').addEventListener('click',function(){dialog.close();});
    dialog.addEventListener('close',function(){button.focus();});
    if(dialog.dataset.open==='true')open();
})();
