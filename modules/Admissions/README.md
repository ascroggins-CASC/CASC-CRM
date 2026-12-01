# Colleague application imports

## Implemented and verified locally

Application field mappings now cover grouped permanent/mailing addresses, citizenship country/status, Hispanic/Latino ethnicity, multiple race checkboxes, previous last names, religion/tribal affiliation, school attendance, GPA, emergency contacts, guardian relationship initiation, assessment scores/dates, and the existing admissions application fields. Mapping definitions persist with forms. Original application answers and form snapshots are preserved.

The supplied `ColleagueEedmAPIs` catalog is the contract source: persons 12.6, person-external-education 1.3, emergency contacts 1.2, relationship initiation 1, student aptitude assessments 16.1, and admission submission definitions. The application transport uses the separately established application POST path `/api/admission-applications`, Accept 16.1.0, submission Content-Type v1. Resource discovery alone does not prove write permissions or installed versions.

| Question group | Handling |
| --- | --- |
| Addresses | Embedded on persons, ISO alpha-3 countries; US/Canadian/Australian region abbreviations normalized to ISO prefixes |
| Race/ethnicity | Catalog-defined US reporting categories; multiple checked races retained; unchecked boxes omitted |
| Previous last names | One per line, separate personal name entries; legal name retained |
| Citizenship status | Imported detail GUID plus an explicit per-code citizen/nonCitizen translation |
| Schools | Separate person-external-education records by institution, imported institution GUID, partial year/month attendance dates |
| Graduation | Month/year preserved as attendance end date; no graduation day invented. Exact date and graduation-type destinations are available when collected/mapped |
| Emergency contact | Catalog-supported fullName assembled from form components; imported contact-type default required |
| Guardian | Explicit imported relationship type; contact/address type defaults required for populated groups. Same-as-permanent address copies only when that group is mapped and the saved answer explicitly says No to a different address |
| ACT/SAT | Numeric score, actual test date and explicitly chosen imported assessment definition; no inferred test dates or test codes |
| Military | Generic Yes/No cannot distinguish active duty, protected veteran, etc.; retains CRM answer until a reviewed status translation is configured |
| Other questions | Coverage identifies retained CRM answers, including certifications, scholarship interest, criminal/disciplinary explanations and unknown custom questions |

## Workflow

1. On the host, run `powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup-application-import.ps1 -Fetch`. It creates a private configuration backup, adds missing known mappings and optional ACT/SAT date questions, and imports small campus reference lists. Existing nonempty destinations, custom CRM bindings, answers and snapshots are retained. Countries/schools and the main admissions reference lists keep their existing import workflows; large school directories are not fetched again by this setup.
2. In Field mapping, choose Colleague defaults and review translations. `source = destination` translations map local answers to saved reference choice codes. For citizenship use `source = citizen` or `source = nonCitizen`; the detail GUID still resolves from the original citizenship reference list. No campus code is guessed from its display label. A free-text relationship answer must have an explicit translation to its selected reference list.
3. Save a real application as Ready for review. Administrator opens **Review Colleague import** on that saved application's edit screen. The review uses original questions/answers and the current mapping by stable question ID. All questions have coverage, including blank/hidden/unmapped answers.
4. Supply the resolved person GUID from a reviewed matching result. The package is prepared only by a named Administrator with CSRF, application revision and mapping revision checks. The role simulator can inspect a review but cannot create an executable package. Preparation makes no API requests.
5. Run the exact host command displayed after preparation: `scripts/import-application.ps1 -Package <key> -Submit`. The importer verifies current connection fingerprint and legal first/last name plus DOB against the selected person. It does not automatically choose/create a person. Existing person matching scripts remain separate. An arbitrary GUID that does not match the saved applicant cannot be used.

The native transport has fixed endpoints/media types, the existing TEST-label/host checks, no redirects, no certificate bypass, private request/response files, bounded time/output, and redacted failures. TEST routing is determined by the configured API key; the label alone cannot prove where it routes. Production use is not enabled.

## Receipts and limits

Packages and receipts live under private `storage/application-imports/`, keyed by the originating CRM application ID. Packages include module, form ID/name/version and application revision. Credentials never enter a package, command arguments, HTML or receipt. Package contents contain applicant data and must stay private.

All mapped values validate before writes. Existing person values are filled only where blank; current addresses/contact values are retained, existing collections preserved and race/name additions deduplicated. Review policies block detected person conflicts. Bounded, complete existing-application/attendance queries run before any writes; the same term/institution requires manual review. This deliberately blocks even a second application for another program in the same term until reviewed.

Receipts checkpoint **before** each write and after each returned record ID and subject identity. A completed package is not submitted twice. Crashes, timeouts, unexpected responses and partial imports stop for reconciliation; `-Status` is read-only. There is no automatic retry, rollback, overwrite or replay of failed operations. Separate API calls are not a distributed transaction. Operators must inspect existing receipts and Colleague before resolving a partial import. There is no force-retry flag.

Person matching and guardian relationship initiation can require human review. Unexpected/asynchronous relationship responses stop the package for reconciliation rather than treating an unresolved request as a saved relationship. School updates are not attempted; existing attendance is preserved. MariaDB submission storage and a background delivery queue remain separate work.

## Live verification status

On 2026-11-20, setup saved the expanded mappings and optional score date questions with a rollback copy. The live reference fetch was attempted but authentication failed before discovery with Windows `SEC_E_NO_CREDENTIALS` in the agent process. New reference lists therefore require the host-user fetch command above. No person, application, contact, attendance or assessment writes were sent during implementation. Local payload/transport tests do not establish that the campus has granted each API permission or supports the pinned versions. Complete a reviewed synthetic TEST import and inspect Colleague before using real applicant data.

Checks: `php tests/application-import.php`, `php tests/form-mappings.php`, `php tests/applications.php`, `php tests/role-access.php`, `node tests/form-mapping-ui.cjs`, `node tests/preview-http.cjs`, and `node tests/staff-auth-http.cjs`.
