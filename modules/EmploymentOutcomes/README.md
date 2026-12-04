# Employment Outcomes foundation

This is a foundation within the existing PHP CRM. It does not collect employment data or calculate grant results yet. Existing Admissions, Recruitment, Scholarships, staff accounts and form definitions are retained.

## Availability and authorization

Administrator-only **CRM Configuration → Site Management → Modules** (`?page=crm-config&tab=modules`) stores module toggles atomically in private `storage/crm-modules.json`, using CSRF and a configuration fingerprint to reject stale saves. Existing three modules default on; Employment Outcomes defaults off. Module switches supplement role permissions, hide navigation, deny direct GET/POST routes and block the visitor Recruitment entry point. Turning a module off retains data; core administration, People and shared tools remain available. Dashboards suppress tasks/activity for disabled modules. Invalid stored configuration fails closed.

Use Users to assign `employment` or `employment_admin` to existing accounts. Administrator retains all permissions when the module is on. New capability identifiers: `employment.view`, `employment.records.manage`, `employment.surveys.manage`, `employment.followups.manage`, `employment.reports.view`, `employment.configuration.manage`. Employment staff can view the foundation, manage future records/follow-ups and view reports. Survey and configuration management require Employment Outcomes Admin or Administrator. No sensitive employment or compensation data is read by these placeholder pages.

## Routes and views

`employment` (Overview), `employment-students`, `employment-records`, `employment-surveys`, `employment-reporting`, `employment-config`. Navigation and KPI cards use shared theme/components and accessible empty states. KPI values are unavailable rather than fabricated zeros or rates. A People profile section appears only to authorized users while the module is enabled. Employment roles receive no new access to existing Admissions/Recruitment people; person assignment/scoping must be implemented before records are connected.

Employment Configuration now includes `employment-forms`, `employment-form` and `employment-form-preview`. Administrator/Employment Outcomes Admin can create and edit definitions with the shared builder; collection/delivery and person/initiative links are still pending. See `modules/ModuleForms/README.md` for the shared library implementation and persistence details.

## Database design

`migrations/004_employment_outcomes.sql` is **unapplied**. It defines:

| Table | Purpose |
| --- | --- |
| crm_person_references | Minimal anchor for existing CRM People keys; no duplicated demographics or new student identity |
| employment_employers | Employer and restricted contact details |
| employment_records | Multiple dated jobs per person, source, collection time and verification |
| employment_compensation | Separately restricted pay information |
| employment_reporting_programs | Grants and institutional initiatives |
| employment_program_people | Many people per initiative |
| employment_program_records | One job can support multiple initiatives |
| employment_followups | Scheduled/completed follow-ups and assigned staff |
| employment_surveys | Shared builder form key and version per initiative |
| employment_survey_submissions | Repeated responses with original schema/answer snapshots |
| employment_audit_events | Append-only history contract for future transactional repositories |

`rpt_employment_records` has one row per job, excludes compensation/contact details and performs no grant calculations. No automatic deletion cascades or seed records are introduced. Existing file-backed `People/ExternalPersonIdentities` remains the identity mapping boundary; CRM IDs and Colleague IDs/GUIDs must not be interchanged. The anchor table must be reconciled with the shared People schema before applying this migration. Staff identities, shared form versions and validation list codes remain logical references until their planned SQL tables are available; no invalid foreign keys to nonexistent tables were added.

## Reuse and extension points

`Foundation::surveyContract()` defines shared-builder versioned surveys, person/initiative relationships and repeated snapshot submissions; a second builder is not implemented. Reuse existing server schema validation, branching, snapshots and list usage tracking when wiring surveys. Answers may contain sensitive values, so raw snapshots must not be exposed through default reports or logs.

The existing Validation Lists editor now supports a module grouping, persisted as `moduleScope`; old lists remain Shared. `Foundation::validationLists()` selects shared/Employment lists, and `REFERENCE_ROLES` lists the configuration slots. No new lists or default choices are silently inserted. Grouping is organizational, not an authorization boundary. Existing Admissions Admin/Administrator list-maintenance ownership stays in force. Employment Admin manages its module configuration foundation; delegating edits of module-specific lists requires a separately defined permission workflow.

`AcademicFactsProvider` reserves a centralized academic-data adapter; no Ethos endpoints are guessed or called. Academic synchronization must never overwrite CRM-owned employment facts.

## Deferred and validation limits

No CRUD repositories, live database connection, identity migration, actual surveys, bulk exports, notifications, wage access grants, audit writer, rate definitions, grant-specific rules or live Ethos synchronization are implemented. The SQL migration must be run and tested against the chosen MariaDB version in a disposable database before rollout; local PHP/HTTP checks do not substitute for database execution. Before enabling record entry, implement transactional writes/history, server authorization/record scoping, validated reference codes, reporting grants and retention policy.

Checks: `php tests/crm-modules.php`, `php tests/role-access.php`, `node tests/crm-modules-http.cjs` via the isolated preview wrapper, and existing application/recruitment/form suites.
