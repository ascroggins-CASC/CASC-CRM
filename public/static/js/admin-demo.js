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
    const themeForm = document.getElementById('theme-settings-form');
    const nameInput = themeForm?.querySelector('[data-site-name]');
    function applyName() {
        const campus = document.querySelector('[data-campus-name]');
        const name = nameInput.value.trim() || campus.dataset.defaultLabel;
        campus.textContent = name;
        document.title = 'Theme | ' + name;
    }
    if (themeForm) {
        const savedStyle = document.getElementById('saved-site-theme');
        const previewStyle = document.createElement('style');
        savedStyle.after(previewStyle);
        const custom = themeForm.querySelector('.theme-custom-palette');

        const pickers = Array.from(custom.querySelectorAll('input[type="color"]'));
        const feedback = custom.querySelector('[data-custom-palette-feedback]');
        let request, timer;
        function previewCustom() {
            clearTimeout(timer);
            request?.abort();
            feedback.textContent = '';
            if (themeForm.elements.palette.value !== 'custom') return;
            timer = setTimeout(async () => {
                request = new AbortController();
                const {signal} = request;
                const body = new URLSearchParams({action: 'preview-theme-palette', csrf: themeForm.elements.csrf.value});
                pickers.forEach(input => body.set(input.name, input.value));
                try {
                    const response = await fetch(location.href, {method: 'POST', body, signal});
                    if (!response.ok) throw new Error('Preview unavailable');
                    const result = await response.json();
                    if (signal.aborted) return;
                    feedback.textContent = result.problems[0] || '';
                    if (result.css) previewStyle.textContent = result.css;
                } catch (error) {
                    if (!signal.aborted) feedback.textContent = 'The palette preview is unavailable. You can still save your changes.';
                }
            }, 180);
        }
        function applyPalette() {
            const palette = themeForm.querySelector('[data-palette-css]:checked');
            previewStyle.textContent = palette.dataset.paletteCss;
            previewCustom();
        }
        themeForm.querySelectorAll('[data-palette-css]').forEach(radio => radio.addEventListener('change', applyPalette));
        pickers.forEach(input => input.addEventListener('input', previewCustom));
        nameInput.addEventListener('input', applyName);
        themeForm.querySelector('[data-reset-theme]').addEventListener('click', () => {
            themeForm.reset();
            themeForm.elements.palette.value = custom.dataset.savedPalette;
            pickers.forEach(input => { input.value = input.dataset.savedColor; });
            applyPalette();
            applyName();
        });
        if (themeForm.elements.palette.value === 'custom') previewCustom();
    }
    document.querySelectorAll('form[data-admin-preview]').forEach(function (form) {
        // Intercept submission locally: no configuration requests or network calls.
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (nameInput) { applyName(); }
            document.getElementById('demo-feedback').textContent = form.dataset.previewMessage;
        });
    });
})();
