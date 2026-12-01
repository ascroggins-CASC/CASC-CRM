(function () {
    'use strict';
    var group = document.querySelector('[data-user-roles]');
    if (!group) { return; }
    var inputs = Array.from(group.querySelectorAll('input[name="roles[]"]'));
    function selected(role) { return inputs.some(function (input) { return input.value === role && input.checked; }); }
    function update() {
        var administrator = selected('admin');
        inputs.forEach(function (input) {
            var included = input.value !== 'admin' && (administrator || selected(input.value + '_admin'));
            input.disabled = included;
            if (included) { input.checked = false; }
            var label = input.closest('label');
            label.classList.toggle('is-included', included);
            label.querySelector('[data-included-role]').hidden = !included;
        });
    }
    inputs.forEach(function (input) { input.addEventListener('change', update); });
    update();
}());
