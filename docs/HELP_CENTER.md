# Help Center V2.1

## Location and routes

| Route | Name | Access |
|---|---|---|
| `GET /help` | `help.index` | Signed-in, verified users |
| `GET /help/documentation` | `help.documentation.index` | Signed-in, verified users |
| `GET /help/documentation/{slug}` | `help.documentation.show` | Signed-in, verified users; slug allowlist only |

All three routes live inside the existing `auth` + `verified` group in
`dashboard/routes/web.php` and are handled by `App\Http\Controllers\HelpController`
(previously the help page was a route closure).

## Secure documentation

Documentation pages are server-rendered Blade views, not files served from a public
path. The slug must match the controller allowlist (`user-manual`,
`administrator-guide`, `troubleshooting-guide`); anything else returns 404. The
Administrator Guide additionally requires the `system_admin` or `exam_admin` role
(403 otherwise, and the guide is not listed for other users). Guests are redirected
to login for every documentation URL.

The support address is configured with `HELP_SUPPORT_EMAIL` (`dashboard/config/help.php`);
the Help page builds Contact Support and Report a Bug `mailto:` links from it. Bug
reports are prompted to include job ID, Remote Job ID and correlation ID, and never
passwords, camera credentials or personal data.

## Search design (the V2.1 fix)

Searchable **items** and **sections** are deliberately separate in the markup:

- Sections use `data-help-section` and are never searchable themselves.
- Leaf units use `data-help-item`: each Getting Started step (`<li>`), each feature-guide
  card, each documentation card, each FAQ accordion item, the Responsible AI block,
  each troubleshooting table row, and the support block.
- A section is shown only while it is empty of a query or at least one of its items
  matches. This removes the old parent/child conflicts, where a matching child also
  showed its parent section and both were counted.

Counts are exact: the announced status (`role="status"`, `aria-live="polite"`) reports
"X of Y help topics match …" where Y is the number of rendered `data-help-item`
elements for the current user's permissions, and an empty query reports
"Y help topics available." A dedicated no-results panel appears at zero matches.

Keyboard support (`dashboard/resources/js/help.js`):

- `/` focuses the search box from anywhere outside a form field.
- `Enter` in the search box moves focus to the first visible match.
- `Esc` (or the Clear button) resets the filter and returns focus to the search box.
- Matching FAQ items are expanded while searching (Bootstrap Collapse API) and
  collapsed again when the query is cleared; native accordion behaviour
  (`data-bs-toggle`, `data-bs-parent="#helpFaq"`, ARIA wiring) is unchanged otherwise.

## Authorization before rendering links

`HelpController::moduleCatalog()` mirrors the real authorization of each module and
only passes a URL to the view when the current user is allowed and the route exists:

| Module | Check used for the help link |
|---|---|
| Video Assets | `viewAny` ability on `VideoAsset` (VideoAssetPolicy) |
| Analysis Jobs | `viewAny` ability on `AnalysisJob` (AnalysisJobPolicy) |
| Evidence, Live Monitoring | route role middleware set (`system_admin, exam_admin, invigilator, reviewer, auditor`) |
| Reports | `ReportController::REPORT_ROLES` |
| Trash | `system_admin` / `exam_admin` (route role middleware) |
| Rooms, Sessions, Cameras, Events, Incidents, Metrics, Profile | No role restriction in the existing route/controller — labelled "Verified account" |

Unauthorized modules are omitted entirely (no link, no card), so they are also absent
from search counts. Getting Started steps always render their required-permission
text and only render the direct link when authorized.

## Content

- **Getting Started** — nine steps with required permission and common-problem notes.
- **Feature Guides** — Video Assets, Analysis Jobs, Detection Events, Smart Incident
  Review, Live Monitoring, Processing Metrics, Evidence, Reports, Trash.
- **FAQ** — job failures and pending jobs, Remote Job ID, event grouping, evidence
  quality, review priority, B4 experimental status, live monitoring, trash/restore,
  reports, tracking loss, and the responsible-AI position. Wording follows
  `IncidentPriorityService`, `EvidenceQualityService` and `docs/SEAT_DEPARTURE_VALIDATION.md`
  (for example B4 is experimental and capped at medium priority; priority is a review
  order, never a cheating probability).
- **Troubleshooting** — symptom/action rows including missing Remote Job ID and 403s.

## Assets and accessibility

Page CSS moved out of the Blade `<style>` block into the Vite asset pipeline as
`dashboard/resources/css/help.css` (Design System V3 tokens from the bootstrap layout),
with search logic in `dashboard/resources/js/help.js`; both are registered in
`dashboard/vite.config.js` and loaded via the layout's `styles`/`scripts` stacks only
when the built manifest contains them, so tests pass before a build. Run
`npm run build` after pulling changes.

Accessibility: one `h1`, semantic section headings, an ordered list for steps, labelled
search input with hint and live status, visible focus rings, `aria-hidden` decorative
icons, full accordion ARIA wiring, ≥36px nav/touch targets, 16px search text on mobile
(avoids iOS zoom), and `prefers-reduced-motion` handling.

## Tests and verification

`dashboard/tests/Feature/HelpCenterTest.php` covers guest redirects, rendering, exact
searchable-count accuracy, authorized and unauthorized links (reviewer vs. no-role vs.
system_admin), Getting Started structure, FAQ/accordion structure, and documentation
listing/access/allowlist behaviour.

Required checks:

```text
php artisan test
vendor/bin/pint --test
composer validate
npm run build   (npm.cmd on Windows PowerShell)
```

Browser verification (headless Edge via CDP, seeded local administrator, XAMPP):
help page renders 45 searchable items in 7 sections; searching "remote job" reports
"8 of 45"; a nonsense query shows the no-results panel at 0 items; Clear restores
"45 help topics available." and returns focus; `/` focuses search; the FAQ accordion
opens one item at a time with correct `aria-expanded`; searching "evidence quality"
shows and expands the matching FAQs.

## Unified Review Center (2026-12-10)
Human review now lives in one place: sidebar **Detection & Review → Review Center** (`/reviews`). The default **Smart Review Queue** tab lists pending high/medium grouped incidents; the other tabs cover **Pending Reviews**, **Reviewed Incidents**, **Needs Further Review**, **Review History** (every recorded decision, newest first) and **All Incidents** (including low-priority, D3 informational and S3 diagnostic items). Open an incident to see its best evidence and linked raw events, then — if your role permits recording decisions (reviewer, system administrator or exam administrator) — confirm suspicious, dismiss as normal, or flag needs further review with a note. Each decision is appended and audited; earlier decisions are never overwritten, and an AI alert alone is never proof of misconduct. Invigilator and auditor accounts can view incidents, evidence and history but cannot record decisions. The former standalone queue remains reachable at `/incidents`. See `docs/UNIFIED_REVIEW_CENTER.md`.
