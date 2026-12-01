(function () {
    'use strict';
    var root = document.documentElement;
    var themeButton = document.querySelector('[data-theme-toggle]');
    var menuButton = document.querySelector('[data-nav-toggle]');
    var sidebar = document.getElementById('sidebar');
    var mobile = window.matchMedia('(max-width: 860px)');

    function updateThemeLabel() {
        var label = root.dataset.theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode';
        themeButton.setAttribute('aria-label', label);
        themeButton.title = label;
    }
    updateThemeLabel();
    themeButton.addEventListener('click', function () {
        root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem('theme', root.dataset.theme); } catch (error) { /* Optional storage. */ }
        updateThemeLabel();
    });

    function setNavigation(open, restoreFocus) {
        document.body.classList.toggle('nav-open', open);
        menuButton.setAttribute('aria-expanded', String(open));
        menuButton.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
        sidebar.inert = mobile.matches && !open;
        if (open) { sidebar.querySelector('a').focus(); }
        if (restoreFocus) { menuButton.focus(); }
    }
    setNavigation(false, false);
    menuButton.addEventListener('click', function () {
        setNavigation(!document.body.classList.contains('nav-open'), false);
    });
    document.querySelector('[data-nav-close]').addEventListener('click', function () { setNavigation(false, true); });
    document.addEventListener('keydown', function (event) {
        if (!document.body.classList.contains('nav-open')) { return; }
        if (event.key === 'Escape') { setNavigation(false, true); }
        if (event.key === 'Tab') {
            var links = Array.from(sidebar.querySelectorAll('a[href], summary, button:not([disabled]), input:not([type="hidden"]), select')).filter(function(item){return item.getClientRects().length>0;});
            if(!links.length)return;
            var first = links[0], last = links[links.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    mobile.addEventListener('change', function () { setNavigation(false, false); });
})();
