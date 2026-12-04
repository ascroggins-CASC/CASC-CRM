# CoCampus

Each installation can set its campus name, top-left logo, browser tab icon, and color palette in **CRM Configuration → Site Management → Theme**. Saved campus branding is private to that installation. The staff workspace and staff sign-in page display a small CoCampus wordmark in the bottom-right footer.

A campus CRM developed in house.

**Server install** · [Linux staff pilot](#linux-staff-deployment) · [Optional HTTPS applicant test host](#optional-https-applicant-test-host)

## Technology

- PHP for server-side application logic.
- MariaDB for persistent data, accessed through PHP PDO with prepared statements.
- HTML, CSS, and plain JavaScript for the interface.
- Prefer native platform capabilities and no external libraries, frameworks, CDNs, or build dependencies. Discuss any exception before introducing it.
- Integrate the campus's existing SMTP and IMAP libraries when email functionality is developed.

## Interface direction

Build a modern, desktop-first interface that also works on mobile. Use responsive layouts, clear navigation, consistent spacing, and readable typography. Support keyboard navigation, visible focus indicators, labeled form controls, and accessible contrast from the start.

The interface uses shared styles in `app.css`, with CRM-specific additions in `crm.css`. JavaScript for theme switching and accessible mobile navigation is local and dependency-free. The template's backend, authentication, Google sign-in, setup wizard, and email code have not been imported.

### Run the interface preview

With PHP installed, run from the repository root:

```sh
php -S localhost:8000 -t public
```

On Windows, you can also run `powershell.exe -NoProfile -ExecutionPolicy Bypass -File scripts/start-preview.ps1`.

Open `http://localhost:8000`. No database configuration is needed for this preview. The sample workspace includes:

- **My Work:** staff tasks, open task counts, upcoming events, and recent activity.
- **Admissions:** create, search, resume, and review saved applications, with draft/status filters.
- **Scholarships:** searchable review queues, proposed amounts, and next steps.
- **Recruitment:** inquiry inbox, separate prospects, staff follow-up, event lists, registrations, and sample attendance check-in.
- **People:** a shared contact directory and profiles connecting all three departments.
- **Administration:** Users, Theme, Email, Sign-in, and Migrations previews, visible only to the simulated administrator.

All records are fictional and the workspace uses a fixed demo date of November 6, 2026. Task completion and check-in affect the current page only; reloading or navigating away resets them. Saved inquiries, prospect links, follow-up notes, applications, and forms persist in the private demo session. Search and filtering run in the browser. Theme selection is saved locally when browser storage is available. No messages are sent, awards committed, or records written to MariaDB or Colleague. This is a workflow prototype, not a production CRM.

### Recruitment inquiries and prospects

Recruitment starts with an information request rather than an Admissions application. Recruitment and Administrator can record inquiries at `?page=inquiry-new`, use the inbox at `?page=recruiting`, and open the separate directory at `?page=prospects`. Admissions and Scholarships cannot access these pages or POST actions.

- An inquiry creates a separate prospect and inquiry history, without creating an account or application. Staff can record another inquiry from the prospect detail page, assign a recruitment officer, change follow-up status, and save notes. Inquiry changes use version checks to reject stale saves.
- Names and contact email are required; date of birth, phone, school, and program interest are optional. Phone follow-up requires a phone number. An explicit prospect ID reuses an existing record; matching names never silently merge inquiries.
- Recruitment dashboards, tasks, activity, and event registrations use prospect IDs, separate from the Admissions/Scholarships contact fixtures. The Recruitment role uses Prospects instead of People. Administrator can view both; matching fictional names across departments does not establish a link.
- **Preview account linking** on the Administrator's Prospects page demonstrates the future account-creation confirmation step. Enter a prospect's first name, last name, DOB, and email. One exact, available match offers **We found a previous inquiry—is this you?** and **Yes, that's me**. Declining leaves history separate; multiple matches need staff review. Confirmation rechecks the match and never overwrites another account's link. The pending confirmation expires after 15 minutes and cannot be replayed.
- That preview simulates verified email using a generated demo account reference. It creates no real account, password, authentication session, or application. Production matching must receive trusted account details after email verification; the preview's simulated verification must never be used by public registration.
- **Inquirer preview:** open `http://127.0.0.1:8000/inquire.php`, or use **Open inquirer form in a new tab** in Recruitment. This standalone, account-free local demo has no staff navigation, validates submissions, and shows a confirmation screen. Questions create separate prospects/inquiries in the same browser's private demo session and appear in the staff inbox. Visitor submissions cannot attach to an existing prospect ID. CSRF and single-use submission tokens protect the demo form. It remains loopback-only; public deployment and email notifications to recruitment officers are unconnected. Use the campus SMTP/IMAP libraries when their interface is supplied; no substitute email dependency has been added. Run `node tests/inquirer-http.cjs` with the preview server running to verify this flow.

`migrations/001_recruitment_prospects.sql` provides separate `prospects` and `recruitment_inquiries` tables, an optional unique account reference, and a foreign key preserving inquiry ownership. It is a schema foundation, not active storage: no migration runner, MariaDB connection, or production account table exists yet. For future database setup, apply it once to an empty development schema with a MariaDB SQL client, then implement PDO persistence and an account foreign key after the identity schema is defined. Never point the demo role simulator at campus records. The SQL has not been executed against MariaDB in this environment.

Run `php tests/recruitment.php`, `php tests/role-access.php`, and `node tests/recruitment-http.cjs` (with the PHP preview running on port 8000). HTTP checks use an isolated fictional session and exercise all four roles, CSRF, escaping, follow-up versions, confirmation, and history retention.

### Applications and form editor

Admissions staff, Admissions Admin, and Administrator manage applications directly in **Admissions**. The separate Applications page/sidebar link has been removed; authorized legacy `?page=applications` GET requests redirect to Admissions, while other departments remain denied. The Admissions **Form editor** is restricted to Admissions Admin and Administrator. Recruitment and Scholarships cannot access Admissions pages or their save endpoints.

- **Form editor:** add short/long text, email, phone, date, number, dropdown, single-choice, checkbox, section-heading fields, and step breaks. Edit labels, help text, required flags, and choices. Reorder with arrow buttons, duplicate/remove fields, undo up to 40 edits, and preview the form. Legal first name, legal last name, and email are core identity fields. Save the form before starting an application to use the changed definition.
- **Applications:** create drafts, edit saved records, search/filter the list, and mark complete records ready for internal review. A draft needs a name; review requires email and all fields marked required. No submission to Colleague occurs.
- **Demo storage:** unlike page-only task completion and check-in, saved application forms and records persist in the current private PHP demo session across navigation/reloads. They are not shared between browser sessions or written to MariaDB. Use fictional data only. Admissions now displays these editable records, seeded from the original fictional admissions fixtures. My Work counts and People panels still use their original static fixtures.
- **Versions:** each application retains its original form definition and answers. Saved form changes apply to new applications. Stale saves from another tab are rejected rather than overwriting newer changes.
- **Validation and access:** server-side schema/answer validation, fixed field-type allowlists, CSRF checks, and role authorization protect saves. The Admissions editor's **Portal preview** opens the saved form in a standalone applicant view with the installation's branding. The preview checks required questions and shows a sample confirmation without saving responses. The local applicant portal at `/applicant.php` supports sample registration, confirmation, password sign-in, and a protected My Applications screen. **CRM Configuration → Applicant sign-in** has a click-to-edit preview and private saved settings. See [Applicant registration and Google sign-in](#applicant-registration-and-google-sign-in) for deployment status.

Routes: `?page=admissions`, `?page=application-form`, and `?page=application-edit&id=APP-1001` (omit `id` to create). Run `php tests/applications.php` and `php tests/role-access.php` for regression checks.

New applications prefill editable legal first name, legal last name, and email through `DemoApplicantProfile`. The current fictional applicant fixture is Sam Taylor (`sam.taylor@example.com`), deliberately separate from staff identity. In the Admissions form editor, the pencil beside **Applicant identity** makes the section editable in place. **Done** returns to the compact view, and **Save form** saves the changes. Clearing a label restores the default. **Include on form** inside the Middle name and Suffix cards controls whether those questions appear. First name, last name, and email remain required for review. Existing applications keep the wording and optional fields from their saved form version. Old combined names are split for editing without altering the record until saved. Application changes do not rewrite the profile or grant verified-email status. Real applicant account creation/profile lookup remains unconnected. Run `php tests/applicant-profile.php` and module HTTP checks for this behavior.

### Automatic browser draft recovery

Application entry, staff inquiry intake, and visitor inquiry intake save answer recovery copies in browser storage after typing pauses (250 ms), with immediate flush on navigation/submission. They work offline, retain the current step, and restore compatible drafts after reopening the form. Security tokens, record revisions, passwords, and files are excluded. Previews and form-builder definitions do not save applicant drafts.

The step tracker uses numbered buttons: the current step is highlighted, visited reachable steps can be selected, and later steps stay disabled until earlier required answers are valid. Changing an earlier answer to an invalid value locks later steps again. Radio-group list info icons sit beside their legends; dropdown descriptions retain the selected-choice-only behavior.

Recovery remains in this browser; it is not automatic MariaDB persistence or cross-device resume. Use **Save draft** to create/update an application in the private PHP demo session. Recovery copies are cleared only by a server-generated successful-save receipt, not by clicking Submit or a `saved=1` URL. Validation errors and network failures retain the copy. When a form/record version changes, users choose whether to restore matching fields, keep/download the earlier draft, or discard it. A saved earlier demo-session draft can be recovered explicitly through the same browser. Cross-tab changes pause autosaving to avoid silent overwrites. If browser storage is blocked/full, the status says automatic saving is unavailable. No-JavaScript forms retain the ordinary server submission/Save draft path.

Run `node tests/draft-recovery.cjs`, `node tests/form-steps.cjs`, and the module HTTP suite for recovery, receipts, legal identity, and step-button checks.

### Reusable validation lists

**Validation lists** is maintained by Admissions Admin and Administrator at `?page=validation-lists`. Create/edit lists at `?page=validation-list-edit` (add `&id=student_type` to edit the seeded Student Type list). Recruitment Admin can use the same lists in inquiry forms without access to list management.

- Each list has a name, description, source (`local` or `api`), version, and up to 500 choices. Choices have a stable code, display label, description, and active flag. A demo session supports up to 100 lists.
- Local lists support adding choices and editing labels/descriptions/availability. Saved Custom choices can be removed if their codes have never been selected in a saved application or inquiry. Merely offering a choice in a form does not count as usage. Used codes cannot be removed or renamed; deactivate them instead. The server checks usage independently of browser metadata, backfills existing session records, and remembers previous selections after answers change or clear. Usage is scoped to list identity. Saved code inputs remain read-only; replace an unused code by removing the choice and adding a new one. A referenced list must retain at least one active choice. API-managed choices remain read-only in API mode. Codes are unique within a list, ignoring case.
- The Source selector is editable for existing lists and displays **Custom** (`local` internally) or **API**. Switching is immediate and never requires an intermediate save or blocks navigation. API-to-Custom conversion unlocks label and availability editing while preserving list identity and stable codes. Unsaved Custom choice edits remain available when switching back and forth. For an existing API list, API mode displays its original saved API-owned choices; for a Custom list being converted to API, the draft choices become its read-only baseline when saved. Save List persists the selected source and its choices. Leaving the page discards unsaved edits without a navigation prompt. Changing source never rewrites historical application snapshots or starts a sync, and resource planning notes are retained.
- Terms and Academic Programs are seeded API-managed **sample** lists. Their codes are placeholders, not verified Ethos identifiers. API-managed codes, labels, and availability are read-only; local descriptions can be maintained. New API-source lists start empty. The optional resource reference is a planning note, not a URL to fetch. There are no API requests, credentials, or synchronization controls yet.
- Dropdown and single-choice fields can select a shared list through **Choice source** in the form editor. Multiple fields can reference the same list without copying its choices manually. Custom one-off choices are still supported. Server-side form validation resolves list codes and metadata from the stored list rather than trusting client-supplied choices.
- Fields show an accessible information icon for the general list description. Single-choice options also show their individual description icons. Native dropdowns show only the selected choice's description as muted text directly below the control, updating on selection and disappearing when there is no description. The field icon never lists every choice's description. Both builders' previews and live forms use this behavior; selected descriptions are linked through `aria-describedby` and announced politely. Saved inquiries show the selected description from their original snapshot. Help opens by click/touch/keyboard and closes on outside click or Escape.
- Editing a referenced list updates the current form definition for **new** applications and advances its version to block stale form saves. Saved applications retain their original choice codes, labels, descriptions, and form version. Deactivated values are excluded from new forms, while historical applications keep their saved choices. A list in use cannot lose all active choices.
- Untouched standard fields in older demo sessions are linked automatically to the seeded lists. Existing application snapshots are never rewritten during that upgrade. Lists and updates remain private to the demo session, like editable application records.

Run `php tests/validation-lists.php` alongside the application and role regression checks. HTTP checks cover list creation/editing, field binding, historical snapshots, API ownership, CSRF, and module administrator boundaries.

### Recruitment form builder and module administration

Both builders support staged forms. In the field library, add **New step** before the questions that belong on the next screen. Edit its title/help and use the existing arrows to position it. Name the first step with **First step title** above the canvas. Save and preview to try Next/Back navigation. A form supports up to 10 steps; section headings stay within their current step. Remove a step marker to merge its questions into the preceding step.

New applications, staff inquiries, and visitor inquiries use their saved form's steps. Next checks the current step; Back preserves entered values. Final submission validates every step in the browser and on the server. Admissions **Save draft** remains available on every step and allows incomplete required answers. Moving between steps does not save or send a record; final submission or Save draft performs the existing session save. Without JavaScript, all questions remain visible in a single form and server validation still applies. Existing records keep their original form layout and answers. The builders' previews use the same navigation controller as the live forms.

Step markers are navigation metadata rather than answers. They are included in versioned schema snapshots, and no additional database columns are required beyond the planned schema JSON storage. Run `php tests/form-steps.php`, `node tests/form-steps.cjs`, and the module HTTP suite for staged schema, navigation, keyboard, drafts, server validation, and snapshot checks.

Recruitment Admin and Administrator can edit the inquiry form at `?page=recruitment-form`. The shared visual builder supports the same field types, undo, ordering, duplication, help text, required flags, and preview as Admissions. Each module currently has one independently saved form. Recruitment's saved title, introduction, and questions appear on both the visitor preview (`inquire.php`) and staff intake. Core contact and inquiry-routing fields remain included; additional questions are configurable. The default program and entry-term dropdowns use Admissions' shared Academic Programs and Terms lists.

The role policy separates staff work from configuration:

Admissions contains the application list and create/edit workflow; there is no separate Applications sidebar destination. Admissions form and Validation lists are grouped under Admissions Configuration, and Recruitment form under Recruitment Configuration. Event Planning contains the existing Recruitment events page and keeps its current department permissions. Both form editor pages are dedicated editing screens without workspace tabs; Recruitment's Inquiries/Prospects/Events tabs appear only on its dashboard.

| Role | Records and workspace | Form configuration | Validation lists | Global administration |
| --- | --- | --- | --- | --- |
| Administrator | All modules | Admissions and Recruitment | Manage and use | All existing screens |
| Admissions Admin | Admissions | Admissions form | Manage and use | None |
| Admissions | Admissions | None | Use saved form choices | None |
| Recruitment Admin | Recruitment | Recruitment form | Use in forms; cannot manage | None |
| Recruitment | Recruitment | None | Use saved form choices | None |
| Scholarships Admin | Scholarships | No configuration screen defined yet | None | None |
| Scholarships | Scholarships | None | None | None |

`WorkspaceAccess::department()` keeps module administrators within the same record scope as their staff. `WorkspaceAccess::can()` defines explicit capabilities (`records.work`, `forms.manage`, `validation-lists.use`, `validation-lists.manage`), and `allows()` guards routes for both GET and POST. Undefined capabilities are denied until a feature is defined. Module admins have no access to Users, Theme, Email, Sign-in, Migrations, or the account-linking administrator preview. Hidden navigation follows the same policy. The seven roles are available in the local preview selector and the nonfunctional new-user preview; they remain simulated roles, not real accounts or production authentication.

Shared choices are resolved on the server rather than trusting choices posted by the builder or visitor. List edits advance every saved form that references the list, reject stale editor saves and inquiry submissions, and exclude deactivated values from new inquiries. A list used by either module cannot lose every active choice. Each inquiry stores its original form schema, stable answer codes, labels, and descriptions; later form/list changes never rewrite that snapshot. Existing pre-builder inquiry fixtures continue to display without a schema snapshot.

`migrations/002_module_forms.sql` provides future module form storage and inquiry snapshot columns. Apply it after `001_recruitment_prospects.sql` when developing MariaDB persistence; neither migration has been executed here, and the current preview still uses private sessions. There is no production role assignment schema yet.

Run `php tests/recruitment-forms.php`, `php tests/role-access.php`, and `node tests/module-admin-http.cjs` alongside existing checks. The HTTP suite exercises all seven roles, configuration GET/POST boundaries, CSRF, both builders, shared-list ownership, required/forged answers, stale saves, visitor rendering, and historical inquiry snapshots.

### Admin preview access

When served by PHP's built-in development server on a loopback address, a new local demo session starts as **Administrator**. The sidebar's **Preview access as** control switches between Administrator and the staff/admin variants of Admissions, Recruitment, and Scholarships. This is a local testing control, not authentication. The selected role is stored in a private PHP session and persists across page navigation; the role-switch form uses a CSRF token. Query parameters cannot grant access. Old generic Staff preview sessions move to Admissions, which now has staff permissions rather than form/list configuration access.

Each non-admin role sees its department and My Work. Admissions and Scholarships also see scoped People records; Recruitment uses the separate Prospects directory. Administrator retains all departments and the five administration sections. A central server-side policy in `src/Core/WorkspaceAccess.php` checks page access and scopes sample data before rendering. Disallowed page requests return HTTP 403. Unrelated contact IDs return HTTP 404. Outside the loopback development preview, the simulator grants no workspace access and does not expose the role switch. Production authentication must replace this simulator before deployment; there are no real user accounts yet.

| Role | Home view | Work area | People / contact details |
| --- | --- | --- | --- |
| Admissions staff / Admin | Application reviews, missing documents, admissions tasks and activity | Admissions, Applications; Admin also has Form editor and Validation lists | Contacts with admissions applications; admissions details |
| Recruitment staff / Admin | Inquiry inbox, prospects, events, recruitment follow-ups and activity | Recruitment, Prospects; Admin also has Recruitment form editor | Separate prospect directory and inquiry history; no People access |
| Scholarships staff / Admin | Scholarship reviews, proposed awards, scholarship tasks and activity | Scholarships; configuration screens not defined yet | Scholarship applicants; scholarship details |
| Administrator | Overview across all departments | All three departments plus administration | All sample contacts and department details |

Admissions and Scholarships share their existing contact fixtures. Recruitment prospects remain separate until an explicit confirmed account link is established. Department-specific panels, tasks, metrics, and history are omitted for other roles. These are the initial prototype boundaries and can be adjusted as campus workflows are defined. The existing `?page=recruiting` URL and `modules/Recruiting/` folder are retained for compatibility; the interface and role are named Recruitment.

Run role-policy regression checks with `php tests/role-access.php`. The local preview has also been checked over HTTP for all seven roles, including direct GET and POST requests to disallowed configuration pages.

- **Users:** fictional account list, search/status filters, and an expandable new-user form preview. No account is created, edited, or invited.
- **Theme:** live palette preview plus Save theme. The application name, privacy contact email, and palette persist privately in storage/site-theme.json and apply across the workspace; palette colors also apply to the visitor preview. Saves require Administrator, CSRF, and a matching revision.
- **Email:** SMTP settings for outgoing applicant verification mail. Settings are saved privately, and signed-in administrators can send a test email to an address they enter.
- **Google sign-in:** Configure the OAuth client under CRM Configuration. Enable it for the applicant portal in the Applicant sign-in editor. Staff use their CRM accounts.
- **Migrations:** lists actual top-level SQL migration filenames, if present. Execution is disabled and applied state is unknown until MariaDB is connected.

## Applicant registration and Google sign-in

Administrators can customize the account form in **CRM Configuration → Applicant sign-in → Create account → Edit form**. Edit the title, sections, field labels, help and layout there. The form uses fixed account fields and validation, and appears only in Applicant sign-in.

In the loopback preview, create an account at `/applicant.php?view=register` with fictional information. Confirm the sample account to see it under **People** as Administrator and sign in to **My Applications**. Preview accounts and recruitment event sign-ups use private session data. Prospects can submit recruitment forms at `/inquire.php` or register for events at `/visit.php` without an applicant account. Both recruitment entry points are loopback previews.

The optional Gmail pathway uses Google's OpenID Connect authorization code flow. For an HTTPS test installation, apply migration `006_applicant_accounts.sql` before enabling the pathway. Fresh MariaDB setup already applies numbered migrations. Configure a Google Cloud **Web application** OAuth client with an External audience and a test Gmail account while it is in Testing. Register the exact callback URL `https://<applicant-host>/applicant.php?view=google-return`. See [Google's OpenID Connect setup](https://developers.google.com/identity/openid-connect/openid-connect).

Under **CRM Configuration → Google sign-in**, save the client ID, secret, and callback URL. Then turn on **Enable Google sign-in** in the sign-in form settings and save. Deployments with an existing private Google config file can keep that file and turn on the checkbox. The credentials entered in the CRM are stored in the ignored private storage directory. The default staff Nginx configuration does not publish applicant or recruitment endpoints. For the applicant test host, expose only `/applicant.php` and public static assets over HTTPS, pass `HTTPS=on` through FastCGI, and set `env[CRM_APPLICANT_FPM] = 1` in the PHP-FPM pool serving the applicant route and the staff People directory. Keep staff routes on the restricted staff host. If logging callback requests at the proxy, log the path without its query string.

A first-time verified Gmail user completes the profile without creating a separate portal password. The People record and its Google identity are written to MariaDB together. Returning users are matched by their Google subject. Staff People access to new records starts with Administrators while no department application is attached. Applicant sessions are separate from staff sessions.

### Email and password registration

The HTTPS applicant portal can use email-first registration independently of Google. Apply migration `007_applicant_email_registration.sql` after `006` on existing MariaDB installations. Configure the applicant PHP-FPM pool and HTTPS host as described above. The PHP runtime uses PDO MySQL and Argon2id.

Under **CRM Configuration → Email**, enter your campus SMTP server, TLS mode, sender, and credentials. Use the public HTTPS URL ending in /applicant.php for applicant verification links. The SMTP settings file is ignored by Git and stored outside the public directory. The authenticated administrator view can send a test email to a specified address.

CoCampus uses the campus tehsmtp library bundled in [the campus tehsmtp repository](https://github.com/casc-jwellis/tehsmtp/tree/2136cacf7b15b64d1163b270af8c32ea950d308e). It requires PHP OpenSSL for certificate-verified STARTTLS or implicit TLS. An existing private config/applicant-mail.local.php adapter can still supply a transport and fallback portal URL. Its send callable receives the recipient, subject, plain-text body, and saved SMTP settings array.

The portal stores verification token hashes in MariaDB. Links expire after 30 minutes and require a confirmation button, so simply opening a link does not use it. Account creation uses the confirmed address and saves the applicant account and People record together. MariaDB tracks separate limits for verification sends, confirmations, registrations, and password sign-in. Verification sends allow three requests per address and sixty per source IP in each hourly window. Use the trusted client address in FastCGI if behind a reverse proxy. Keep verification tokens out of access logs by logging the path without its query string.

Test delivery, expiry, resends, rate limits, and sign-in with fictional accounts on the configured HTTPS test host. Password recovery and admissions and scholarship submissions remain separate work.

### Incoming mail connection test

In **CRM Configuration → Email → Incoming mail (IMAP)**, save the server hostname, implicit TLS port (usually 993), and mailbox credentials. A signed-in administrator can then select **Test IMAP connection**. The server certificate is verified. The test signs in and out without reading or importing messages.

The bundled [campus tehimap client](https://github.com/casc-jwellis/tehimap/tree/0e6f5d7d49b5a164a14c7eb0a4c3f11bc4b41e27) and tehsmtp use PHP streams and OpenSSL. A Git clone of the release includes both libraries. Configure a trusted CA on the server if your mail service uses a private CA. Keep SMTP and IMAP credentials installed separately per environment. The CRM stores them under the ignored private storage directory.

## Application structure

The project follows the reference template's folder structure. Empty directories contain `.gitkeep` files so Git retains the scaffold.

```text
config/                      Application configuration (local config.php is ignored)
lib/                         In-house libraries, including future email integration
migrations/                  Numbered MariaDB schema migrations
modules/                     Feature modules
  Dashboard/views/index.php  My Work dashboard
  Admissions/views/          Admissions work list
  Applications/              Session demo application storage and create/edit/list views
  ApplicationForms/views/    Visual form editor
  ValidationLists/           Reusable session-backed lists, source ownership, and editor views
  Scholarships/views/        Scholarship review work list
  Recruiting/                Session prospect/inquiry storage, matching, inbox, events, and link preview
  People/views/              Shared directory and contact details
  Users/views/               Admin user-list/form preview
  Theme/                     Template color model and theme preview
  Email/views/               Admin email configuration preview
  Signin/views/              Google sign-in configuration and applicant editor
  Migrate/views/             Admin migration-file list
public/                      Web document root and PHP entry point
  static/css/                Shared styles and CRM overrides
  static/js/                 Plain JavaScript
src/                         Shared application code
  Demo/data.php              Central fictional sample dataset
  helpers.php                Escaping, links, icons, and status badges
  Core/                      Local DemoAccess simulator and shared WorkspaceAccess policy
storage/                     Private runtime files (contents ignored by Git)
templates/                   Shared page layouts and partials
```

`public/index.php` selects a page from a fixed allowlist and loads `templates/layout-app.php`, which includes the corresponding module view. Unknown pages or record IDs return HTTP 404. Future features belong in `modules/<Name>/`, with their views in `modules/<Name>/views/`, following the template's `<Name>Module.php` convention when module handling is implemented. Shared services belong in `src/Core/`; migrations belong in the top-level `migrations/` directory.

Keep the web server document root set to `public/`, separate from configuration, private uploads, and server-side implementation. Prefer server-rendered PHP pages with JavaScript enhancements where they improve usability. This adoption establishes the folder structure; the template's module loader and backend features are not yet implemented.

### Linux staff deployment

These steps assume a fresh Debian or Ubuntu host with systemd, a checkout at `/var/www/cocampus`, and a certificate for the staff hostname. This setup is for a private staff pilot. Recruitment event plans support MariaDB using the optional setup below. Staff accounts and shared configuration use private files, and application and inquiry records use private PHP sessions. Shared persistence for those records is still required before using real campus records. Ethos diagnostics and imports that invoke native Windows PowerShell remain Windows-only.

#### Before installing

Use a reviewed release commit. From the checkout root, identify the revision and check that the deployment files are tracked. If the last command reports a missing file, obtain a complete release before proceeding.

~~~sh
git status --short
git rev-parse HEAD
git ls-files --error-unmatch -- public/applicant.php migrations/005_recruitment_events.sql migrations/006_applicant_accounts.sql migrations/007_applicant_email_registration.sql lib/tehsmtp/tehsmtp.php lib/tehimap/autoload.php lib/tehimap/src/Client.php config/nginx-applicant.conf.example
~~~

Have the staff DNS name, trusted TLS certificate and private key, and staff or VPN network ranges ready.

Install the server packages and create the dedicated service account. Run the remaining commands from the checkout root.

```sh
sudo apt update
sudo apt install nginx mariadb-server php-fpm php-cli php-mysql php-mbstring ca-certificates curl
sudo adduser --system --group --no-create-home cocampus
sudo install -d -o cocampus -g cocampus -m 0700 storage storage/runtime-tmp
sudo systemctl enable --now mariadb
php -r 'exit(PHP_VERSION_ID >= 80100 && defined("PASSWORD_ARGON2ID") && extension_loaded("pdo_mysql") && extension_loaded("mbstring") && extension_loaded("openssl") ? 0 : 1);' || { echo 'Check your PHP version and extensions'; exit 1; }
```

Keep the checkout readable by Nginx and PHP-FPM and writable only by the deployment owner. `storage/` and its contents belong to `cocampus`. Keep local credentials outside `public/` and give only the services that use them read access.

**MariaDB.** Run the fresh-install script once as the MariaDB socket administrator. It creates `cocampus`, applies the numbered migrations in order, and grants the local `cocampus` database account access to that database through the Linux service account and MariaDB's Unix socket plugin. The account has data permissions only. Future schema changes run under a separate administrative account. If a migration fails, inspect the partial schema before resuming. The script keeps existing tables and refuses to initialize an existing database.

```sh
sudo sh scripts/setup-mariadb.sh
sudo -u cocampus mariadb --protocol=socket --user=cocampus cocampus -e 'SHOW TABLES;'
sudo install -o root -g cocampus -m 0640 config/database.example.json config/database.local.json
```

**Recruitment event plans.** On a database initialized by an earlier checkout, use the database and Linux service account names already configured on that host in place of the examples below. Apply `005_recruitment_events.sql` once with `sudo mariadb --protocol=socket cocampus < migrations/005_recruitment_events.sql`. A fresh run of `setup-mariadb.sh` applies it automatically. When ready to switch stores, pause event editing. Keep an existing private database configuration. If you are upgrading a system without one, copy the example as shown above. Run the import if an event file exists:

```sh
sudo -u cocampus php scripts/migrate-recruitment-events.php
```

Adjust the socket in `config/database.local.json` if your server uses a different path. A same-machine TCP test instance can use `port` in place of `socket` and supply `password` for a dedicated database account. The web workflow uses MariaDB only for signed-in staff when this file is present. Without it, the existing private file store remains available. Once configured, a database error stops event operations and displays a storage error. The CLI import copies saved plans and their revisions into an empty destination, keeps the original file, and refuses to overwrite database changes. There is no need to run the import on a new installation without an event file.

Run `php tests/event-plans.php` for the default file-store checks. To run the MariaDB checks, point `CRM_TEST_EVENT_DATABASE_CONFIG` at a private configuration for an empty test database with migration 005 applied.

**First CRM administrator.** PHP must support Argon2id. Create the named `admin` account and initialize shared form and list configuration. On a fresh install, the marker keeps demo records out of the staff workspace.

```sh
php -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);'
sudo -u cocampus sh -c 'umask 077; php scripts/setup-staff-login.php'
sudo -u cocampus sh -c 'umask 077; php scripts/initialize-workspace-configuration.php'
sudo -u cocampus touch storage/sample-data-disabled
```

The generated initial password is in `storage/staff-login-setup.txt`. Read it privately on the host, sign in at `/login.php`, change the password from your profile, and remove the setup file. The database service account and the CRM administrator are separate identities. After changing the password, run `sudo -u cocampus rm -- storage/staff-login-setup.txt` to remove the initial password file.

**Nginx and PHP-FPM.** Copy [config/nginx.conf.example](config/nginx.conf.example) into Nginx's site configuration and [config/php-fpm.conf](config/php-fpm.conf) into the installed PHP version's `pool.d` directory. Update the hostname in both Nginx server blocks, the certificate and key paths, and the checkout paths if different. Keep the socket path identical in both configs. The pool runs as `cocampus` and grants the `www-data` Nginx worker access to the socket. Add the authorized staff or VPN CIDRs above `deny all` in the HTTPS server block. Loopback is allowed by default. Use the distribution's `fastcgi.conf` with `SCRIPT_FILENAME`, `QUERY_STRING`, and `HTTPS` parameters.

```sh
php_version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
sudo install -m 0644 config/php-fpm.conf "/etc/php/$php_version/fpm/pool.d/cocampus.conf"
sudo install -m 0644 config/nginx.conf.example /etc/nginx/sites-available/cocampus.conf
# Edit the site and pool copies for the target host before enabling them.
sudoedit /etc/nginx/sites-available/cocampus.conf
sudo ln -s /etc/nginx/sites-available/cocampus.conf /etc/nginx/sites-enabled/cocampus.conf
sudo "php-fpm$php_version" -t
sudo nginx -t
sudo systemctl reload "php$php_version-fpm"
sudo systemctl reload nginx
```

From an allowed network, replace the example URL and check the staff site over HTTPS.

~~~sh
staff_url=https://crm.example.invalid
curl -fsS -o /dev/null "$staff_url/static/css/app.css"
curl -sS -o /dev/null -w '%{http_code} %{redirect_url}\n' "$staff_url/?page=work"
for route in applicant.php inquire.php visit.php storage/ config/; do
    curl -sS -o /dev/null -w '%{http_code} %{url_effective}\n' "$staff_url/$route"
done
~~~

Expect a sign-in redirect for the workspace and 404 for the five restricted paths. Sign in with the initial administrator, change the initial password, and verify that an unauthenticated request from outside the allowed networks receives 403 for the sign-in page. Named staff sign-in requires HTTPS in the dedicated PHP-FPM pool.

### Optional HTTPS applicant test host

Use a separate DNS name and trusted certificate. The [applicant Nginx example](config/nginx-applicant.conf.example) serves only the applicant entry point and public static assets. Its access log omits query strings. Keep the host restricted to the test network and use fictional applicant records.

1. Confirm that migrations 006 and 007 are applied and that the PHP-FPM service account can read the database configuration. Fresh installs include both migrations.
2. Edit the installed CoCampus PHP-FPM pool and add `env[CRM_APPLICANT_FPM] = 1`. The staff People directory uses the same pool to read verified applicant records. Google sign-in also needs outbound HTTPS to Google and PHP's `allow_url_fopen`.
3. Install and edit the applicant host file. Set the DNS name, certificate paths, test network ranges, and the same PHP-FPM socket used by the staff site.

~~~sh
php_version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
sudoedit "/etc/php/$php_version/fpm/pool.d/cocampus.conf"
sudo install -m 0644 config/nginx-applicant.conf.example /etc/nginx/sites-available/cocampus-applicant.conf
sudoedit /etc/nginx/sites-available/cocampus-applicant.conf
sudo ln -s /etc/nginx/sites-available/cocampus-applicant.conf /etc/nginx/sites-enabled/cocampus-applicant.conf
sudo "php-fpm$php_version" -t && sudo nginx -t &&
    sudo systemctl reload "php$php_version-fpm" && sudo systemctl reload nginx
~~~

4. Configure [email verification](#email-and-password-registration) or [Google sign-in](#applicant-registration-and-google-sign-in) in the staff CRM. The applicant endpoint returns 503 until at least one sign-in method is configured.
5. From an allowed test network run `curl -fsS -o /dev/null https://apply.example.invalid/applicant.php` with your applicant host. Complete registration with a fictional account and verify it appears in **People**. Check that `/index.php`, `/login.php`, `/inquire.php`, and `/visit.php` return 404 on the applicant host.

The pilot supports staff sign-in, CRM configuration, recruitment event plans, and optional verified applicant accounts. Admissions and scholarship submissions, public recruitment intake, and password recovery are outside this pilot.

## Development conventions

- Keep credentials and environment-specific settings out of version control.
- Use prepared statements for database values and allowlists for dynamic SQL identifiers.
- Validate input on the server and escape output for its HTML or JavaScript context.
- Protect state-changing requests against CSRF and check authorization on the server.
- Treat campus contact data as sensitive; avoid logging credentials or unnecessary personal information.
- Keep layout, application behavior, and database access separated without introducing unnecessary abstractions.
- Record schema changes as migrations rather than relying on undocumented manual edits.

## Current status

### TEST Ethos connection check

Keep Colleague API documentation and connection settings in private institutional storage. Connection diagnostics are separate from the local demo role simulator and do not import data or write Colleague records.

1. Edit `config/ethos.local.json` locally and put the TEST application API key in `api_key`. This file is outside `public/` and ignored by Git. For a fresh checkout, copy `config/ethos.example.json` to that filename first. Never put a key in the example file, source control, browser JavaScript, or chat.
2. From the repository root in PowerShell, run `./scripts/test-ethos.ps1`.
3. The script requests an access token, checks `/available-resources`, and reads one record each from academic periods and academic programs. It displays status/media-type/count summaries, without token values or record bodies. An authentication POST obtains the token; resource calls are GET only. No CRM synchronization or Colleague record writes occur.

The configured starting resource versions (academic periods 16, academic programs 15) come from the supplied catalog and must be confirmed against this tenant. HTTP 406 indicates that the version configuration needs review; HTTP 403 indicates resource/service-account access needs review. The diagnostic requires the TEST label and the exact U.S. HTTPS host, disables redirects, and retains normal TLS validation. The API key's resource routing determines which Colleague environment is contacted; the TEST label alone does not change that routing.

The diagnostic uses native PowerShell HTTP support without new PHP dependencies. It can be run from Windows PowerShell or PowerShell 7. The user verified TEST authentication and HTTP 200 responses for academic periods v16.1.0 and academic programs v15.2.0. Automated checks use synthetic credentials and responses.

The environment label may be `TEST` or a descriptive name such as `CoCampus TEST`; labels containing PROD/Production are rejected. Region and URL checks accept surrounding whitespace and a trailing URL slash, while retaining the fixed U.S. HTTPS host. Individual errors identify the setting that needs correction without printing its value. Use `./scripts/test-ethos.ps1 -ConfigurationOnly` to validate local settings without network requests, and `./tests/ethos-diagnostic.ps1` for mock-only regression checks.

Resource discovery is optional: a failure on `/available-resources` produces a warning and does not prevent the Terms/Programs GET checks. Use `./scripts/test-ethos.ps1 -SkipDiscovery` to test those resources directly. Each resource is tested independently and the result table is printed before any aggregate failure. Successful authentication is reported separately from resource access failures. Redirects remain disabled; some Windows PowerShell redirect errors omit the HTTP response, so the diagnostic recognizes that case without printing tokens or raw response bodies.

Project conventions, a responsive staff workflow prototype, global/module administration boundaries, separate Admissions/Recruitment form builders, shared Admissions-owned validation lists, and Recruitment prospects/inquiries are established. Two SQL migrations are supplied but unapplied. The visitor inquiry preview is local-only. Production authentication, MariaDB persistence, deployed public intake, Colleague record writes, and email integration have not been implemented. TEST reference-data fetching/import is available as described below. The template's standalone `modules/Theme/ThemeColors.php` model is reused for palette previews.

Before implementation, define the first workflow, user roles, authentication approach, and hosting environment (including PHP and MariaDB versions). Those choices will guide the first working feature.

### API configuration and reference imports

Administrator can open **Administration → API configuration** in the loopback preview. It saves the private TEST/U.S. settings in config/ethos.local.json, preserves the current key when the password field is blank, and never renders the key. Test connection runs the native PowerShell diagnostic against saved settings and reports authentication/resource success or redacted errors. Fetch latest reference data retrieves both complete resources into storage/ethos-reference.json with paging and atomic replacement. No Colleague records are changed. This is a Windows/local TEST feature; the demo role simulator is not production authorization.

Open a mapped API list in Validation lists and click **Refresh from Colleague**. This automatically fetches fresh TEST reference data and imports the selected list; no separate PowerShell command or manual snapshot step is required. Imports and visibility edits live in the private demo session, not MariaDB. Imports require CSRF and the current list revision, invalidate both modules' linked forms, and preserve saved record snapshots. The first import enables eligible choices; later imports retain staff visibility choices and leave new codes disabled for review. Colleague codes/titles/GUIDs remain source-owned, while local help and visibility are editable by Admissions Admin/Administrator. Source GUIDs are retained separately from codes. Unimported seeded choices are marked unavailable on import.

Terms include term/subterm records with endOn on or after the current UTC calendar date, including ongoing and future terms; academic-year grouping records are excluded. Programs require status active. Missing, retired, or ended choices cannot be offered on new forms. Previously imported unavailable choices are retained for history and review. Date eligibility is rechecked when resolving choices; program status reflects the last fetched/imported snapshot. A linked list still requires at least one eligible visible choice, so an import leaving none is rejected without partial changes. Refresh periodically to pick up upstream status changes; no scheduler is configured.

The same fetch is available from PowerShell:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\scripts\test-ethos.ps1" -ExportReferenceData
```

Checks: php tests/api-configuration.php, php tests/ethos-reference.php, powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/ethos-export.ps1, the diagnostic mock suite, existing validation/application suites, and node tests/module-admin-http.cjs. The API configuration tests isolate settings and scripts in a temporary root and never change the real key or call campus services.

### API resource selection and previews

Choosing API in a validation list loads available resource names and versions from Ethos discovery (/admin/available-resources). The dropdown is populated dynamically; selecting a resource loads a read-only preview of up to 20 rows with an optional version selector. Discovery lists tenant resources; preview success verifies this application's actual read access. Resources without list-read access return a clear error rather than simulated rows. There is no fallback pretending local documentation is live availability.

Discovery is cached for 15 minutes in the private session and can be reloaded explicitly. At most five bounded previews are cached for two minutes; configuration changes invalidate both caches. Requests carry CSRF and require Admissions Admin/Administrator and the local preview. Browser code never receives credentials. Tables render text only, bound rows/columns/cell sizes, and omit common secret fields. Names and versions are validated against discovery before resource GETs. Existing schemas and answers are unaffected by previewing.

Terms and Academic Programs retain their date/status import mappings. Other resources can be selected, inspected, and imported after explicitly choosing and saving their field mapping. Selecting a different unsupported resource never silently reuses the Terms mapping.

Additional checks: php tests/theme-settings.php, php tests/api-resource-explorer.php, node tests/api-resource-explorer.cjs, the PowerShell diagnostic suite (mocked discovery, versions, and row caps), and the module HTTP suite. These tests do not fetch real campus records or alter the saved theme.

### Validation-list field mappings

API previews and imports always request the resource default representation (Accept: application/json); the version picker has been removed. Connection diagnostics may still check configured resource versions. A saved key shows a fixed stars placeholder while leaving the password value empty, preserving the existing key on save.

Map choice code, display label, optional help, and optional availability from scalar fields returned in the preview, including nested objects. Availability matching uses an explicit exact value (for example active or true). JSON-pointer paths are validated on the server and interpreted only as field lookups. Array expansion and arbitrary expressions are unsupported. Save the mapping, then Refresh from Colleague to fetch all pages of that resource (up to 500 records) and populate choices. Imports require source GUIDs and unique valid codes/labels; incomplete pages and invalid mappings leave the saved list unchanged. Resource and code mapping are immutable after importing; create another list for different identity semantics. Labels/help/availability mappings can change, while snapshots and locally edited help remain preserved. Terms/programs retain their mandatory eligibility rules.

Checks: php tests/reference-mapping.php, php tests/ethos-reference.php, PHP/JS API explorer suites, native diagnostic/export suites, and module-admin HTTP checks.

API preview ordering: academic periods are read across the bounded reference pages and sorted by startOn descending before selecting 20 rows; a final-page reversal alone does not identify the newest terms. Other resources use the final 20 API records in reverse order when a total count is supplied; this is labeled reverse API order, not chronological recency. Without a count, only the returned sample is reversed. Preview cache keys were changed so older ordering is not reused. The native diagnostic suite covers both tail pagination and a newest term located on an earlier API page.

Validation-list preview readability: editor cards share the full content width. The default table hides identifier/category/metadata columns, GUID-only values, and structured JSON columns, while preserving unknown readable scalar fields and columns referenced by the selected mapping. Show all columns restores the complete returned preview locally without another API request. Mapping dropdowns always retain every eligible field; this display preference does not change imports, stored choices, or permissions. The API explorer UI suite covers varied scalar fields, technical-column hiding, the full view, and mapped-field visibility.

The API help-text mapping dropdown only offers fields observed in the preview; it no longer adds an assumed or previously configured description field. If the configured help field is absent from the loaded sample, None is selected and saving removes that API mapping. Existing locally edited choice help remains independent. While a preview is loading or fails, the stored mapping is preserved rather than cleared. UI tests cover both absent and actually returned description fields.

Choices now has a Load choices from API action. It submits the current resource, mappings, help edits, and visibility together, saves and fetches all source rows in one operation, then returns to the populated Choices section. It does not import the limited preview. A failed validation/fetch/import restores the previous session list and form revisions; client-side edits remain available for retry. A new list does not remain partially created on failure. The editor disables controls during loading and guards duplicate submissions. Save list remains available for subsequent help/visibility edits without another API call. Tests: reference-mapping.php covers combined loads and rollback; validation-list-editor.cjs covers submission, control states and retry; module-admin-http.cjs covers role/CSRF boundaries.

Availability mapping values are now a dropdown of distinct scalar values from the selected field in the cached preview (up to 20 rows), including nested paths. Null/empty/over-length values are excluded; booleans and zero retain their exact comparison strings. Switching the field clears an unrelated selected value. Existing configured values outside the sample are retained with an explicit label, and the control is disabled when no availability field is chosen. This uses existing preview data and makes no extra API call. Explorer and mapping suites cover distinctness, nested values, false/zero, and field switching.

The primary API import action now lives in Map API fields to choices as Save mapping & load choices. Choices contains the resulting values and the controls for local help/visibility, saved with Save list. The redundant standalone Refresh action was removed from the page; its server route remains compatible. Custom lists alone show Add choice. Mapping details are collapsed so the main workflow remains visible.

### API connection foundation

Administration → API connections now manages named connections with a connector type and SIS profile. The first registered connector is Ellucian Ethos. Connector code owns authentication/transport and resource discovery normalization; validation-list mapping and local visibility remain shared. Adding another API means implementing/registering a small connector with the same read-only action/result contract, rather than adding a universal request builder.

The existing connection remains ethos-default and continues reading config/ethos.local.json. Existing lists without a connection ID resolve to that connection; no credential migration or list reset occurs. New named Ethos connections use private config/api-connections/<id>.json files, ignored by Git. Names, profile labels, and configured-key indicators may be displayed; keys remain private and blank passwords preserve the selected connection's key. Settings retain revision checks and only TEST/U.S. fixed-host connections are accepted. Up to 20 connections are supported in this local foundation.

Validation lists select a connection before a resource. Discovery and preview caches include the connection identity/configuration revision; changing connections resets resource and mapping selections and rejects stale responses. Imported lists lock the connection as well as their resource/code identity. Snapshots are checked against their source connection. The shared connection test verifies Ethos authentication and resource discovery, without assuming Colleague-specific resources or versions.

Colleague keeps the existing tested import rules. Banner is an explicit setup/preview profile: shared Ethos testing, discovery, and previews are implemented, but import execution is denied until Banner-specific resource/rule behavior is verified. This is not a complete Banner integration or production authentication. Other connector types are not yet implemented; unsupported providers fail closed.

Reference documentation lives outside this repository at the path above. Dev Resources and all runtime connection credentials are ignored by Git; the CRM runtime does not need the API documentation folder. No new dependencies or database schema changes were introduced.

Validation: API configuration fixtures exercise independent named credentials, legacy compatibility, provider allowlists, Banner import gating, source identifiers, and the native process bridge. Explorer suites cover connection-scoped caches and UI switching. Run these along with reference mappings, role/module HTTP tests, and native diagnostic/export mocks. Tests do not alter campus credentials or call campus APIs.

Resource selection includes a debounced search box. The server applies case-insensitive contains matching (equivalent to %term%) to the cached resource catalog, preserving the complete cache and current selection. Search supports clearing and no-match feedback, remains connection-scoped, and does not query record previews or make an Ethos request for each term. Imported source selectors remain locked. Explorer PHP/JS tests cover wildcard-wrapped and case-insensitive queries, empty results, cache preservation, and selected-resource retention.

### Preparing a new-applicant Colleague TEST case

The CLI-only scripts/prepare-colleague-test.php reads storage/colleague-test-input.json, validates the test identity, and resolves the requested term/program codes through read-only Ethos fetches. The private input uses connection, firstName, lastName, dateOfBirth (YYYY-MM-DD), ssn (nine digits), termCode, and programCode. Neither the private input nor generated storage/colleague-test-prepared.json is committed or exposed under public/. No applicant input values are printed.

Preparation creates a private person-matching payload and an application template. The application applicant GUID remains null until person matching returns a reviewed outcome. The script does not POST a person-matching request or application. Only authentication and reference reads occur. A successful reference lookup also binds the prepared output to the connection revision. If preparation cannot reach Ethos, it stops rather than inventing GUIDs or submitting data.

The documented prospect match initiation requires CREATE.PERSON.MATCH.REQUEST.PROSPECTS, with VIEW.PERSON.MATCH.REQUEST for reading its outcome. LDMD.PROSPECT.DUPL.CRITERIA controls duplicate matching. Application submission requires UPDATE.APPLICATIONS and uses the documented submissions-v2 request representation, with the returned v16 application representation. Confirm the LDMD default status/ADPA behavior before any application write. A future submission action must handle newPerson, existingPerson, and reviewRequired explicitly; this preparation script does not create accounts or authorize production writes.

Run php scripts/prepare-colleague-test.php from the project folder. Unit checks: php tests/colleague-test-preparation.php (synthetic data only, no private configuration or HTTP).

### Multiple Admissions forms (local demo)

Admissions Admin and Administrator open **Admissions forms** under Admissions Configuration (`?page=application-forms`) to list, create, and edit independent forms. The existing application remains the `general` form; existing sessions and legacy editor links continue to work. Creation uses a CSRF-protected POST and opens the shared editor at `?page=application-form&id=<form-id>`. Up to 50 forms are supported in the private demo session. Forms are not yet stored in MariaDB; the unapplied `002_module_forms.sql` foundation already supports multiple module/form keys.

Admissions staff select a form when starting an application if multiple forms exist. New records retain their form identity, schema, and answers; later edits do not change historical applications. Shared validation-list changes invalidate every referencing Admissions form. Draft recovery is separated by form for new applications.

Verify with `php tests/admissions-forms.php`, `node tests/admissions-forms-http.cjs` (local preview required), and the existing application, validation-list, role, and module HTTP suites.

### Colleague TEST person matching (native CLI)

After `prepare-colleague-test.php` succeeds, verify the TEST LDMD prospect duplicate-checking configuration (`LDMD.PROSPECT.DUPL.CRITERIA`) and service permissions `CREATE.PERSON.MATCH.REQUEST.PROSPECTS` / `VIEW.PERSON.MATCH.REQUEST`. Run `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\match-colleague-test.ps1 -Submit` from your own Windows session. This sends one person-matching request and may create a PERSON record. It never sends an admission application. New, existing, review-required, and rejected outcomes are reported without printing names, credentials, or payloads. Review existing-person matches before application submission.

The ignored private `storage/colleague-test-person-result.json` receipt records the attempt before its POST, then the matching-request/person GUIDs and outcome. Repeated `-Submit` calls are blocked. Use `-Status` to reread a recorded request, including after manual duplicate resolution or a failed result GET. If the POST times out or returns no request GUID, inspect PERSON.MATCH.REQUEST in Colleague before any retry; do not delete the receipt to bypass this protection. The receipt is bound to the preparation hash and selected configuration. These CLI operations are not authorized by the demo web role switch and are not a production integration.

Verify without campus credentials/network using `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tests\colleague-person-match.ps1` and the existing Ethos diagnostic/export mock suites.

For a receipt explicitly recorded as `permissionDenied` with HTTP 403 and no request/person GUID, use `match-colleague-test.ps1 -RetryDenied` after correcting permissions/cache. It preserves the receipt and marks the attempt in progress under an exclusive file lock before sending exactly one new POST. Concurrent/repeated retries, unknown transport outcomes, and recorded request/person identities stay blocked. Older receipts lack failure status; only a separately verified authorization-denial log correlated to that same attempt can establish retry eligibility. Never treat a missing request GUID alone as proof that a POST failed.

If the matching POST returns without a usable request GUID, do not submit again. Use `match-colleague-test.ps1 -FindRecent` for a bounded read-only scan (maximum 1000 requests) around the recorded attempt time. It saves minimal candidate IDs/outcomes privately in `storage/colleague-test-request-candidates.json` without changing the submission receipt. Candidate timestamps are not identity proof; verify the applicant in Colleague before linking a request. A missing/unstable count, oversized collection, or malformed response stops the lookup. No person/application POST is made by this lookup.

For a single recovered candidate, `match-colleague-test.ps1 -RecoverCandidate` reads the current matching request and its `persons` v12 record, requires a resolved outcome and matching person GUID, and compares legal first/last name and DOB with the prepared applicant. Returned SSNs, if present, must also match. It binds only the verified request/person IDs to the existing private receipt and records verification fields/time; it sends no Colleague person, matching, or application write. Missing/ambiguous candidates, changed identities, restricted/missing verification fields, and mismatches stop without binding. `persons` GET access is required.

### Submit the prepared Colleague TEST application

After `-RecoverCandidate` verifies the new person, run `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\submit-colleague-test-application.ps1 -Submit` in your Windows session. This is the application write: it uses the recovered person GUID and prepared term/program GUIDs with a stable CRM-TEST reference, follows TEST LDMD/ADPA status defaults, and can trigger normal Colleague application processing, including APPLICANTS/STUDENT.PROGRAMS creation. No person POST, identity payload, or SSN is sent by this script. `VIEW.APPLICATIONS` or `UPDATE.APPLICATIONS` permits the duplicate preflight and verification reads; POST requires `UPDATE.APPLICATIONS`.

The script requires a verified `newPerson` receipt, matching preparation/configuration hashes, no existing local application attempt, and no application already returned for that person/term/program or reference. An exclusive private receipt (`storage/colleague-test-application-result.json`) is flushed before its one POST. Read-back verifies applicant, reference, term, and program before reporting success. Repeat submissions are blocked even after errors. Use `-Status` for read-only recovery/verification; when a POST returned no ID, it searches the same applicant's applications by the stable reference. Unknown results must never be retried by deleting the receipt. The current CLI does not automatically submit an existing-person match.

Mock validation: `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tests\colleague-application-submit.ps1`. Includes empty lookup responses on Windows PowerShell 5.1, duplicate prevention, timeout/malformed-response status recovery, wrong-identity responses, and unresolved-person rejection. No live API calls are made by these tests.

The Colleague TEST deployment advertises application v16.1.0. The submission CLI pairs `Accept: application/vnd.hedtech.integration.v16.1.0+json` with `Content-Type: application/vnd.hedtech.integration.admission-applications-submissions.v1+json`, as documented for submissions 1.1.0. Preflight and verification use v16.1.0 too. A recorded HTTP 405 rejection without an application GUID may be retried explicitly using `submit-colleague-test-application.ps1 -RetryRejected`; duplicate checks run first and an exclusive receipt lock prevents repeated/concurrent retries. Unknown outcomes and successful requests remain protected. Use -Inspect before changing representation versions for another deployment.

If the v16.2.0 read preflight receives HTTP 405, use `submit-colleague-test-application.ps1 -Inspect` to probe default, v16, v16.1.0, and v16.2.0 representations using scoped one-row GETs. It prints only HTTP results and validated X-Media-Type values, never response bodies or applicant details, and does not change submission receipts. Inspect deployed version support before selecting a different submission representation; do not assume the catalog documentation matches installed provider versions.

The deployed Colleague TEST API reports CDAM (Admissions Integration Parameters) as the required default application-status configuration. After fixing that confirmed error, `-RetryRejected` also accepts a receipt marked `configurationRejected`, HTTP 400, and the exact reason `CDAM_DEFAULT_APPLICATION_STATUS_MISSING`. Generic HTTP 400s and unknown transport outcomes remain blocked. This eligibility must come from a verified, case-correlated server error, not merely a missing application ID. Retry still reruns the complete scoped duplicate lookup and consumes eligibility under the receipt lock before POST. The receipt retains the original request reference, verified person, and error evidence.

A second confirmed CDAM validation error is `CDAM_DEFAULT_APPLICATION_STATUS_STAFF_MISSING`: the deployed API requires Default Application Status Staff as well as the status code itself. Once corrected in TEST, a receipt explicitly bound to that server error and HTTP 400 can use `-RetryRejected`. This does not enable arbitrary 400 retries; receipt binding, existing-application checks, exclusive retry consumption, and verification still apply. The staff attribution is a Colleague staff record, distinct from the Ethos API username.

### Return the Colleague person number to the CRM (local TEST)

The CRM person key, Ethos person GUID, and displayed Colleague person number are distinct. `scripts/sync-colleague-person-id.ps1` performs authentication and a read-only `persons` v12 lookup for the already-resolved matching receipt. It rechecks the preparation/connection binding, legal name, DOB and any returned SSN, and requires exactly one `credentials` entry of type `colleaguePersonId`. Only the GUID, person-number string, connection, case hash and verification time are saved in ignored private `storage/colleague-test-person-identity.json`. Leading zeros are retained. Missing/ambiguous IDs, changed identities and unresolved matches stop without overwriting previous evidence. Run in the user's native Windows session:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\sync-colleague-person-id.ps1
```

Linkage is explicit because the legacy scripted test has no originating CRM record. Once that record exists, the native PHP command `scripts/link-colleague-person.php --crm-person=EXISTING_CRM_PERSON_ID` checks that the selected person exists, guards against choosing a different applicant, and validates the private verification evidence before assigning it. It does not search by name, create a person or send an upstream write. The current person resolver remains the existing `src/Demo/data.php` fixture; an applicant created only in Colleague is **not** thereby created in the CRM. Do not link the live test identity to an unrelated fictional person. Replace the resolver with authenticated persistent CRM person storage before production use.

`modules/People/ExternalPersonIdentities.php` persists minimal links in ignored `storage/person-external-identities.json`. Per-connection uniqueness protects both the GUID and institutional number against assignment to another CRM person; an existing person's identity cannot be silently replaced. Identical repeated assignments are idempotent. Atomic replacement and an exclusive lock protect concurrent local writes. Admissions-authorized person details display the linked Colleague number; the GUID is retained privately. No web mutation endpoint or simulated-role authorization for linkage is provided. This is a local TEST foundation, not MariaDB identity persistence or production authentication.

Checks: `php tests/person-external-identities.php`, `php tests/colleague-person-link.php`, `powershell.exe -NoProfile -ExecutionPolicy Bypass -File tests/colleague-person-id.ps1`, `php tests/role-access.php`, and `node tests/module-admin-http.cjs`. Lookup tests use synthetic people and mocked transport; no live API requests are sent.
### Local staff user management and connection screens

Administration → API connections is a list-first page. Add connection and each row's Edit connection action open a dedicated settings screen. The saved-connection editor includes the existing connection test; creating a connection does not show a test until settings have been saved. Keys remain private, blank-key preservation and revision validation are unchanged, and all routes remain Administrator-only and loopback TEST-only.

Administration → Users supports creating and editing fictional staff, selecting multiple roles, and deactivating/reactivating rows. Changes persist in the existing private PHP session through `DemoUsers`; no sign-in accounts, passwords, invitations, MariaDB users or active authorization sessions are provisioned or altered. Administrator supersedes all role assignments; each department admin supersedes that department's staff role. The server validates and normalizes assignments independently of JavaScript. The role checkboxes grey out included roles and leave unrelated departments selectable. The users list shows all explicit roles. Legacy single-role session fixtures migrate to role arrays and increment their revision to protect open editors.

User saves/status changes require an Administrator in the loopback simulator plus CSRF and per-record revision checks. Duplicate usernames/email (including inactive users), invalid roles and removal of the last active Administrator are rejected. Current WorkspaceAccess and the single-role simulator remain unchanged; authenticated multi-role authorization must be connected when real account storage is implemented.

Checks: `php tests/users.php`, `node tests/user-roles.cjs`, `node tests/users-http.cjs`, `php tests/api-configuration.php`, `php tests/role-access.php`, and `node tests/module-admin-http.cjs`. HTTP suites use isolated fictional sessions and do not create real campus accounts or send messages.
### Password-protected LAN demo

Run `powershell.exe -NoProfile -ExecutionPolicy Bypass -File scripts/start-lan-preview.ps1 -Address <private IPv4>` in your Windows session to share a temporary demo. You can also set `address` in the ignored `config/lan-preview.local.json` file. The launcher derives the interface subnet, binds only that LAN address, and can run alongside the existing `127.0.0.1:8000` launcher. `-Background` starts PHP hidden and records its PID/start time in ignored `storage/lan-preview-server.json`; foreground mode stops with Ctrl+C. Restart only after the previous LAN listener has stopped. An occupied address/port is refused before changing credentials.

Each launch generates a random temporary password. Username is `preview`; login details are saved privately in ignored `storage/lan-preview-access.txt` and are never served through the document root or printed to logs. Only its password hash is inherited by the LAN PHP process. Open the selected address on port 8000. This HTTP gate is for a temporary local-network demo, not real staff authentication or production deployment. Network/firewall policy must allow inbound TCP 8000 to that address from the interface subnet; the launcher does not disable or change Windows Firewall.

`LanPreview` verifies the built-in PHP server, exact configured host/port and bind address, actual peer subnet (not forwarded headers), and temporary password before opening a LAN session. LAN sessions use separate cookie names and private storage from localhost; different browsers do not share their session-only forms/records. Role switching and fictional module workflows remain previews. Global Administration pages, API testing/discovery/imports, and the visitor intake endpoint remain localhost-only. Existing localhost checks and private native TEST scripts are unchanged. Do not use the simulator or shared LAN password for real account creation or production operations.

Validation: `php tests/lan-preview.php`, `node tests/lan-preview-http.cjs` with the LAN server running, `php tests/role-access.php`, `node tests/module-admin-http.cjs`, and `php tests/api-configuration.php`. LAN HTTP checks use isolated fictional sessions and no upstream API calls. Confirm accessibility from a second machine on the same network; local host tests cannot verify campus switch/router policy.
### Named staff password sign-in (current local/LAN workspace)

Staff sign-in now replaces the shared LAN Basic-auth password after native initialization. Run `php scripts/setup-staff-login.php` once from the project directory. It creates only the initial `admin` account and writes its random initial credentials to ignored private `storage/staff-login-setup.txt`; it never prints the password or provisions a Colleague record. Existing accounts are never replaced by rerunning setup. The initial display name/email are setup placeholders; edit them in Users. No fictional `DemoUsers` entries are silently converted into sign-in accounts.

Open `/login.php` on localhost or the configured LAN address. Administrator → Users now uses `UserDirectory` to manage durable `StaffUsers` accounts when sign-in is enabled. Creation requires an initial password and confirmation; editing offers an optional password reset with confirmation. Leaving both password fields empty retains the password. Deactivate/reactivate and role changes revoke existing sessions. The last active Administrator cannot be deactivated or demoted. Staff change their own passwords from the sidebar, using their current password; other sessions are revoked after a change. Passwords do not expire automatically, and restarts do not reset them. No invitation, recovery email or SSO request is sent; forgotten passwords require an administrator reset.

Accounts and Argon2id hashes are stored atomically in ignored `storage/staff-users.json`, with serialized writes, case-insensitive username/email uniqueness, server-side role normalization, revisions and authentication versions. `staff-users.json.enabled` prevents missing account storage from silently restoring the simulator. The account store contains hashes, not plaintext passwords; the one-time private bootstrap credentials file is a separate setup artifact. Keep setup details private and remove that file after recording/changing the initial password. PHP must support Argon2id (verified in the bundled runtime). Migration `003_staff_accounts.sql` is an unapplied MariaDB schema foundation, not the current persistence backend.

`StaffAuth` is the authority when enabled. The existing `DemoAccess` entry points delegate to it for compatibility; its simulated role or session values never grant named-account privileges. A signed-in staff member can select only their assigned roles (Administrator includes all); the selected role uses the existing department-scoped `WorkspaceAccess` policy. Sessions are regenerated on login/logout/role/password changes, have CSRF checks, a one-hour idle limit and twelve-hour absolute limit, and recheck active status and auth version on requests. Login errors are generic; failed attempts are bounded per peer and per username/peer for fifteen minutes. Users with revoked sessions must sign in again.

LAN sign-in keeps the exact address/subnet gate but no longer issues a Basic-auth browser popup or uses `preview` credentials. Authenticated Administrators can view the Administration pages, manage Users and test API connections over LAN, including while viewing a department workspace. Admissions Admin/Administrator can discover and preview API resources over LAN. Credential saves, reference imports and theme saves remain localhost-only. The LAN launcher detects named sign-in and does not generate replacement preview passwords. The old shared credentials file is retired. Public visitor intake remains a loopback-only fixture and is not turned into production account creation.

This is a local development account service: MariaDB and production deployment are not connected, and the current LAN address is HTTP (use dedicated development passwords until HTTPS is configured). Staff accounts and form/list definitions persist; sample application/inquiry records remain private to each session. Named sessions are separate from earlier simulator sessions; logout removes the current session's sample records. Older private simulator session files are not deleted by activation.

### Shared form and validation-list configuration

The named-account LAN workspace can permit additional private networks through the `subnets` array in ignored `storage/lan-preview-networks.json`. This supplements the detected adapter subnet and is read on each request, so changes do not require a server restart. Actual peer addresses are checked; forwarded headers cannot bypass the gate. The exact host/bind/port checks and staff authentication remain required. API actions remain localhost-only. Without this file, only the adapter subnet is allowed.

After named staff sign-in is enabled, run native PHP `scripts/initialize-workspace-configuration.php` once. It preserves available definitions from an active Administrator account's private session, seeds missing defaults, and initializes ignored `storage/workspace-configuration.json`; it refuses to overwrite an existing store. It does not recover expired sessions or invent earlier custom lists. This installation retained three default lists; earlier custom/imported lists were not found in the remaining sessions and require a backup or explicit reconstruction.

`WorkspaceConfiguration` shares Admissions/Recruitment form definitions, validation lists and choice-usage protection across staff sessions. It excludes application answers, inquiries, staff credentials and authentication sessions. Atomic replacement, an exclusive commit lock and global optimistic revisions prevent conflicting requests from overwriting each other. A conflict restores the request's session state and returns 409; a missing required store fails closed. All existing per-form/list revision, source ownership, historical snapshot and role boundaries remain in effect. Back up the configuration file and its `.enabled` marker together. `CRM_WORKSPACE_CONFIG` is a server-only test override.

Recruitment Configuration now opens `recruitment-forms`: a searchable forms list with Create, Edit and Use form actions. Named forms use the shared builder, selected-form intake, independent revisions and snapshots. Legacy `recruitment-form` URLs and intake without a form ID continue to use the general form. Recruitment Admin and Administrator maintain these forms; Recruitment staff only use intake. Shared-list edits invalidate every referencing named form in both modules. Password/admin success messages use the shared green feedback style.

Additional checks: `php tests/workspace-configuration.php`, `php tests/recruitment-forms.php`, `php tests/validation-choice-removal.php`, and the isolated staff-auth/preview HTTP suites. No live API writes are needed.

Admissions and Recruitment form lists offer Delete for unused named forms. Server-side deletion requires the module configuration capability, CSRF, and the current form revision. Saved applications (including drafts) and inquiries permanently protect their form ID through a shared minimal `form_usage` ledger, even after session records disappear. The general forms remain required for legacy/default intake. `scripts/backfill-form-usage.php` migrates form IDs from remaining private sessions without copying answers or deleting records; records from expired sessions cannot be reconstructed. Confirming Delete removes only the unused definition, with global optimistic locking protecting concurrent submissions. Checks: `php tests/form-deletion.php`, `php tests/workspace-configuration.php`, and `node tests/staff-auth-http.cjs`.

The signed-in staff identity in the sidebar opens an accessible native Edit profile dialog, with a normal profile-page fallback without JavaScript. Staff can update their own first name, last name and email, or follow Change password. Profile saves require CSRF and the current account revision; the authenticated account ID, username and role assignments are server-owned. This route cannot reset passwords, edit another account or elevate privileges. The assigned-role selector lives beside the theme toggle in the top bar. Existing password-session revocation rules are unchanged.

### Clean operational workspaces

Built-in fictional contacts, application fixtures, prospects, inquiries, task/activity examples, scholarship awards and events are disabled for this installation by ignored `storage/sample-data-disabled`. `SampleData` returns an empty base workspace, removes only the known fixture record IDs and inquiries tied to fixture prospects from private sessions, and stops automatic fixture seeding and the Sam Taylor applicant prefill. Authentication, accounts, form/list definitions, API/theme settings, historical usage protection, CLI Colleague test receipts and manually entered records with independent IDs are retained. No Colleague delete/update operations are part of this cleanup.

Native `scripts/clear-sample-data.php` activates the marker and migrates existing saved sessions under exclusive locks. Changed sessions are backed up privately before replacement; authentication/session fields are retained. Requests also apply cleanup so an older in-flight session cannot permanently recreate fixtures. Fresh and signed-out sessions start empty. The marker path follows the server-only `CRM_STAFF_STORE` override so isolated compatibility suites can still use their fictional test fixtures.

This cleanup does **not** implement a shared People/Prospect/application database: operational entries still use private sign-in sessions, as stated in the interface. Shared persistent record storage and actual person management must be connected before entering campus records. Checks: `php tests/sample-data.php` and the isolated `node tests/staff-auth-http.cjs` suite, including empty workspaces, disabled prefill/reseeding, preserved manual records/configuration and denied fixture account-link preview.

### Form selection and read-only previews

Keep institution-specific application requirements, forms, and screenshots in private storage.

Admissions has a single **New application** action. It opens a native dialog to choose the form, with `application-start` as an accessible non-JavaScript fallback. The chooser's GET request opens the selected application form; opening/canceling the chooser does not create a draft. Admissions staff, Admissions Admin and Administrator retain application-entry access.

Both configuration lists offer **Edit** and **Preview**. Recruitment's former **Use form** entry action is replaced by **Preview**; staff intake remains on the Recruitment workspace. Preview routes (`application-form-preview`, `recruitment-form-preview`) follow their module's form-management authorization, render current resolved questions and core fields, and reuse branching/steps. They have no draft-recovery key or record-submission action. JavaScript checks sample answers locally; all POSTs to these routes return 405 before record handling. Previews never create applications, inquiries or prospects. Default general forms show `(default)` beside the name, with no default-status text in the action column.

Actual staff accounts without Administrator cannot see Administration navigation or open its pages directly. An Administrator account viewing a department role retains global administration privileges; the workspace selector does not remove that account's Administrator assignment. HTTP checks cover all seven roles, chooser/selection, both previews, forged POSTs and unchanged record counts. The isolated `preview-http.cjs` wrapper also runs `admissions-forms-http.cjs`.

### Conditional questions and sections

Both form builders include **Branching / show this question (or section)** in the selected card's settings. Choose an earlier dropdown, single-choice or checkbox question, **Is** or **Is not**, and an answer. For example, add a Yes/No question about previous college attendance, then a heading for Previous college with **Show when attendance Is Yes**. Questions following that heading inherit its visibility until the next heading or step. Individual questions can add their own rule; their inherited section rule must also pass. A heading with **Always show** starts an unconditional section. Steps have no visibility rule; navigation automatically skips steps with no applicable questions.

Schemas store one optional `showWhen` predicate (`field`, `operator`, `value`) per question/section. Dependencies must point to an earlier choice/checkbox question and a valid stable choice code; forward references, cycles, missing controllers/choices, step predicates and unrecognized operators are rejected. Checkbox values are `1` (checked) and `0` (unchecked). Other unanswered or invalid controllers never activate a branch, including **Is not**. Hidden controllers cannot activate dependent questions. Shared-list labels may change without changing the rule's stable code.

The shared `form-branching.js` controller runs in Admissions entry, staff/visitor inquiry entry and both builder previews. Hidden fields are disabled and excluded from browser validation/submission, but their in-page values remain available when the branch is shown again. Browser draft recovery also retains those temporary hidden values. PHP independently evaluates applicability, skips hidden required/type checks and clears irrelevant posted answers, including forged submissions; visible fields keep all existing validation. Without JavaScript, the form remains a single page with condition instructions and server-side applicability checks. Server drafts can remain incomplete. Each saved application/inquiry keeps its original schema and rules; editing the builder does not rewrite those snapshots.

Checks: `php tests/form-branching.php`, `node tests/form-branching.cjs`, `node tests/form-editor-inline.cjs`, `node tests/form-steps.cjs`, `node tests/draft-recovery.cjs`, the module PHP suites and isolated staff-auth/preview HTTP suites.

### Admissions reference-list setup

The resource selector initially includes resources already configured for the selected connection, alongside the original Terms/Programs starter options. These are configuration choices, not proof of live API access. Discovery can replace them with the full current resource catalog; if discovery fails, configured resources remain selectable/searchable and the failure remains visible in preview details. Connection switching does not retain another connection's configured resources. Named staff may run read-only discovery/previews under the existing list-management role policy; global connection tests require Administrator. All POSTs retain CSRF checks, network gating and fixed native actions. Anonymous callers, department staff and the legacy LAN simulator do not gain these capabilities. `CRM_TEST_LAN_IP=<private IPv4> node tests/staff-auth-http.cjs` exercises the named-account LAN path with synthetic accounts on an isolated temporary server and invalid-resource/connection probes, without live Ethos requests.

`scripts/setup-admissions-reference-lists.ps1` configures and imports the six APPN starter lists through the saved `ethos-default` Colleague TEST connection: Terms (`academic-periods`), Academic Programs (`academic-programs`), Locations (`sites`), Admission Populations (`admission-populations`), Residency Types (`residency-types`), and Application Influences (`admission-application-influences`). `-ConnectionId` selects another saved Colleague connection. Student Type remains local; Catalog and Student Type are not assumed to be tested application-submission fields. Intended load is the fixed `fullTime`/`partTime` submission choice, not an additional API list.

All six mappings are explicit `/code`, `/title`, and optional `/description`, with source `/id` retained separately. These properties were verified in the supplied Colleague EEDM catalog (periods 16.1.0, programs 15.2.0, sites/populations 6.0.0, residency 7.0.0, influences 1.0.0); runtime fetches still use the provider's default representation. Terms retain date/category eligibility and ascending start-date order; programs require active status; other lists order alphabetically. Optional availability mapping is left unset where the catalog does not define a status field.

Run the wrapper in the user's own Windows PowerShell session if the agent's process reports `SEC_E_NO_CREDENTIALS`. `-ConfigureOnly` saves definitions without network calls. Repeated configuration is idempotent, reuses existing matching list IDs/mappings and preserves local lists; ambiguous same-connection resources stop for review. Discovery checks access before importing. Each complete bounded resource import uses existing GUID, source-ownership, visibility/help, historical snapshot, schema invalidation and global conflict protections; failures preserve the prior shared list. CLI output contains counts and redacted errors only. No Colleague records are created or updated. Initial configuration alone does not constitute a successful live import. Check: `php tests/admissions-reference-setup.php`.

If the browser connection test reports that Windows TLS credentials are unavailable, run `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\restart-lan-preview.ps1` in the user's own Windows session. It validates the tracked LAN PHP process path and start time before stopping it, then starts a replacement background LAN server from the caller's session. Other PHP processes are left alone. `-WhatIf` validates the tracked process and reports the action without restarting. This preserves the LAN address, staff accounts, shared lists/forms and private configuration. Relaunching again from the agent's restricted process does not resolve its TLS credential limitation.

Checks: `php tests/staff-accounts.php`, `node tests/staff-auth-http.cjs` (isolated synthetic accounts and a temporary server, including a restart), `node tests/preview-http.cjs` (isolated localhost simulator compatibility tests), `node tests/lan-preview-http.cjs` (currently running LAN sign-in gate), `php tests/role-access.php`, `php tests/api-configuration.php`, and `php tests/lan-preview.php`. `CRM_STAFF_STORE` is a server-process/CLI test override only; it cannot be supplied through HTTP. Existing simulator HTTP suites accept `CRM_TEST_BASE_URL` and should run through `preview-http.cjs` after named sign-in is activated. No test suite creates campus accounts or sends email/Colleague writes.
### Custom postal lookup providers

On the CRM host, open **Administration → API connections → Postal lookup** as an Administrator. Choose **Add New** and enter a public HTTPS GET URL with `{zip}` and optional `{country}`. The current forms support U.S. ZIP codes. Authentication supports a Bearer token or an API-key header. Enter those credentials in the authentication fields.

Map the city and two-letter state code using JSON pointers relative to each result. You can also map the full state name and a results container. Run **Test settings** with a ZIP that returns a result. A successful test of those settings is required before saving. Select the saved provider and choose **Save settings** to activate it for the school. Existing forms use the selected provider through their ZIP-to-city/state bindings.

Custom requests run on the server and require native curl. Credentials are stored privately in `storage/postal-lookup.json` and omitted from editor and form output. Form entry remains available when the service is unavailable. Checks cover custom response mappings with a fixture, provider switching, and Administrator access in the isolated preview.

In the form editor, choose **Address** from the toolbar or from **Question type** on a new blank question. Choose a built-in permanent, mailing, or parent/guardian address. Each block has its own **Use postal lookup** switch, initially off. It links that address's ZIP, city, state, and country by their stored field IDs. Lookup searches U.S. ZIP codes when Country is blank and fills United States after a match. An explicitly selected country takes precedence. Earlier custom ZIP connections remain editable from the ZIP question. The address components keep their individual answers and CRM/ERP mappings.

# Module availability and Employment Outcomes

Admissions Admin and Administrator can configure answer-based rules in **Configuration → Workflows**. See [Admissions workflow usage and limits](modules/Workflows/README.md) for conditions, derived Colleague export values, supplemental checklists, email drafts, publication, testing and rollback. Email delivery and document uploads are not connected.

Administrators can use **CRM Configuration → Site Management → Modules** to turn Admissions, Recruitment, Scholarships and Employment Outcomes on or off without deleting their records. Employment Outcomes defaults off and is a foundation only. See [the module notes](modules/EmploymentOutcomes/README.md) for routes, permissions, schema relationships, reuse contracts and deferred work. Migration `004_employment_outcomes.sql` is not applied automatically.
