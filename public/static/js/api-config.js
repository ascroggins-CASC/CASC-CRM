(function () {
    'use strict';
    var form = document.querySelector('[data-api-check]');
    if (!form) { return; }
    var submitting = false;
    form.addEventListener('submit', function (event) {
        if (submitting) { event.preventDefault(); return; }
        var button = event.submitter;
        if (!button) { return; }
        submitting = true;
        var action = document.createElement('input');
        action.type = 'hidden'; action.name = 'action'; action.value = button.value;
        form.appendChild(action);
        form.querySelectorAll('button').forEach(function (control) { control.disabled = true; });
        document.getElementById('api-check-status').textContent = button.value === 'test-api' ? 'Testing connection…' : 'Fetching reference data…';
    });
})();
