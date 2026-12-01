document.querySelectorAll('[data-delete-form-name]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm('Delete "' + form.dataset.deleteFormName + '"? This cannot be undone.')) event.preventDefault();
    });
});
