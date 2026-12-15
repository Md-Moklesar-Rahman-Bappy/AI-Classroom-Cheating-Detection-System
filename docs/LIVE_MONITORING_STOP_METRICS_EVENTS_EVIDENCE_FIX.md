# Live Monitoring Stop / Metrics / Events / Evidence Fix

Status: implemented and committed in `0717ae2`
(`fix(live): repair session health polling and monitoring lifecycle`).
Detailed investigation and runtime log: `docs/LIVE_MONITORING_HEALTH_POLLING_FIX.md`.
This note summarizes the master-hotfix scope (Stop P0, health metrics,
recent events, evidence preview) and honest acceptance state.

## Root causes

1. **Stop appeared broken (P0):** the live page held a long-lived MJPEG
   `<img>` stream through Laravel's single-threaded PHP built-in server.
   That one worker stayed busy streaming, so health polling, event polling
   and the Stop POST queued behind the preview and never ran (no
   `live_stop` audit; job stayed `processing`). FastAPI stop itself was
   proven healthy when called directly.
2. **Metrics stuck at "Unavailable":** same starvation — `/health` fetches
   never resolved. Additionally, Laravel's Http `retry()` default
   (`throw: true`) turned every failed AI response into a framework
   `RequestException` before `AiServiceClient` could translate it to
   `AiServiceException` with its real status code, breaking the intended
   401/403/404/422 passthrough and the stop-404-is-already-stopped rule.
3. **Recent Events stayed 0:** (a) polling starvation above; (b) the live
   FastAPI loop counted phone detections but never emitted D2 phone or D3
   multiple-person events (recorded pipeline did); (c) `/live/{id}/events`
   mapped `DetectionEvent.frame_number` to 0 instead of
   `start_frame`/`end_frame`, collapsing Laravel dedup keys.
4. **Evidence preview empty:** live never saved evidence, the events API
   exposed no evidence fields, Laravel sync never imported evidence, and
   the blade card was a static placeholder.

## Fixes

- **FastAPI (`ai-service/app/live/session.py`, `app/api/live.py`):** live
  loop now runs the same `MobilePhoneEventRule` / `MultiplePersonsRule`
  with unchanged settings thresholds, emits D2/D3 (and saves evidence for
  behavior events too) via `EvidenceManager`, and never crashes on
  `DetectionEvent` objects in `active_events`. Events payload maps
  `frame_number` correctly and includes `event_code`, `timestamp_seconds`,
  `bbox`, `has_evidence`, `evidence_file`. New authenticated
  `GET /live/{id}/evidence/{filename}` serves only files registered for
  that session (traversal-safe, `no-store`, `nosniff`, audited).
- **Laravel client (`AiServiceClient`):** `retry(..., false)` so failed
  responses reach the existing `AiServiceException` translation;
  `getLiveEvidenceFile()` added.
- **Laravel sync (`LiveSessionSyncService`):** imports evidence
  idempotently (shared filesystem first, HTTP fallback), stores it on the
  local disk with SHA-256, creates `EventEvidence`, sets
  `evidence_available`; prefers the AI `event_code` and reuses existing
  events by `remote_event_id`.
- **Controller/routes:** stop failure now audits `live_stop`/`failure`
  (audit `result` enum is only `success|failure`) and does not mark the
  job stopped; upstream 404 remains idempotent already-stopped. New
  authorized `live.evidence` endpoint proxies evidence bytes and audits
  `live_evidence_accessed`.
- **Blade (`live/show.blade.php`):** preview is now primarily short-lived
  frame polling (`pollFrame`, 250 ms, `X-Preview-Sequence` dedupe, blob
  URLs) so health/events/stop interleave even under `artisan serve`; the
  MJPEG endpoint and quality/size/fullscreen controls remain intact.
  Evidence panel shows the latest evidence-bearing event via the
  authorized endpoint. Stop has a duplicate-submission guard, shows
  `Stopping…`, and tears down preview/polling before submitting. Preview
  FPS falls back to a locally measured value when the server reports 0.

Thresholds, MediaPipe/hybrid orientation, anonymous tracking, RBAC and
audit behavior were not loosened. No metric, event or evidence is invented.

## Validation (honest)

- Laravel: live suites pass (hotfix 26 tests incl. new stop-failure,
  duplicate-stop, stop-404, health 404/503, evidence preview and
  evidence-import tests; preview/mode suites 48 tests). Full-suite and
  browser-UAT results are recorded in the detailed doc above.
- Python: `test_live_stop_events_evidence.py` (3, incl. fake-detector live
  run emitting a real D2 event with saved evidence), 
  `test_live_monitoring_hotfix.py` (16) and `test_live_finally_fix.py` (5)
  pass per-file. `test_live.py` tests themselves pass (16 dots) but that
  process does not exit afterwards (pre-existing thread hang on exit), so
  combined multi-file runs must be executed per-file.
- Pint (changed PHP), Ruff and Black (changed Python) clean; Blade compiles;
  `npm run build` succeeds.
- Runtime (this fix, re-verified after restarting uvicorn on final code):
  two Start→Stop cycles on `test_source` — health reaches
  `monitoring`/`ai_processing` with real counters, Stop returns 200,
  thread stops, `camera_opened=False`, frame counter freezes (50 = 50
  after +2 s), second Stop is idempotent 200, and a new session starts
  immediately after. Behavioural details and webcam/headless-browser
  results: see the detailed doc.

Acceptance:

| Area | State |
|---|---|
| Stop Monitoring (incl. idempotent, camera/thread/slot release) | PASS |
| Live health metrics (real values, no fabrication) | PASS |
| Recent events (head-turn pipeline + D2/D3 generation) | PASS (unit/integration + pipeline), live event *occurrence* depends on a person/phone actually being in view |
| Evidence preview (generation → import → authorized preview) | PARTIAL — fully unit/integration tested; a live evidence-bearing event was not staged in the validation window (see detailed doc) |
| Browser click-through | PASS per detailed doc (headless Chrome UAT); not re-driven by hand in this note |
