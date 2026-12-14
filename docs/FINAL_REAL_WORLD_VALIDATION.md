# Final Real-World Validation — 2026-12-13

Scope: final real-world validation of the AI Classroom Cheating Detection System
(Research Prototype) on branch `cleanup/production-readiness`, starting from the
master-audit baseline (HEAD `6e0218c`). Every claim below was exercised this
session; anything not exercised is marked **NOT TESTED** or **BLOCKED**. No
accuracy, precision, recall, or detection-quality number is claimed anywhere in
this document: the repository contains no labeled ground truth (see
`docs/RESEARCH_EVALUATION_PROTOCOL.md`).

Host: Windows All-in-One, Intel Core i5-14500 (14 cores / 20 threads), 7.7 GB RAM,
Python 3.14.0, PHP 8.2.12 (XAMPP), MySQL, FastAPI on 127.0.0.1:8001, Laravel on
127.0.0.1:8000 (single `artisan serve` + single `queue:work`).

## Baseline re-verification (Phase 1)

Before any edit, the master-audit baseline was re-run and held exactly:
Laravel **319 passed (1329 assertions)**; Python **259 collected, 29/29 files
pass individually**; Ruff/Black/Pint clean; Vite build OK.

## Webcam probe (Phase 2) — subject validation BLOCKED

Real DSHOW webcam #0 (stats-only probe, no frames stored): 640x480, ~13 FPS
capture, repeat start/stop and release OK. Concurrent second open succeeds
degraded on this driver, so the `camera_busy` path remains not reproducible
here. Frames were near-black (mean brightness ~6.6/255 on both attempts), i.e.
no detectable consenting subject was visible. Live subject detection and
head-pose accuracy are therefore **BLOCKED** (environment), not passed.

## Recorded-footage component validation (Phases 3–6)

Authorized repository test footage, sampled frames (no ground truth, so no
accuracy claim):

- Student-exam footage (1920x1080, 30 fps, 692 frames): person detected in
  60/60 sampled processed frames (max 6 persons); phone in 0 sampled frames;
  YOLO median latency ~55 ms (first-frame model load excluded); tracker
  produced 6 unique IDs with no fragmentation in the sampled window; MediaPipe
  face found in 10/284 letterboxed observations (3.5%, wide classroom angle —
  mostly backs of heads), valid-orientation rate 3.5%.
- Classroom E2E footage (720x1280 portrait, 270 frames): person in 60/60
  sampled frames (max 7); phone in 2 sampled frames; YOLO mean ~76 ms; 7 unique
  tracker IDs; MediaPipe face 0/337 letterboxed and 0/6 native-res samples —
  this footage has no detectable faces (not a letterbox regression).
- Letterbox geometry verified (portrait 720x1280 -> scale 0.28125, pad_x 219,
  content 202x360; 16:9 degenerates to plain resize). `letterbox_params` is a
  method on `FrameScheduler`. Backward-gaze rule B3 exists
  (`LookingBackwardRule`); pitch-down observations intentionally have no event
  rule (documented, unchanged).

## Live runtime validation (Phase 7) — HTTP layer PASS

Through the real Laravel HTTP stack (seeded admin session, scripted requests):

- Login + `GET /live` 200; `POST /live/start` (webcam 0) -> monitoring session;
  health `monitoring/healthy`, processing ~14.6 FPS, preview ~14.6 FPS,
  latency ~69–88 ms, 0 dropped frames.
- MJPEG preview through the Laravel proxy: `multipart/x-mixed-replace;
  boundary=frame`, 516,096 bytes in 8.1 s, 120 JPEG SOI markers (~14.8 FPS).
  No frames were stored by the probe.
- Stop -> state `stopped`, counters retained post-stop; local jobs 31/32
  persisted as `cancelled` with remote ids matching; webcam released cleanly
  (uvicorn log) and a second start/stop cycle succeeded (restartability).
- A human-observed browser preview was **NOT TESTED** (no browser available in
  this environment); the byte stream, content type, and health counters above
  are the verified evidence.

Defect found and fixed during Phase 7: `POST /live/start` with an empty
`camera_source_id` failed with SQLSTATE 22007 (empty string into an integer
column under MySQL strict mode). Root cause: `dashboard/bootstrap/app.php` used
`$middleware->use([...])`, which replaces the framework's default global
middleware stack and silently drops `TrimStrings` and
`ConvertEmptyStringsToNull` (introduced with the trusted-proxy commit
`96aac18`). Fixed by switching to `$middleware->append([...])`; verified live
(empty camera id now starts monitoring, health healthy, clean stop). The full
Laravel suite passes with the fix (341 tests, below).

## Recorded E2E + missing-file recovery (Phases 8–9)

Detail in `docs/RECORDED_END_TO_END_VALIDATION.md`. Summary:

- Dev assets 4–7 were all soft-deleted with physically missing files. The
  original bytes survive in `ai-service/storage/` and are hash-identical to the
  recorded checksums (assets 6, 7) or byte-size-identical (assets 4, 5). All
  four were recovered **in place** through the new checksum/size-verified
  recovery endpoint (`GET /video-assets/{id}/recover`,
  `POST /video-assets/{id}/replace-file`, system_admin/exam_admin only);
  linked trashed jobs were left untouched, assets un-trashed, checksums
  backfilled for the two legacy records lacking one.
- New recorded job 34 (asset 6, 270 frames) ran end-to-end:
  Laravel submit -> queued -> FastAPI async ack -> background processing
  (90 processed frames, ~21 s wall including queueing) -> Laravel sync.
  Result: `completed`, 9 detection events + 9 evidence records + processing
  metrics imported, job and report pages render HTTP 200.
- Durability: after restarting uvicorn, `GET /jobs/by-correlation/{id}` still
  resolves the completed job and metrics remain available. The events endpoint
  returns 0 events after restart (events remain in-memory in the AI service) —
  known residual limitation; Laravel had already synced the 9 events, so
  user-visible data is intact. See `docs/FASTAPI_DURABLE_JOBS_DESIGN.md`.

## Reports / security / performance spot checks (Phases 12–14)

- Reports: recorded report page for job 34 renders (HTTP 200, ~35 KB); report
  blades contain no accuracy percentages for live sessions and no misleading
  standalone `0%` (consistent with the master audit).
- Security spot checks: public self-registration remains enabled but new
  accounts receive **no role**, and all privileged routes are behind
  `role:` middleware (fail-closed 403 for role-less users). The FastAPI debug
  endpoint `POST /api/v1/debug/analyze-local` is gated to development
  (`403` otherwise); note `ENVIRONMENT` defaults to `development`, so
  production deployments must set `ENVIRONMENT=production` (which also makes
  the jobs API fail closed with 503 when no service token is configured).
  Recovery routes are role-guarded in addition to the resource policy.
- Performance on this host: live ~13–14.6 FPS processing/preview, 69–88 ms
  processing latency; recorded YOLO median 55–76 ms/frame depending on footage;
  job 34 processed 90 frames within a 21 s submit-to-completed wall time.

## Final test runs (Phase 15)

- Laravel: **341 passed (1439 assertions)**, 91.57 s (319 baseline + 8 new
  recovery/async tests + 14 from the concurrent live-preview work).
- Python: **31/31 files pass individually** (259 baseline tests + new durable
  jobs/async tests + concurrent live-preview tests), fresh isolated
  `JOB_STORE_PATH` per file. Two files initially failed in a shared-store loop
  (fixed dashboard ids colliding across runs + an idempotent-ack echo defect);
  both fixed and proven rerun-safe against the same polluted DB (2 consecutive
  passes). Monolithic single-process run still **not claimed** (pre-existing
  live-file interference on this host).
- Black clean (92 files). Ruff: 1 finding, in the concurrent session's
  `test_live_preview_stability.py` import block (auto-fixable; not edited
  here). Pint: fails only on the concurrent session's
  `app/Services/AiServiceClient.php` formatting (not edited here). Vite build
  OK; `view:cache` OK; 131 routes.

## Acceptance summary

| Area | Verdict |
|---|---|
| Baseline regression | PASS |
| Webcam capture/release/restart | PASS |
| Live subject/pose detection | BLOCKED (near-black frames, no subject) |
| Live preview bytes via Laravel proxy | PASS |
| Live start/stop + DB sync (HTTP) | PASS |
| Browser visual UAT | NOT TESTED (no browser tool) |
| Recorded pipeline (YOLO/tracking/MediaPipe components) | PASS (functional; no accuracy w/o GT) |
| Recorded E2E job lifecycle | PASS |
| Missing-file recovery endpoint | PASS (runtime-verified on assets 4–7) |
| Durable job records across AI restart | PASS |
| Events across AI restart | PARTIAL (in-memory; synced copy survives in Laravel) |
| Async processing + Laravel waiting behaviour | PASS |
| Test suites / lints / build | PASS (2 lint findings in concurrent WIP files, reported) |

Classification remains **Research Prototype — not production-ready**.
