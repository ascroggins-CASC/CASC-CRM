(function () {
    'use strict';
    document.querySelectorAll('[data-nav-group]').forEach(function(group){
        var key='crm.navigation.'+group.dataset.navGroup;
        try {var saved=sessionStorage.getItem(key);if(group.dataset.active!=='true' && saved!==null)group.open=saved==='open';}catch(_){/* Native disclosure works without storage. */}
        group.addEventListener('toggle',function(){try{sessionStorage.setItem(key,group.open?'open':'closed');}catch(_){}});
    });
})();
