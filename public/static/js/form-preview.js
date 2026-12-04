(() => {
    const form = document.querySelector('form[data-readonly-preview]');
    if (!form) return;
    const confirmation = document.getElementById('portal-preview-confirmation');
    const submit = form.querySelector('[data-step-submit]');
    submit.disabled = false;
    submit.hidden = false;
    form.addEventListener('submit', event => {
        const handled = event.defaultPrevented;
        event.preventDefault();
        if (handled) return;
        if (confirmation) {
            form.hidden = true;
            confirmation.hidden = false;
            confirmation.querySelector('h2').focus();
            return;
        }
        document.getElementById('preview-result').textContent = 'Preview complete. Nothing was saved or submitted.';
    });
})();
