# Master Project Audit — 2026-12-13

Branch: `cleanup/production-readiness` · Starting HEAD: `0866121 fix(live): resolve blank webcam preview and frame health reporting` (parent `0e07949`).
Classification unchanged: **Research Prototype — not production-ready.** This audit performed no push or tag. Note: mid-audit (2026-12-13 11:42 +0600) a concurrent session committed the group-1 change set as `f82f7e5 fix(jobs): repair AI submission and remote synchronization`; this audit inspected, tested, and runtime-verified that work but did not author that commit. Groups 2–5 below are this audit's uncommitted changes, committed separately.

## Scope and method

Full repository audit of the Laravel dashboard (`dashboard/`) and FastAPI AI service (`ai-service/`) on the Windows All-in-One host (XAMPP PHP/MySQL, Python 3.14, CPU inference). Method per the audit brief: inspect → reproduce → root-cause → minimal fix → regression test → automated tests → runtime verification with real bytes/frames → documentation → `git diff` review → grouped commits. House rules honoured: no fabricated results, no threshold lowering, no architecture changes, no data deletion, no facial recognition, no automatic misconduct conclusions.

The 2026-12-10 live-monitoring hotfix (`0e07949`/`0866121`) was already present in the tree at audit start; this pass verified it end-to-end and fixed the residual defects below instead of re-doing that work.

## Changes made (grouped)

### 1. Recorded-job submission reliability: idempotency + reconciliation

A recorded-job submission POST is processed synchronously by FastAPI, so the acknowledgement can arrive long after acceptance — or be lost entirely. The old code marked jobs `SUBMITTED`/`PROCESSING` *before* the HTTP call, had no submission tracking, could double-submit on retry, and its AI-side idempotency lookup keyed by dashboard id against a repository keyed by remote job id could never match (verified: `repo.get("42") is None` for an existing job).

- AI service (`app/jobs/models.py`, `repository.py`, `service.py`, `app/api/jobs.py`): `correlation_id`/`dashboard_job_id` persisted on the job *before* processing; idempotency lookup by correlation/dashboard id (`get_by_correlation_id`/`get_by_dashboard_job_id`); new authenticated `GET /api/v1/jobs/by-correlation/{correlation_id}` (404 = definitively absent); retry copies the keys.
- Laravel (`AnalysisJob` model constants + `submissionStatus()` legacy derivation, migration `2026_12_13_000000_add_submission_tracking_to_analysis_jobs`, `RemoteJobReconciler`, `ProcessAnalysisJob` atomic claim + outcome handling, `AnalysisJobController` sync/reconcile/retry-submission actions, `AnalysisJobPolicy::reconcile/retrySubmission`, `AiServiceClient::getJobByCorrelation`, job-detail Blade): submission states `QUEUED → SUBMITTING → SUBMITTED | FAILED | SUBMISSION_UNKNOWN`; stale-`SUBMITTING` grace 360 s (upload timeout is 300 s); fresh `SUBMITTING` is owned by a concurrent worker; timeouts/invalid acks become `SUBMISSION_UNKNOWN` and are reconciled by correlation id, never blindly resubmitted or marked failed; only a definitive 4xx rejection (400/401/404/413/422) is `FAILED`; late acks never resurrect cancelled/completed local jobs; sync no longer overwrites state with `SYNC_ERROR`.
- Tests: `dashboard/tests/Feature/AnalysisJobSubmissionSyncTest.php` (18 tests), `ai-service/tests/test_job_idempotency_reconciliation.py` (3 tests).

### 2. Aspect-preserving letterbox preprocessing (recorded path)

`FrameScheduler.preprocess()` force-resized every frame to 640×360, squishing portrait/4:3 footage and breaking detector/landmarker geometry (2026-12-10 measurement: portrait close-up 196/196 faces native vs 2/56 after squish). It now letterboxes (`letterbox_params()` in `ai-service/app/inputs/scheduler.py`): 16:9 sources degenerate to the previous plain resize; other aspects are scaled to fit and centred with padding, staying in the same 640×360 processed coordinate space so no downstream inverse mapping is needed. The live path (raw frames) is unaffected. Tests: `tests/test_letterbox_preprocess.py` (7 tests).

### 3. Live start: orphan AI-session cleanup

`LiveController@start` started the AI session, then created the local job with no compensation; any local failure orphaned the session, permanently occupying the single-source slot (and camera) with HTTP 409 on every retry. Both catch blocks now call `stopOrphanedAiSession()`. Regression test added; the pre-existing start test was strengthened to seed a `ModelVersion` and assert job creation (it previously passed through the very FK-failure path being fixed). `LiveModeTest`: 18 passed.

### 4. Error pages no longer throw a secondary 500 for guests

The bootstrap layout sidebar footer dereferenced `Auth::user()->roles` unguarded, so custom error pages (which extend the layout) blew up with `Attempt to read property "roles" on null` whenever no user was authenticated (observed in `laravel.log`, and reproduced: guest `/reports/1` and `/no-such-page-xyz` returned 500). Footer now uses null-safe `$navUser?->…` access. `tests/Feature/ErrorPageRenderingTest.php` (3 tests) fails on the old layout (2 failed) and passes after the fix; runtime probes confirm proper 404 pages for guest and authenticated users.

### 5. Write-authorization hardening for unguarded resources

`exam-rooms`, `exam-sessions`, `camera-sources`, and `model-versions` had no policies and no controller authorization, so any verified (including self-registered, role-less) user could create/update/delete them. Mutating verbs and restore are now role-guarded in `routes/web.php` (rooms/cameras/model-versions: `system_admin,exam_admin`; sessions: also `invigilator`; `video-assets` restore likewise, matching its delete policy). Read routes are unchanged (auditor index/edit expectations in existing tests still pass). Tests: `tests/Feature/ResourceWriteAuthorizationTest.php` (4 tests); affected existing suites re-run green (69 tests).

## Verification summary

| Check | Result |
|---|---|
| Laravel full suite (`php artisan test`, monolithic) | **319 passed (1329 assertions)** — baseline at HEAD was 293 |
| Python suite | **259 collected; 29/29 files pass individually** (per-file runner). New files: letterbox 7 + idempotency 3 = 10 passed. A single monolithic `pytest` run still does not complete on this CPU host (pre-existing; live files interfere in one process) — not claimed |
| Ruff / Black | Clean on all changed Python files (Black: 7 files unchanged) |
| Pint | Clean on all changed PHP files |
| Vite build | OK |
| Runtime (real webcam #0, DSHOW) | Two full Laravel start→preview→health→stop→DB-sync cycles (jobs 25/26); mystery job 24 stopped and synced (see `docs/LIVE_WEBCAM_RUNTIME_VALIDATION.md`); MJPEG bytes verified at AI service and through the Laravel proxy |

Details: `docs/END_TO_END_TEST_REPORT.md`, `docs/LIVE_WEBCAM_RUNTIME_VALIDATION.md`, `docs/SECURITY_AUDIT.md` (2026-12-13 addendum), `docs/KNOWN_LIMITATIONS.md` (2026-12-13 section).

## Runtime state notes (dev database, 2026-12-13)

- Live jobs 23 (`01872a1c…`) and 24 (`f4ea3801…`) completed the full lifecycle and synced (job 24: 1515 captured/processed, metrics row imported). Both were **soft-deleted at 11:30:57/11:31:00 local** shortly after stopping (recoverable from Trash; not deleted by this audit). Audit cycles created jobs 25/26, both cancelled/stopped and synced.
- The origin of job 24's start (11:28:04 local, via Laravel `live_start`) could not be attributed to a specific person/actor from available logs; it was treated as an unattended active session, stopped through Laravel, and verified synced. No data was fabricated or removed.
- Dev servers were restarted as **one** `artisan serve` + one `queue:work` (two competing `php -S` instances on :8000 were found wedging requests). Run a single instance; also restart after code changes because XAMPP OPcache can serve stale classes (see KNOWN_LIMITATIONS).
- Temporary probe scripts used during the audit were deleted, not committed. The two pre-existing untracked `.docx` files were left untouched.

## Residual limitations (summary)

Research Prototype only. Head-pose accuracy remains unmeasured (no labeled ground truth; on 2026-12-13 the webcam delivered near-black frames, so no subject was available — see runtime doc). Exclusive camera-busy behaviour could not be reproduced on this DSHOW driver (concurrent opens succeed, degraded). AI-service sessions/jobs are in-memory. Open self-registration still creates role-less accounts (writes are now guarded; see security addendum). Production gates from `docs/FINAL_REMAINING_WORK_AUDIT.md` remain open.
