# Recruitment events

The Recruitment workspace has Inquiries and Events tabs. The Events tab displays upcoming and ongoing events within the workspace; Prospects remains under Search & Records. Native anchor links provide a fallback without JavaScript.

Events under Recruitment Configuration opens the management list with Create event and editing for saved definitions. Recruitment staff, Recruitment Admin and Administrator retain the existing event-page access; the Recruitment module switch gates all event routes. Writes require CSRF and the current revision.

Definitions persist atomically in private `storage/recruitment-events.json`, with creation/modification attribution, capacity, location, coordinator, description and Central-time start/end values. This is interim shared file persistence, not MariaDB storage. Registration collection and durable attendance workflows are not connected. Existing sample events remain view-only.

Checks: `php tests/event-plans.php`, `php tests/role-access.php`, and `node tests/preview-http.cjs` (includes the isolated recruitment event HTTP suite).
