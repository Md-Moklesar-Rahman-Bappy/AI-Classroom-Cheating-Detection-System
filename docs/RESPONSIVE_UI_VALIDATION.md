# Responsive UI Validation — 2026-12-10

Method: **actual browser rendering** (Microsoft Edge via Python Playwright, headless) against the local dev server, logged in as the seeded local system administrator. The dev server was started with OPcache disabled (`php -d opcache.enable=0 -S …`) because XAMPP's Windows OPcache SHM otherwise serves stale compiled code across processes (see FULL_DASHBOARD_UX_FUNCTIONAL_AUDIT.md). Screenshots were captured to a temp folder and deliberately **not committed** (they contain local data).

## Matrix executed
Pages: `/dashboard`, `/help`, `/trash`, `/reports`, `/video-assets`, `/analysis-jobs`, `/incidents`, `/evidence`, `/profile`
Viewports: 320×568, 360×800, 390×844, 430×932, 768×1024, 1024×768, 1366×768, 1440×900, 1920×1080

Result: **81/81 loads HTTP 200, 0 page-level horizontal overflow** (`scrollWidth − innerWidth = 0/0` at every size), **0 console errors**, mobile sidebar opens at 390px.

## Defects found by the matrix and fixed
| Page | Size | Overflow | Cause | Fix |
|---|---|---|---|---|
| Dashboard | 320px | 8px | Status cards `col-6`; icon+label+badge row wider than card | `col-12 col-sm-6 col-md-3` |
| Help (glossary table) | 320px | 28px | Auto table layout + global `th{white-space:nowrap}` | `.help-glossary-table{table-layout:fixed}` + wrap |
| Help (support link) | 320px | 24px | Long unbreakable email address | `#help-support a{overflow-wrap:anywhere}` |

## Notes / honest limits
- Wide data tables (Video Assets, Analysis Jobs, Incidents) exceed the *viewport* inside their `.table-responsive` wrappers at 320px by design — they scroll horizontally within the card; the page itself does not overflow (verified: page overflow = 0). Mobile card layouts exist where implemented (e.g. Trash, Video Assets).
- Evidence image galleries, playback video element and charts were not loaded with data in this pass for every viewport; CSS now caps `img,video,canvas,iframe{max-width:100%}` and pagination wraps. Pages covered every required viewport with the seeded admin account only — other roles were covered by feature tests for link visibility, not by browser sessions.
- Long UUIDs/filenames: `code`/`.text-mono` use `overflow-wrap:anywhere`, filename cells use truncation with `title` (existing pattern).
