(() => {
    const form = document.querySelector('form[data-readonly-preview]');
    if (!form) return;
    form.addEventListener('submit', event => {
        const handled = event.defaultPrevented;
        event.preventDefault();
        if (handled) return;
        document.getElementById('preview-result').textContent = 'Preview complete. Nothing was saved or submitted.';
    });
})();
