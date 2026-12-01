(() => {
    const trigger = document.querySelector('[data-application-chooser], [data-inquiry-chooser]');
    const dialog = trigger ? document.getElementById(trigger.getAttribute('aria-controls')) : null;
    if (!trigger || !dialog || typeof dialog.showModal !== 'function') return;
    trigger.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); dialog.showModal();
    });
    dialog.querySelector('[data-chooser-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => trigger.focus());
})();
