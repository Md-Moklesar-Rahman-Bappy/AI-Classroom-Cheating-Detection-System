# Help Center Interactive Site Map — Design (2026-12-10)

## Location
Section `#help-sitemap` at the top of `GET /help` (`help.index`, `HelpController::index`), below the help search hero. Also linked from the help section nav.

## Groups and entries
Groups mirror the sidebar taxonomy: **Overview** (Dashboard, Profile), **Exam Management** (Rooms, Sessions), **Monitoring** (Live, Cameras, Video Assets, Analysis Jobs), **Detection & Review** (Events, Incidents, Evidence, Reports), **Analytics** (Metrics, Model Versions), **Administration** (Users, Audit Logs, Trash, Security, Settings), **Support** (Help Center, Documentation).

## Authorization rules (enforced server-side in `siteMapGroups()`)
- An entry is rendered as a link only if `Route::has($route)` **and** the signed-in user's role/policy allows it (same checks as the routes' `role:` middleware and the `VideoAsset`/`AnalysisJob` policies). Unauthorized entries are omitted entirely — no dead links, no locked buttons.
- Internal endpoints are never listed: `health.ai`, live `preview/events/health` sub-routes, playback `stream/tracks` (parameterized), and auth internals are excluded. Only stable index/entry pages appear.
- The Administrator Guide title is never leaked to non-admins in sitemap text (covered by `HelpCenterTest`).

## Interaction & accessibility
- Bootstrap accordion (native `<button>` toggles): keyboard-operable, `aria-expanded`/`aria-controls` correct, works as mobile accordion navigation. First group and the group containing the current page start expanded.
- Current module highlight: entry matching the current route (exact, or `.index` prefix `.*`) gets `aria-current="page"`, an `.is-current` style, and a "You are here" badge; its group header carries the same badge.
- Search integration: every visible entry is a `data-help-item`, so the existing help search filters the map by label/description/group/permission, and `aria-live` counts stay consistent (controller count = rendered items, asserted by tests).
- Permission text shown under each entry so users can self-diagnose a missing link.

## Companion additions
- **Your Role Shortcuts** (`#help-role-shortcuts`): cards for each role the user actually holds (system_admin, exam_admin, invigilator, reviewer, auditor) with plain-language capabilities; a "no role assigned" card otherwise.
- **Glossary** (`#help-glossary`): Remote Job ID, Correlation ID, Detection Event, Incident Group, Evidence Quality, Review Priority, Temporary Track ID, Soft Delete/Trash, Model Version, Role & Permission.

## Tests
`tests/Feature/DashboardUxSitemapTrashTest.php` (group headings, current-module highlight, per-role link hiding for admin/reviewer/auditor/no-role, glossary + shortcuts) plus existing `HelpCenterTest` (searchable-count invariant, unauthorized hiding).
