(function () {
    'use strict';
    var warning = document.getElementById('session-warning');
    if (!warning) { return; }

    var message = warning.querySelector('[data-session-message]');
    var announcement = document.getElementById('session-warning-announcement');
    var extend = warning.querySelector('[data-session-extend]');
    var signIn = warning.querySelector('[data-session-sign-in]');
    var url = warning.dataset.statusUrl;
    var deadline = Date.now() + Number(warning.dataset.remaining) * 1000;
    var notice = Number(warning.dataset.warning) * 1000;
    var extendable = warning.dataset.extendable === 'true';
    var timer, checking;

    function announce(text) {
        if (message.textContent !== text) { message.textContent = text; }
        if (announcement.textContent !== text) { announcement.textContent = text; }
    }

    function render() {
        clearTimeout(timer);
        var remaining = deadline - Date.now();
        var expired = remaining <= 0;
        warning.hidden = remaining > notice;
        extend.hidden = expired || !extendable || !url;
        signIn.hidden = !expired;
        var text = expired ? 'Your session ended. Sign in again in a new tab to keep this page open.'
            : 'Your session is about to end. Save your work now.';
        if (!warning.hidden) { announce(text); }
        else { announcement.textContent = ''; }
        if (expired) { return; }
        var nextCheck = warning.hidden ? remaining - notice : Math.min(remaining, 30000);
        timer = setTimeout(function () { sync(false); }, nextCheck);
    }

    async function sync(renew) {
        if (!url) { render(); return; }
        if (checking) { if (!renew) { return; } await checking; }
        if (renew && Date.now() >= deadline) { render(); return; }
        extend.disabled = renew;
        var renewed = false;
        checking = (async function () {
            try {
                var options = {credentials:'same-origin', cache:'no-store', redirect:'error'};
                if (typeof AbortSignal !== 'undefined' && AbortSignal.timeout) { options.signal = AbortSignal.timeout(5000); }
                if (renew) { options.method = 'POST'; options.body = new URLSearchParams({csrf:warning.dataset.csrf}); }
                var response = await fetch(url, options);
                if (response.status === 401) { deadline = Date.now(); return; }
                if (!response.ok) { return; }
                var result = await response.json();
                deadline = Date.now() + result.remaining * 1000;
                notice = result.warning * 1000;
                extendable = result.extendable;
                renewed = renew;
            } catch (_) {
                // The current server-provided deadline still applies while offline.
            }
        })();
        await checking;
        checking = null;
        extend.disabled = false;
        render();
        if (renew && !renewed && Date.now() < deadline) {
            announce('The session could not be extended. Save your work now.');
        }
    }

    extend.addEventListener('click', function () { sync(true); });
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { sync(false); }
    });
    render();
})();
