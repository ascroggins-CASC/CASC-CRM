(function(){
    'use strict';
    var nav=document.querySelector('[data-recruitment-tabs]');if(!nav)return;
    var tabs=Array.from(nav.querySelectorAll('[data-recruitment-tab]')),panels=Array.from(document.querySelectorAll('[data-recruitment-panel]'));
    function select(key){
        if(!tabs.some(function(tab){return tab.dataset.recruitmentTab===key;}))key='inquiries';
        tabs.forEach(function(tab){var active=tab.dataset.recruitmentTab===key;tab.classList.toggle('is-active',active);tab.setAttribute('aria-selected',String(active));tab.tabIndex=active?0:-1;});
        panels.forEach(function(panel){panel.hidden=panel.dataset.recruitmentPanel!==key;});
    }
    nav.setAttribute('role','tablist');
    tabs.forEach(function(tab,index){
        var key=tab.dataset.recruitmentTab;tab.id='recruitment-tab-'+key;tab.setAttribute('role','tab');tab.setAttribute('aria-controls','recruitment-'+key);
        tab.addEventListener('click',function(event){event.preventDefault();select(key);});
        tab.addEventListener('keydown',function(event){var next=event.key==='ArrowRight'?(index+1)%tabs.length:event.key==='ArrowLeft'?(index+tabs.length-1)%tabs.length:event.key==='Home'?0:event.key==='End'?tabs.length-1:null;if(next!==null){event.preventDefault();select(tabs[next].dataset.recruitmentTab);tabs[next].focus();}});
    });
    panels.forEach(function(panel){panel.setAttribute('role','tabpanel');panel.setAttribute('aria-labelledby','recruitment-tab-'+panel.dataset.recruitmentPanel);});
    document.querySelectorAll('[data-recruitment-switch]').forEach(function(link){link.addEventListener('click',function(event){event.preventDefault();select(link.dataset.recruitmentSwitch);});});
    select(window.location.hash==='#recruitment-events'?'events':'inquiries');
})();
