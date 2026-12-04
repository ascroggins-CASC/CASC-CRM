(function () {
    'use strict';
    const form = document.getElementById('theme-settings-form');
    if (!form) return;

    form.querySelectorAll('[data-icon-upload]').forEach(input => {
        const slot = input.dataset.iconUpload;
        const preview = form.querySelector('[data-icon-preview="' + slot + '"]');
        const remove = form.querySelector('[data-icon-remove="' + slot + '"]');
        const status = form.querySelector('[data-icon-status="' + slot + '"]');
        const data = form.querySelector('[data-icon-data="' + slot + '"]');
        const removal = form.querySelector('[data-icon-removal="' + slot + '"]');
        const original = preview.getAttribute('src');
        const hasOriginal = remove.dataset.hasIcon === 'true';
        let generation = 0;

        function render() {
            preview.src = removal.value === '1' ? 'static/favicon.svg' : (data.value || original);
            remove.disabled = !input.files.length && (removal.value === '1' || (!data.value && !hasOriginal));
        }

        input.addEventListener('change', async () => {
            const file = input.files[0], version = ++generation;
            data.value = '';
            input.setCustomValidity('');
            if (!file) { render(); return; }
            input.setCustomValidity('Please wait while the image is prepared.');
            status.textContent = 'Preparing image…';
            render();
            try {
                const fitted = await window.CrmImageUpload.prepare(file, slot === 'favicon' ? 256 : 1024);
                const encoded = await window.CrmImageUpload.dataUrl(fitted.blob);
                if (version !== generation) return;
                input.setCustomValidity('');
                data.value = encoded;
                removal.value = '0';
                render();
                status.textContent = (fitted.resized ? 'Resized to ' : 'Ready at ') + fitted.width + ' × ' + fitted.height + ' pixels. Save the theme to apply it.';
            } catch (error) {
                if (version !== generation) return;
                input.setCustomValidity(error.message || 'This image could not be prepared.');
                status.textContent = input.validationMessage;
            }
        });
        remove.addEventListener('click', () => {
            ++generation;
            input.value = '';
            input.setCustomValidity('');
            data.value = '';
            removal.value = '1';
            render();
            status.textContent = 'Icon removed. Save the theme to apply this change.';
        });
        form.addEventListener('reset', () => {
            ++generation;
            input.setCustomValidity('');
            preview.src = original;
            remove.disabled = !hasOriginal;
            status.textContent = 'Changes apply when you save the theme.';
        });
    });
})();
