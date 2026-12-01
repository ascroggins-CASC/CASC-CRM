# Reusable field groups

The shared form editor has a **Field Group** toolbar button and a Field Group button on the selected question. Ordinary questions also offer **Field group…** in Question type. The picker previews questions, marks existing ones and adds only missing fields. It inserts after the selected question and its follow-ups, inheriting an enclosing answer condition where applicable. Cancel makes no changes and restores focus.

Starter groups: permanent address, mailing address, parent/guardian address, emergency contact, high school attendance and previous college attendance. These use the existing theme tokens and native dialog keyboard/focus behavior; no dependencies were added. Custom group administration is not part of this first version.

The picker preserves existing questions. Only an empty question created during this editor session can be replaced, through the explicit checked **Replace this empty question** option. A whole insertion is one Undo step until Save form, following the editor's existing undo lifecycle. Field limits are checked before insertion. A completed semantic group cannot be duplicated; its individual questions can still be moved, made required/optional, renamed or removed.

Groups expand into regular schema questions, with permanent field IDs and version-1 `fieldTemplate` metadata containing the allowlisted group/slot and an instance ID. CRM bindings are derived server-side from `FormFieldGroups`; client-supplied binding keys are not part of the metadata. The server rejects unknown templates/versions, duplicate group slots, incompatible types and reference resources. Countries and institutions bind to a unique configured default-Colleague reference list when available; otherwise a text question clearly explains the missing reference binding. No lists or API choices are created by adding a group.

Admissions saves inherit suggested CRM/Colleague bindings for new template questions, without overwriting existing mapping rows or exceptions. Recruitment retains CRM-only mapping. Additional module forms keep metadata and ordinary questions without introducing their currently unsupported mapping root. This creates form definitions and reporting bindings, not database columns/tables or API submissions. Existing application/inquiry snapshots and selected answers retain their original schema and values.

Existing forms are not automatically converted or rewritten. Adding groups requires an explicit editor action and Save form.

## Disable or roll back

For a quick reversal, change `config/field-groups.php` to `return false;`. This hides the picker immediately on reload, without altering stored questions, mappings or answers. Saved template questions remain usable.

The verified private archive `storage/backups/before-field-groups-20261120-104922.zip` contains the pre-change editor/runtime files and a shared-configuration copy. Adjacent manifest and SHA-256 files identify its contents. For a code-only rollback, restore its source files to their matching relative paths, excluding `storage/workspace-configuration.json`; this keeps forms saved after the backup. The new helper/config/test/documentation files can remain unused after the old source is restored. Restore the configuration copy only when intentionally reverting shared form/list definitions too; that would discard subsequent definition changes. Historical submission records are not in that configuration file.

## Verification

- `php tests/field-groups.php`: persisted contracts, immutable semantic bindings, editable wording, inherited destinations, incompatible metadata/types, duplicate detection, snapshots and reuse across modules.
- `node tests/field-groups.cjs`: partial insertion, legacy/mapped duplicates, stable IDs, condition inheritance and unchanged source questions.
- `node tests/field-groups-ui.cjs`: toolbar/card/type entry points, preview, cancel/focus, partial insertion, duplicate prevention, field limits, explicit replacement and atomic undo.
- Existing inline editor, mapping and isolated module HTTP suites cover normal editor behavior and role boundaries.
