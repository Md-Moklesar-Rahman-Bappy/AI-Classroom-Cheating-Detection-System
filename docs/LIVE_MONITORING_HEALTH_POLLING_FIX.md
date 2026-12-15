# Live Monitoring Health Polling Fix

Date: 2026-12-15 (Asia/Dhaka) · Branch: `main` · Base HEAD before fix: `a4ed9de`
Scope: repair the "Connection/Monitoring: Checking…, everything Unavailable,
preview visible, Stop sometimes fails, Recent Events 0" live-session page.
No rebuild, no threshold changes, no fabricated metrics/detections.

## Executive summary

The AI service, detector, camera and MJPEG preview were working all along.
The page was starved by the dashboard web server itself, and two further
defects (stale AI process, unbounded browser polling) hid that fact behind
permanent `Checking…` labels. A validation no-op in Laravel and a
false-success Stop path made diagnosis and recovery worse. All confirmed
defects are fixed and were re-validated end-to-end through the real
Laravel → FastAPI → webcam stack, including a real (headless Chrome)
browser session.

## Root causes (each proven, not assumed)

### 1. PRIMARY — single-threaded PHP built-in server starves health polling

`php artisan serve` (`php -S 127.0.0.1:8000`) on Windows handles **one
request at a time**. The MJPEG preview is proxied through Laravel
(`AiServiceClient::proxyLivePreview`), so one long-lived preview request
occupies the only server slot. Health/events/stop requests queue behind it
indefinitely while the preview (a plain `<img>`) keeps painting.

Proof (while a user session was live, preview client connected):

| Request | Result |
|---|---|
| `GET :8001/api/v1/live/{id}/health` (direct FastAPI) | HTTP 200 in **0.005 s** |
| `GET :8000/live/{id}/health` (via Laravel `php -S`) | **timeout, HTTP 000, curl exit 28 after 4 s** |

`PHP_CLI_SERVER_WORKERS=4` was tested empirically on this Windows PHP
(3 s `/slow` + concurrent `/fast`): the fast request still waited 3 s —
workers are ineffective on Windows. This matches the pre-existing warning
in `docs/LIVE_WEBCAM_BLANK_PREVIEW_FIX.md` / `docs/LIVE_MJPEG_PREVIEW_STABILITY_FIX.md`
("Use Apache for live monitoring"), which the running setup violated.

**Fix:** serve Laravel on `:8000` with multi-threaded Apache (see
"Serving :8000 with Apache" below). After the fix, health during an open
MJPEG stream answers in **0.04–0.19 s** through the same Laravel stack.

### 2. Stale FastAPI process serving old code

The uvicorn process on `:8001` had started at 10:11; `app/api/live.py` was
modified at 10:15 and committed at 10:38 (`a4ed9de`). Consequences, all
observed against the running process:

- `POST /api/v1/live/{id}/preview-quality` → **HTTP 404** (`{"detail":"Not Found"}`),
  while the route exists in current code.
- Session health `diagnostics` lacked `preview_profile`,
  `selected_preview_resolution`, `actual_preview_*`, `preview_encode_*`
  (values `None`/absent) → the UI showed `Unavailable` for Selected
  Preview / Actual Resolution / JPEG Encode even if polling had worked.
- Sessions created before a restart return 404 (in-memory store).

**Fix:** graceful restart after the active session was stopped and its DB
sync verified (job 39). Fresh process (uptime reset) serves
`preview-quality` and the full diagnostics schema. FastAPI `/api/v1/health`
alone never proved any of this — it only reports model load + uptime.

### 3. Browser poller: unbounded, overlapping fetches; health coupled to preview

`pollLive()` in `live/show.blade.php` used bare `fetch()` with **no
timeout** behind a plain `setInterval(pollLive, 2000)`. With cause (1) the
first fetch never returned ⇒ DOM stayed at its initial
`Checking…`/`Unavailable` forever (exactly the reported screenshot), and
every 2 s another hung fetch stacked up. On failure the handler also
called `showPreviewFallback()`, hiding a still-flowing MJPEG preview —
health and preview were coupled. Events were fetched only inside the
health-success path, with errors swallowed silently.

**Fix (JS):**

- `fetchWithTimeout(url, ms, options)` via `AbortController`
  (health/events 5 s, preview-quality 10 s, frame fallback 4 s as added by
  the concurrent evidence work).
- In-flight guard (`pollInFlight`) + sequence guard (`pollSeq`): a second
  timer tick cannot overlap, and a stale response cannot overwrite newer
  health state.
- Single timer via `startPolling()`; polling stops (`clearInterval`) once
  `display_status === monitoring_stopped`.
- Health failure now shows **Health Unavailable** with a bounded,
  actionable message and retries next tick; it no longer hides the MJPEG
  preview. Events are polled independently of the health outcome and keep
  their previous rows on failure.

### 4. Laravel session-ID validation was a no-op

Every `LiveController` action did `try { Str::uuid($sessionId); } catch …`.
Vendor `Str::uuid()` takes **no argument** and always generates a fresh
UUID — it never throws, so invalid (non-UUID) session IDs were never
rejected locally and surfaced upstream as misleading 503s.

**Fix:** `Str::isUuid($sessionId)` checks (422 before any AI call) in
`show`, `stop`, `health`, `events`, `preview`, `previewQuality`, `frame`
(and the concurrent `evidencePreview`).

### 5. Stop Monitoring falsely reported success on AI failure

`LiveController::stop()` caught **any** exception from
`stopLiveSession()`, logged a warning, and still marked the local job
`cancelled/stopped`, audited `success`, and flashed "Monitoring stopped".
A click therefore proved nothing — matching "Stop sometimes fails" when
the request queued behind MJPEG (cause 1) or the AI call errored.

**Fix:** `AiServiceClient::stopLiveSession()` already treats upstream 404
(session gone) and FastAPI's idempotent stop as success; any other failure
now redirects back to the live page with a real error
(`Failed to stop monitoring on the AI service (HTTP …)…`) and leaves the
job `processing/monitoring` untouched. The stop button/form also gained
duplicate-submit protection (`stopMonitoringBtn` disabled on submit;
concurrent `stopSubmitting` guard). Final metrics/events sync on stop is
unchanged; a sync failure now adds an explicit warning flash instead of
silent success.

### 6. Status-code flattening in health/events proxies

Laravel mapped every upstream health/events failure to 503 (including
genuine 404 "session not found" after an AI restart). `health()`/`events()`
now pass through 401/403/404/422 and map the rest to 503.

## Session identifier trace

- Laravel `correlation_id` (per start; also sent as `X-Correlation-Id`
  header by the sync service) ≠ FastAPI **remote session ID**
  (`remote_job_id`, used in the page URL).
- Page builds health/events/preview/frame/preview-quality/stop URLs from
  the remote session ID (`$sessionId` route param) — verified in blade
  and routes (10 live routes, incl. concurrent `live.evidence`).
- Example (user session): job 39, remote `6226aef5-…`, correlation
  `598c76b8-…` — distinct, correctly used.
- After a FastAPI restart, old session IDs legitimately 404; the UI now
  receives a truthful 404 instead of a generic 503. Start a new session.

## Health response contract (current code vs UI expectations)

FastAPI `GET /live/{id}/health` returns `state`, `health`,
`last_frame_time`, `metrics{…}`, `diagnostics{…}` with matching fields for
everything the page renders: `display_status`, `camera_opened/backend/index`,
`frames_captured/processed`, `processing_fps`, `preview_fps`,
`preview_frames_emitted/generated/sequence`, `preview_profile`,
`selected_preview_resolution`, `actual_preview_*`, `preview_encode_latency_avg_ms`,
`preview_delivery_status`, `person/phone_detections`, `frames_with_*`,
`tracks_seen`, `orientation_method`, `last_safe_error_code`.
No renames/nesting mismatches remain in current code; the mismatch was
the **stale process** (cause 2). Laravel passes the payload through after
auth/role checks; no defaults are fabricated (0/unknown renders
`Unavailable` in JS via existing `>0` guards).

## Events and evidence

- **Events pipeline works FastAPI-side.** User session `6226aef5` generated
  1 event (Tracking Lost diagnostic, track 2, frames 1277–1284); earlier
  session `11bd6f79` generated 10 (incl. Repeated Looking Left). A
  bounding box is not an event — events require the temporal rules, so
  `total=0` during still, correctly-tracked periods is **correct**, not a
  pipeline failure. Thresholds were not touched.
- During automated validation nobody was in front of the camera
  (DSHOW returned the known static camera-off placeholder; frames still
  processed at ~14 FPS), so `person_detections=0`, `total=0` — truthful
  counters, not a detector failure. The same pipeline counted
  `person_detections=1644` in the user's preceding session.
- **Evidence:** concurrent work in this tree (13:12–13:23, preserved —
  see "Concurrent work") added FastAPI live evidence capture
  (`_save_live_evidence`, `GET /live/{id}/evidence/{filename}`), Laravel
  sync (`evidence_available`/file fields) and an authorized preview route
  + panel. Unit-tested (Python 3 passed, Laravel evidence tests passed).
  **Runtime evidence creation was NOT exercised** in validation windows
  because no qualifying event occurred without a person present — marked
  PARTIAL below, not claimed as proven.

## Serving :8000 with Apache (applied on this PC)

Main XAMPP Apache (`:80/:443`, started elevated by XAMPP Control) could
not be stopped from the non-elevated audit shell (`Access denied`; no
Windows service — `httpd -k stop` → AH00436). Therefore:

1. Backups: `C:\xampp\apache\conf\httpd.conf.bak-livefix-20261215` and
   `conf\extra\httpd-vhosts.conf.bak-livefix-20261215`.
2. Prepared the **main** config for the next normal XAMPP restart:
   `Listen 8000` appended to `httpd.conf`; a `<VirtualHost *:8000>`
   (DocumentRoot `dashboard/public`, `AllowOverride All`) appended to
   `httpd-vhosts.conf`. `httpd -t` → Syntax OK.
3. **Currently serving** :8000 is a temporary second Apache instance
   (same binaries/modules incl. mod_php + mod_rewrite):
   conf `C:\Users\risin\AppData\Local\Temp\httpd8000.conf`,
   pid file `…\Temp\httpd8000.pid`, logs `…\Temp\httpd8000-*.log`.

**To consolidate (user action, 1 minute):** stop the temp instance
(`taskkill /PID <pid-from-pidfile> /F`), then restart Apache from the
XAMPP Control Panel — the prepared main config then serves
`http://127.0.0.1:8000` permanently (never run `php artisan serve` for
live monitoring again). **Rollback:** restore the two `.bak-livefix-20261215`
files and restart Apache; or simply keep using `php -S` knowing health
polling will starve behind MJPEG.

FastAPI restart (when needed, only with no active session):
stop the `:8001` uvicorn, then from `ai-service\`:
`python -m uvicorn app.main:app --host 127.0.0.1 --port 8001`;
verify `GET /api/v1/health` **and** that `/openapi.json` lists
`/api/v1/live/{session_id}/preview-quality`.

## Runtime validation results (actual webcam DSHOW #0, 2026-12-15)

Full stack through Laravel on Apache :8000 (authenticated curl session +
headless-Chrome CDP browser session). 24 curl-stack checks: **22 PASS**,
2 FAIL explained below; browser UAT **PASS**.

Before (php -S + stale FastAPI): health via Laravel timed out (>4 s, HTTP
000) while MJPEG flowed; preview-quality 404; quality/encode fields
`Unavailable`; DOM stuck at `Checking…`.

After:

- Login/start/stop/restart through Laravel+Apache all succeed; stop
  completes in 0.7–1.0 s; camera released (`camera_opened=false`,
  `thread_running=false`), frame counter frozen after stop
  (118 → 118), duplicate stop idempotent (HTTP 200).
- Health **during** held-open MJPEG: 0.04–0.19 s per request.
- MJPEG: 90 frame parts / 253,952 bytes in 6 s (cycle 1);
  `GET /frame` → real JPEG (SOI `FFD8`).
- Preview quality: switch `low→medium` HTTP 200; health then reports
  `preview_profile=medium`, `selected=480x360`, `actual=480x360`,
  encode ≈3.0 ms avg. Low default reports `320x180` selected+actual.
- Counters increase continuously: cycle 1: 1 → 92 captured by t+10 s
  (the single FAIL was a strict t+4 s threshold during estimator/camera
  ramp-up; flow proven immediately after). Sustained 120 s:
  94 → 1,593 captured (monotonic, 12 samples), processing FPS 10.3–15.0,
  processed = captured−1 throughout.
- Final DB sync: validation jobs 40 (18.2 s, 8.58 FPS), 41 (5.8 s,
  9.67 FPS), 42 (122.7 s, 14.28 FPS) and browser job 43 all end
  `cancelled/stopped` with `processing_metrics` rows. User job 39
  likewise synced (1 event imported).
- Browser (headless Chrome, real login→start→stop): DOM went
  `AI Processing` / `Monitoring`, FPS 9.8–14.3, frames 11 → 227 captured
  (`DSHOW #0`), preview `<img>` `naturalWidth=320`, size switch
  Medium→Large applied, Stop button disabled on click and navigated to
  `/live`. **No console/page exceptions.** Screenshot:
  `live_browser_uat.png` (Temp during validation) shows metrics live and
  the DSHOW camera-off placeholder (no person present).
- Person/phone: NOT reproduced in automated windows (nobody present;
  `person=0` truthful). Pipeline counters proven in the user's own
  session minutes earlier (person 1,644; earlier sessions 5,976/7,849).
  Orientation method reported `hybrid-v1`; tracks_seen behaved (2 in
  user session).
- Events/evidence runtime: endpoints 200; `total=0` in validation
  windows (no person ⇒ no qualifying temporal events — correct).
  Evidence file fetch NOT TESTED live (no evidence-bearing event).

Minor observed quirk: in the browser session `preview_frames_emitted`
stayed 0 in diagnostics while frames demonstrably painted (seq/generated
advanced, `naturalWidth=320`, preview FPS 4.0). Curl cycles counted
emitted correctly (95 / 1,524). Delivery is proven by sequence +
rendered frames; the emitted-counter inconsistency is pre-existing and
left untouched (not part of the reported failure).

## Tests

New: `dashboard/tests/Feature/LiveHealthPollingFixTest.php` (10 tests:
non-UUID 422 with no upstream call, health 404/401 passthrough, 500→503,
events 404 passthrough, stop-failure honesty + job untouched, duplicate
stop idempotent incl. upstream-404, page timeout/stop-button markers,
evidence role/guest gating).

Exact results:

- Laravel targeted live files (LiveHealthPollingFix, LiveMode,
  LiveMonitoringHotfix, LivePreviewStability, LivePreviewResolution,
  LivePreviewSizeFullscreen): all pass (84 tests).
- **Laravel full suite: 380 passed (1658 assertions).**
- Python per-file (own process each): `test_live.py` **16 passed**
  (note: test process lingers at exit on this machine; tests themselves
  finish in 15.65 s — killed after asserting the log),
  `test_live_monitoring_hotfix.py` 16 passed,
  `test_live_preview_stability.py` 8 passed,
  `test_preview_resolution.py` 14 passed,
  `test_live_finally_fix.py` 5 passed,
  `test_live_stop_events_evidence.py` 3 passed. **Total 62 passed.**
- Ruff check: clean (after `--fix` import-sort in `session.py`).
  Black: clean (after formatting `session.py`). Pint `--test` on changed
  PHP: passed. `npm run build` (Vite): OK. Blade compile + route list
  (10 live routes): OK. Inline JS `node --check`: OK.

## Files changed

Authored in this session:

- `dashboard/app/Http/Controllers/LiveController.php` — `Str::isUuid`
  validation (all actions), honest Stop failure, health/events status
  passthrough. (File also contains concurrent `evidencePreview` — below.)
- `dashboard/resources/views/live/show.blade.php` — poller timeout/guard/
  independence/stop-on-stopped, stop-button protection. (Also contains
  concurrent evidence panel wiring.)
- `dashboard/tests/Feature/LiveHealthPollingFixTest.php` — new (10 tests).
- `docs/LIVE_MONITORING_HEALTH_POLLING_FIX.md` — this document.

Concurrent work found in the tree during the audit, **preserved,
formatted (ruff/black) and verified, not reverted**:

- `ai-service/app/api/live.py`, `ai-service/app/live/session.py` —
  live evidence capture + evidence file endpoint.
- `ai-service/tests/test_live_stop_events_evidence.py` — new.
- `dashboard/app/Services/AiServiceClient.php` — `getLiveEvidenceFile`,
  retry `throw=false`.
- `dashboard/app/Services/LiveSessionSyncService.php` — evidence sync.
- `dashboard/routes/web.php` — `live.evidence` route.
- `dashboard/tests/Feature/LiveMonitoringHotfixTest.php` — evidence tests.
- `dashboard/resources/views/live/show.blade.php` — evidence panel
  (`updateEvidencePanel`, `evidenceImg`) + frame-fallback timeout.

Explicitly **excluded** from the commit (concurrent/untracked, preserved
as-is): `ai_classroom.sql` (modified dump), `ai_classroom_fresh.sql`,
`ai-service/diag_fastapi_live.py`, `dashboard/diag_audit.php`,
`dashboard/diag_session.php`. No DB reset, no records deleted; validation
sessions (jobs 39–43) remain in the database as cancelled/stopped with
their metrics.

## Remaining limitations

- Do **not** serve the dashboard with `php artisan serve` for live
  monitoring on Windows (cause 1). Use Apache :8000 as configured above.
- FastAPI live sessions are in-memory: restarting `:8001` invalidates old
  session URLs (now truthful 404s). Restart only with no active session.
- Runtime evidence creation and person/phone event generation need a
  person in front of the camera to exercise live; code paths are
  unit-tested, live fetch NOT TESTED in this validation.
- Fullscreen enter/exit was not exercised in headless Chrome (requires a
  real user gesture/display); DOM logic is covered by the PHP suite and
  size switching was browser-verified. Stop-while-fullscreen: the stop
  form remains in the header inside the fullscreen container and the
  poller exits fullscreen on `monitoring_stopped` (existing JS).
- DSHOW device returned the static camera-off placeholder during
  automated runs (known device/driver behaviour, see prior docs) —
  check privacy shutter/camera app if a person should be visible.
- `preview_frames_emitted` counter inconsistency in browser sessions
  (above); use generated/sequence + rendered frames as delivery proof.
- A concurrent pytest process was observed hung at exit during the audit
  (not started by this session; left alone). Laravel queue worker was
  not running at the end (stopped before the audit); restart with
  `php artisan queue:work` if recorded-job queue processing is needed.
- Temp Apache instance (above) must be stopped before restarting the
  main XAMPP Apache, or :8000 will conflict until then.

## Component verdicts

| Component | Verdict |
|---|---|
| FastAPI general health | PASS |
| Session-specific health (fresh process) | PASS |
| Laravel health proxy (Apache :8000) | PASS |
| Browser polling (Chrome UAT, no console errors) | PASS |
| Live metrics (frames/FPS/latency/quality/encode) | PASS |
| Stop Monitoring (incl. duplicate, camera release, DB sync) | PASS |
| Detection counters YOLO/MediaPipe (user session + code/tests) | PARTIAL (no person during automated runs) |
| Event generation/sync | PARTIAL (pipeline proven in user sessions; 0 qualifying events in validation windows = correct) |
| Evidence generation/sync/preview | PARTIAL (code+tests PASS; live creation NOT TESTED — no qualifying event) |
| Preview quality switching | PASS |
| Preview size switching | PASS (browser) |
| Fullscreen | NOT TESTED (headless; logic tested in PHP suite) |
| Recorded analysis regression | PASS (380-test suite incl. recorded tests) |
| Restart / 2-min sustained runtime | PASS |
