const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const inputs = ['admin','admissions_admin','admissions','recruitment_admin','recruitment','scholarships_admin','scholarships'].map(value => {
    const note = {hidden:true};
    const label = {included:false, classList:{toggle(name, enabled) { label.included = enabled; }}, querySelector() { return note; }};
    return {value,checked:false,disabled:false,note,label,listeners:{},closest() {return label;},addEventListener(event, callback) {this.listeners[event] = callback;}};
});
function role(value) {return inputs.find(input => input.value === value);}
const group = {querySelectorAll() {return inputs;}};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../public/static/js/user-roles.js'),'utf8'), {document:{querySelector() {return group;}}});
function change(value, checked) {role(value).checked = checked; role(value).listeners.change();}
change('admissions', true);
change('scholarships', true);
change('admissions_admin', true);
assert.equal(role('admissions').disabled,true);
assert.equal(role('admissions').checked,false);
assert.equal(role('admissions').label.included,true);
assert.equal(role('admissions').note.hidden,false);
assert.equal(role('scholarships').checked,true);
assert.equal(role('scholarships').disabled,false);
change('recruitment_admin',true);
assert.equal(role('recruitment').disabled,true);
assert.equal(role('scholarships').disabled,false);
change('admin',true);
for (const input of inputs.filter(input=>input.value!=='admin')) {
    assert.equal(input.disabled,true); assert.equal(input.checked,false); assert.equal(input.note.hidden,false);
}
assert.equal(role('admin').disabled,false);
change('admin',false);
for (const input of inputs) {assert.equal(input.disabled,false); assert.equal(input.note.hidden,true);}
change('admissions_admin',true);
change('admissions_admin',false);
assert.equal(role('admissions').disabled,false);
console.log('User role UI passed: combined departments, Administrator precedence, module-admin precedence, disabled included roles and re-enabling choices.');
