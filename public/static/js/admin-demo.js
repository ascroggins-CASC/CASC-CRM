(function () {
    'use strict';
    document.querySelectorAll('[data-toggle]').forEach(function (button) {
        var panel = document.getElementById(button.dataset.toggle);
        button.addEventListener('click', function () {
            panel.hidden = !panel.hidden;
            button.setAttribute('aria-expanded', String(!panel.hidden));
            if (!panel.hidden) { panel.querySelector('input').focus(); }
        });
    });
    var previewStyle;
    function applyTheme() {
        var palette = document.querySelector('[data-palette-css]:checked');
        if (!palette) { return; }
        if (!previewStyle) { previewStyle = document.createElement('style'); document.head.appendChild(previewStyle); }
        previewStyle.textContent = palette.dataset.paletteCss;
        var campus = document.querySelector('[data-campus-name]');
        var name = document.querySelector('[data-site-name]').value.trim() || campus.dataset.defaultLabel;
        campus.textContent = name;
        document.title = 'Theme | ' + name;
    }
    document.querySelectorAll('[data-palette-css]').forEach(function (radio) { radio.addEventListener('change', applyTheme); });
    var nameInput = document.querySelector('[data-site-name]');
    if (nameInput) { nameInput.addEventListener('input', applyTheme); }
    var reset = document.querySelector('[data-reset-theme]');
    if (reset) { reset.addEventListener('click', function () { reset.closest('form').reset(); applyTheme(); }); }
    document.querySelectorAll('form[data-admin-preview]').forEach(function (form) {
        // Intercept submission locally: no configuration requests or network calls.
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (nameInput) { applyTheme(); }
            document.getElementById('demo-feedback').textContent = form.dataset.previewMessage;
        });
    });
})();
