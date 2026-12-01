# Additional module form libraries

Scholarships Configuration / Scholarships forms (`scholarship-forms`) and Employment Configuration / Employment forms (`employment-forms`) reuse `templates/form-editor.php`, its JavaScript, schema validation, branching, steps, shared validation choices, preview and delete confirmation. There is no separate survey builder.

Each library supports create, edit, save, preview and delete-unused operations. Definitions start empty, with no assumed mandatory identity fields. Submission collection, module-specific identity rules, reporting bindings and published intake workflows are not connected yet; the pages state this explicitly. Field mapping is not exposed until module-specific contracts exist.

Administrator and the corresponding module admin can manage forms. Staff roles cannot. Server route checks apply to GET/POST and all preview/choice endpoints; module toggles deny all associated routes. Previews cannot submit records. Saves require CSRF and a current revision. IDs are resolved inside the requested module, preventing cross-module access.

Definitions are held under `additional_forms` in the existing private workspace configuration, with a module key (`scholarships` or `employment`). Old configuration files without this optional key load unchanged. Shared atomic commits, conflict rollback and session cleanup cover these definitions. Existing Admissions and Recruitment form storage is preserved. These are file-backed definitions, not database tables or saved submissions.

Validation list changes invalidate referencing forms in all four modules. Referenced lists cannot be deleted or lose every active choice. The shared form usage ledger can protect future used forms; current modules have no submission intake to populate it yet.

Checks: `php tests/additional-module-forms.php`, `node tests/preview-http.cjs` (including additional module HTTP checks), role/workspace configuration/list deletion and shared editor checks.
