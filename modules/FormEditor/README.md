# Form library navigation

`?page=form-editor` is the single configuration entry for module forms. Module cards filter the library using `module=admissions`, `recruitment`, `scholarships`, or `employment`. The cards appear only when more than one module is available; otherwise the page shows that module's forms directly. Only enabled modules for which the current role has `forms.manage` appear or accept direct requests. Staff roles cannot open the library. Invalid module selections return 404; unauthorized selections return 403.

The existing module list routes render this same view and remain the POST endpoints for creation and deletion. Editor, preview and save endpoints retain their existing module authorization, CSRF, revisions and snapshot behavior. No form data migration is involved.

CRM Configuration contains Modules, Theme, Email, Sign-in and API connections as page navigation tabs. Existing URLs and request handlers remain intact, with CRM Configuration active in the sidebar for the entire group. These tabs remain global Administrator-only; this navigation change adds no configuration capabilities to placeholder settings.

## Choices for one question

The question card's Customize choices button opens a read-only, searchable popup with 50 choices per page. Its checkboxes store `excludedChoices` as stable source codes on that question, after Apply choices and Save form. Cancel and Escape discard popup edits; Apply is one editor Undo action. Include all removes the exclusions. Only the side toolbar inserts field groups; question cards do not link to shared-list maintenance.

Definitions keep list references and exclusions, while new submissions and searches resolve only active, eligible, non-excluded choices. Existing record snapshots retain their original choices. Exclusions never activate a source-owned choice, change a shared list, or affect another question. New active codes are offered automatically. Inactive or removed codes may remain in the exclusion list so that re-enabled codes stay hidden. Saves reject empty choice sets, stale list revisions and invalid branching; shared-list updates cannot remove the last available choice from a customized question. Popup and preview searches use the existing module-admin authorization and CSRF boundaries.

## Retired validation lists

Validation lists initially sort by name in ascending order, in both rendered HTML and the interactive table. Disable / Enable is available to Admissions Admin and Administrator, including for lists protected from deletion. Status changes require CSRF and the current list revision, retain all codes and source metadata, record the modification actor/time, and can be reversed.

Disabled lists remain usable by their existing questions, mapping references and defaults. Existing submissions and their snapshots are unchanged. The form editor omits disabled lists from new choice selections and identifies a retained selection as disabled. Server-side saves reject assigning one to a new question, another module form, a new mapping reference or a new default. Ordinary list edits and API refreshes preserve the disabled flag. Enabling restores new selection without recreating codes or changing the list identity.
