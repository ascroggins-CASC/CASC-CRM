// In-memory interactions only. No student data is submitted or persisted.
(function () {
    'use strict';
    var feedback = document.getElementById('demo-feedback');
    function announce(message) { feedback.textContent = message; }

    var search = document.querySelector('[data-record-search]');
    var filter = document.querySelector('[data-record-filter]');
    var records = Array.from(document.querySelectorAll('[data-record]'));
    if (search && records.length) {
        function applyFilters() {
            var query = search.value.trim().toLocaleLowerCase();
            var visible = 0;
            records.forEach(function (record) {
                var matches = record.textContent.toLocaleLowerCase().includes(query) && (!filter || !filter.value || record.dataset.status === filter.value);
                record.hidden = !matches;
                if (matches) { visible++; }
            });
            document.querySelector('[data-result-count]').textContent = visible + ' of ' + records.length + ' shown';
            document.querySelector('[data-filter-empty]').hidden = visible !== 0;
        }
        search.addEventListener('input', applyFilters);
        if (filter) { filter.addEventListener('change', applyFilters); }
        applyFilters();
    }

    var tasks = Array.from(document.querySelectorAll('[data-complete-task]'));
    tasks.forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            var row = checkbox.closest('[data-task]');
            row.classList.toggle('is-complete', checkbox.checked);
            var remaining = tasks.filter(function (task) { return !task.checked; });
            document.querySelectorAll('[data-open-tasks]').forEach(function (counter) { counter.textContent = remaining.length; });
            var overdue = remaining.filter(function (task) { return task.closest('[data-task]').dataset.due === 'Overdue'; }).length;
            var today = remaining.filter(function (task) { return task.closest('[data-task]').dataset.due === 'Today'; }).length;
            document.querySelector('[data-task-summary]').textContent = overdue + ' overdue · ' + today + ' due today';
            announce((checkbox.checked ? 'Completed: ' : 'Reopened: ') + row.querySelector('.task-title').textContent + '. Demo only.');
        });
    });

    var checkins = Array.from(document.querySelectorAll('[data-checkin]'));
    checkins.forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            var status = checkbox.closest('tr').querySelector('[data-attendance]');
            status.textContent = checkbox.checked ? 'Checked in' : 'Registered';
            status.className = 'status status-' + (checkbox.checked ? 'success' : 'accent');
            var total = checkins.filter(function (item) { return item.checked; }).length;
            document.querySelector('[data-checkin-count]').textContent = total + ' of ' + checkins.length;
            announce(total + ' of ' + checkins.length + ' students checked in. Demo only.');
        });
    });
})();
