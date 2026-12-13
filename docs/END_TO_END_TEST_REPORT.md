# End-to-End Test Report — Master Audit 2026-12-13

## Environments

- Host: Windows All-in-One (XAMPP: PHP 8.2, MySQL; Apache on :80; Laravel dev server :8000; AI service :8001), Python 3.14, Node 22, Composer 2.8 (versions as inventoried at audit start).
- CPU-only inference (Ultra-class host, torch CPU build). All FPS/latency figures are from this host and these runs only.

## Automated suites

### Laravel (monolithic `php artisan test`)

**319 passed (1329 assertions)** in a single run. Baseline at starting HEAD (`0866121`) was 293 passed (1198 assertions). Delta explained exactly:

| Test file | Tests |
|---|---|
| `AnalysisJobSubmissionSyncTest` (new) | 18 |
| `LiveModeTest` (+1 regression, 1 strengthened) | 18 total |
| `ErrorPageRenderingTest` (new) | 3 |
| `ResourceWriteAuthorizationTest` (new) | 4 |
| **Total** | **312 → 319 with the two newest files** (293 baseline + 1 + 18 + 3 + 4 = 319) |

Intermediate verifications during the pass: full suite 312 passed after the submission-reliability change set; affected files re-run individually after Pint and after the route-guard change (69 tests across `DashboardFoundationTest`, `RoleAssignmentTest`, `EventEvidenceManagementTest`, `RecordedWorkflowTest`, `HelpCenterTest` — all passed).

### Python (per-file runner)

**259 tests collected across 29 files; 29/29 files pass when run individually** (`pytest <file> -q` per file, 240 s timeout each). New coverage: `test_letterbox_preprocess.py` (7) + `test_job_idempotency_reconciliation.py` (3) = 10 passed.

A single monolithic `pytest` run is **not** claimed: on this CPU host it exceeds practical timeouts, and `test_live.py` + `test_live_finally_fix.py` interfere when combined in one process (pre-existing, documented in `docs/KNOWN_LIMITATIONS.md`). No test was skipped for slowness.

### Static checks

- Ruff: clean (`app/` + new tests). Black `--check`: clean (7 changed files unchanged).
- Pint `--test`: clean on all changed PHP files (2 files auto-fixed: route indentation, test imports).
- Vite production build: OK (62 modules).
- Blade compiles implicitly via the full feature suite and the runtime page sweep.

## Runtime verification matrix

| Flow | Evidence | Verdict |
|---|---|---|
| Guest access control | `/dashboard`, `/reports`, `/live`, `/audit-logs`, `/users`, `/evidence` all redirect guests to `/login` | ✅ PASS |
| Admin login (seeded) | HTTP login → `/dashboard`, session works across pages | ✅ PASS |
| Frontend page sweep (admin) | 26 pages (dashboard, rooms, sessions, cameras, video assets, jobs + create, reports, events, incidents, reviews, evidence, model versions, audit logs, users, trash, live, metrics, settings, help, all create forms) returned 200 with content; referenced CSS/JS assets 200. `/analysis-jobs/1` and `/analysis-jobs/1/report` correctly 404 (id not found/trashed) | ✅ PASS |
| Live start → health → preview → stop → DB sync (Laravel) | Jobs 23, 24, 25, 26 full lifecycle; metrics/events/metadata synced to DB and metrics table; camera released | ✅ PASS |
| MJPEG preview bytes | AI service and Laravel proxy: `multipart/x-mixed-replace; boundary=frame`, real JFIF parts, `Content-Length` per part | ✅ PASS |
| Repeated start/stop | 2 consecutive Laravel cycles + direct-API recovery start; no slot leak | ✅ PASS |
| Recorded-job submission idempotency/reconciliation | 18 Laravel + 3 Python tests (duplicate submission returns existing remote job; lost-ack recovery by correlation; atomic claim; UNKNOWN handling) + live endpoint probe (`404 Job not found` for unknown correlation on running server) | ✅ PASS (test-level + endpoint probe; full queue-driven recorded E2E not re-run this pass — covered by existing suite and prior 2026-12-10 runtime) |
| Error pages | Guest/auth unknown URLs: proper branded 404 (was secondary 500 for guests); regression test proven fail-before/pass-after | ✅ PASS |
| Write authorization | Role-less/auditor writes → 403; invigilator session-create allowed; exam_admin writes allowed (tests) | ✅ PASS |
| Live reports `0%` | No standalone `0%`/`width:0%` on reports/jobs/dashboard; live rows show Monitoring/Stopped | ✅ PASS |
| MediaPipe on real frames | Estimator available; `detect_faces`/`estimate_for_tracks` executed on real webcam frames; no-face fallback correct. **No subject in frame (near-black frames) → pose accuracy NOT TESTED** | ⚠️ PARTIAL |
| YOLO on real frames | Detector executed on raw/letterboxed/squished real frames; 0 detections (empty scene). Subject detection accuracy NOT TESTED this pass | ⚠️ PARTIAL |
| Camera-busy (exclusive lock) | DSHOW driver allowed concurrent open (degraded ~1 FPS capture); exclusive `camera_busy` path NOT REPRODUCED at runtime (unit-covered) | ❌ NOT REPRODUCED (environment) |
| Human review workflow | Covered by existing feature tests (312-suite includes ReviewCenter/Incident tests); no new runtime UI drive this pass | ⚠️ PARTIAL (test-level) |
| RTSP/EZVIZ camera | No device/credentials available | 🚫 NOT TESTED |
| Browser visual preview (Apache/production host) | Byte-level proxy verified; no human-observed browser screenshot taken | ⚠️ PARTIAL |

## Measured performance (this host, this pass — no generalisation claimed)

- Live processing: ≈8.4–22 FPS depending on system load during probes; latency ≈29–77 ms (`latency_ms` from live health).
- Direct recovery session: 13.8 processing FPS over 4 s. Job 26 sync: 13.92 FPS, 28.9 ms.
- YOLO letterboxed 640×360 inference after warm-up: ~79 ms/frame in-process probe.
- Contended camera (two DSHOW consumers): capture degraded to ~1 FPS for the second consumer.

## Classification

All changes are regression-tested and the suites above are green. The system remains a **Research Prototype**: subject-present detection/pose accuracy, recorded E2E re-drive, browser-on-Apache UAT, RTSP hardware, and production hardening (see `docs/SECURITY_AUDIT.md` addendum and `docs/RELEASE_CHECKLIST.md`) are still open. No accuracy, precision, recall, or F1 is claimed anywhere (no labeled ground truth exists).
