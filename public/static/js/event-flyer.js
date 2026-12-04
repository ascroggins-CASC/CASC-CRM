(() => {
    const input = document.getElementById('event-flyer');
    const preview = document.getElementById('event-flyer-preview');
    const status = document.getElementById('event-flyer-status');
    const clear = document.getElementById('clear-event-flyer');
    const remove = input.form.elements.remove_flyer;
    const saved = preview.getAttribute('src');
    let generation = 0;
    let previewUrl;

    function paint(source) {
        preview.hidden = !source;
        if (source) preview.src = source;
        else preview.removeAttribute('src');
    }
    function restore() {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        paint(remove?.checked ? null : saved);
    }

    input.addEventListener('change', async () => {
        const version = ++generation;
        const file = input.files[0];
        clear.hidden = !file;
        restore();
        input.setCustomValidity('');
        status.textContent = '';
        if (!file) return;
        input.setCustomValidity('Please wait while the flyer is prepared.');
        status.textContent = 'Preparing flyer…';
        try {
            const {blob, resized} = await window.CrmImageUpload.prepare(file, 1024, true);
            if (version !== generation) return;
            if (resized) {
                const extension = blob.type === 'image/webp' ? '.webp' : '.png';
                const transfer = new DataTransfer();
                transfer.items.add(new File([blob], file.name.replace(/\.[^.]+$/, '') + extension, {type: blob.type}));
                input.files = transfer.files;
            }
            if (remove) remove.checked = false;
            previewUrl = URL.createObjectURL(input.files[0]);
            paint(previewUrl);
            input.setCustomValidity('');
            status.textContent = 'Flyer ready. Save the event to apply it.';
        } catch (error) {
            if (version !== generation) return;
            input.setCustomValidity(error.message || 'This flyer could not be prepared.');
            status.textContent = input.validationMessage;
        }
    });
    remove?.addEventListener('change', () => {
        if (remove.checked && input.files.length) clear.click();
        else if (!input.files.length) restore();
    });
    clear.addEventListener('click', () => {
        ++generation;
        input.value = '';
        input.setCustomValidity('');
        status.textContent = '';
        clear.hidden = true;
        restore();
        input.focus();
    });
    restore();
})();
