(() => {
    const trigger = document.querySelector('[data-profile-open]');
    const dialog = document.querySelector('#profile-dialog');
    if (!trigger || !dialog || typeof dialog.showModal !== 'function') return;
    trigger.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        dialog.showModal();
    });
    dialog.querySelector('[data-profile-close]').addEventListener('click', () => dialog.close());
})();
