(function () {
    'use strict';
    function updateChoiceHelp(select) {
        var help = document.getElementById(select.dataset.choiceHelp);
        if (!help) { return; }
        var description = select.selectedOptions[0]?.dataset.description || '';
        help.textContent = description;
        help.hidden = !description;
    }
    document.addEventListener('change', function (event) {
        if (event.target.matches('select[data-choice-help]')) { updateChoiceHelp(event.target); }
    });
    document.querySelectorAll('select[data-choice-help]').forEach(updateChoiceHelp);
    document.addEventListener('click', function (event) {
        document.querySelectorAll('details.info-help[open]').forEach(function (help) { if (!help.contains(event.target)) { help.open = false; } });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') { return; }
        var open = document.querySelector('details.info-help[open]');
        if (open) { event.preventDefault(); open.open = false; open.querySelector('summary').focus(); }
    });
})();
