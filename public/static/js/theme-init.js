// Apply the preferred theme before the styles load.
(function () {
    'use strict';
    var theme;
    try { theme = localStorage.getItem('theme'); } catch (error) { /* Optional storage. */ }
    if (theme !== 'light' && theme !== 'dark') {
        theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    document.documentElement.dataset.theme = theme;
})();
