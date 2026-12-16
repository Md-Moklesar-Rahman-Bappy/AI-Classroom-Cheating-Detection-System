## [0.9.11] - 2026-12-16
### Fixed
- Live webcam inference restored: fixed broken torchvision/torch CPU env causing Ultralytics warmup import crash (`operator torchvision::nms does not exist`) which made every live detect fail (`frames_captured` up, `frames_processed` 0, preview never emitted). Added targeted CPU warmup workaround in `ai-service/app/detection/yolo_detector.py`; added stage diagnostics and exception trace logging in `ai-service/app/live/session.py`; regression tests in `ai-service/tests/test_detector.py`. Running FastAPI must be restarted to load fixed code.
### Validation (honest)
- Real DSHOW webcam runtime verified after restart: frames captured/processed/preview sequence increased, person detections observed, stop/restart released camera. Browser visual authenticated live-monitoring check is PARTIAL/BLOCKED (Chrome login smoke passed via Playwright; no credentials for authenticated live UI). Torch/torchvision permanent package compatibility remains BLOCKED (no local wheels/controlled reinstall). MediaPipe live accuracy remains BLOCKED (no consenting-participant ground truth). See `docs/LIVE_INFERENCE_ERROR_ROOT_CAUSE_FIX.md`, `docs/BROWSER_LIVE_PREVIEW_VALIDATION.md`, `docs/TORCHVISION_COMPATIBILITY_VALIDATION.md`, `docs/MEDIAPIPE_LIVE_ACCURACY_EVALUATION.md`.

## [0.9.10] - 2026-12-13
### Fixed (final real-world validation: durability, async, recovery, middleware)
- AI-service recorded jobs are now durable and asynchronous: SQLite write-through store (`JOB_STORE_PATH`, default `storage/jobs.db`, WAL, singleton registry, identity-cache semantics preserved), correlation/dashboard keys persisted before ack, `JOB_PROCESSING_MODE=async` background dispatch (with `sync` rollback switch), and startup recovery that re-enqueues interrupted jobs and fails jobs whose input vanished (`JOB_RECOVERY_ON_STARTUP`). Laravel's worker now waits across poll budgets (`job_submission_waiting`, delayed re-dispatch) instead of false-completing after an async ack. Events remain in-memory (documented limitation). Tests: `test_durable_jobs_async.py` (3), `AnalysisJobAsyncWaitingTest` (2).
- Missing recorded videos can now be recovered in place: checksum-verified (or exact-size for legacy records, with checksum backfill) replacement through `GET video-assets/{id}/recover` + `POST video-assets/{id}/replace-file` (system_admin/exam_admin), atomic write to the original stored path, audited, linked jobs/evidence preserved. Dev assets 4-7 recovered at runtime from hash/size-identical surviving copies. Tests: `VideoAssetRecoveryTest` (6).
- `bootstrap/app.php`: `$middleware->use()` replaced the framework global stack and dropped `ConvertEmptyStringsToNull`/`TrimStrings`, breaking empty-string nullable-integer form fields (live start without a camera -> SQLSTATE 22007). Switched to `$middleware->append()`; runtime-verified.
- Idempotent-duplicate ack returned the request correlation id instead of the stored mapping, so the ack could not be resolved by by-correlation; now returns the stored correlation id. Affected tests use per-run unique dashboard ids and are rerun-safe against a persistent store.
### Verification (exact, 2026-12-13)
- Laravel: **341 passed (1439 assertions)**. Python: **31/31 files pass individually** (fresh isolated `JOB_STORE_PATH` per file; monolithic run not claimed). Black clean; Ruff/Pint findings only in concurrent live-preview WIP files (unmodified here). Vite build OK; 131 routes.
- Runtime: two Laravel live start/preview/stop cycles over HTTP (preview ~14.8 FPS through the proxy, jobs 31/32 synced cancelled, camera released and restart OK); recorded job 34 completed end-to-end (270 frames, 90 processed, ~21 s, 9 events + 9 evidence synced, report 200); job record/metrics survive an AI-service restart (events endpoint 0 after restart = known limitation). Live subject/pose accuracy BLOCKED (near-black webcam frames); browser-visual UAT NOT TESTED; no accuracy claimed without ground truth. Details: `docs/FINAL_REAL_WORLD_VALIDATION.md`, `docs/RECORDED_END_TO_END_VALIDATION.md`, `docs/FASTAPI_DURABLE_JOBS_DESIGN.md`, `docs/RESEARCH_EVALUATION_PROTOCOL.md`.

## [0.9.9] - 2026-12-13
### Fixed (master audit: submission reliability, preprocessing, live robustness, authorization)
- Recorded-job submissions are now idempotent and reconcilable: AI service persists `correlation_id`/`dashboard_job_id` before processing, looks duplicates up by those keys (the old lookup keyed by dashboard id against the remote-id repository and could never match), and exposes `GET /api/v1/jobs/by-correlation/{id}`. Laravel tracks `QUEUED → SUBMITTING → SUBMITTED | FAILED | SUBMISSION_UNKNOWN` (new migration), claims submissions atomically, treats timeouts/lost acks as UNKNOWN and reconciles by correlation id instead of double-submitting or marking failed, and only definitive 4xx rejections are FAILED. Sync no longer overwrites submission state with `SYNC_ERROR`. New `RemoteJobReconciler`, policy actions, and job-detail UI for Reconcile / Retry Submission (same local job + correlation). Tests: `AnalysisJobSubmissionSyncTest` (18), `test_job_idempotency_reconciliation.py` (3).
- Recorded-path preprocessing is now aspect-preserving letterbox into 640×360 instead of a force-resize squash (16:9 unchanged; portrait/4:3 geometry preserved). Tests: `test_letterbox_preprocess.py` (7).
- Live start failures after the AI service accepted a session now stop the orphaned remote session instead of permanently holding the single-source slot/camera (`LiveController::stopOrphanedAiSession`); regression test added and the existing start test strengthened (it previously passed through the FK-failure path).
- Branded error pages no longer throw a secondary 500 for guests (`Auth::user()->roles` on null in the layout footer → null-safe access). Regression-tested fail-before/pass-after (`ErrorPageRenderingTest`, 3 tests).
- Write authorization: `exam-rooms`/`exam-sessions`/`camera-sources`/`model-versions` mutations + restores are role-guarded (`role:` middleware); reads unchanged. Previously any verified user could mutate these. Tests: `ResourceWriteAuthorizationTest` (4).
### Verification (exact, 2026-12-13)
- Laravel: **319 passed (1329 assertions)** monolithic (baseline 293 at `0866121`). Python: **259 collected, 29/29 files pass individually** (monolithic run still not claimed on this CPU host; pre-existing live-file interference). Ruff/Black/Pint clean on changed files; Vite build OK.
- Runtime: two full Laravel live cycles (jobs 25/26) cancelled/stopped and synced; unattended job 24 stopped through Laravel and synced (1515 frames, metrics imported); MJPEG bytes verified via AI service and Laravel proxy; reconciliation endpoint live-probed (404 for unknown correlation); reports confirmed free of standalone `0%`. Caveats: webcam frames were near-black during probes, so subject detection/pose accuracy is **NOT TESTED**; exclusive camera-busy could not be reproduced on this DSHOW driver (concurrent open succeeds, degraded). Details: `docs/MASTER_PROJECT_AUDIT.md`, `docs/LIVE_WEBCAM_RUNTIME_VALIDATION.md`, `docs/END_TO_END_TEST_REPORT.md`, `docs/SECURITY_AUDIT.md`.

## [0.9.8] - 2026-12-10
### Fixed (live monitoring pipeline and live reports)
- Camera capture: `WebcamInput` now tries Windows backends DSHOW→MSMF→ANY and only reports opened after a real frame is probed; safe error codes `camera_busy` / `camera_unavailable` / `camera_no_frames` / `camera_invalid_index`; transient read failures tolerated with monotonic timestamps; webcam identifiers validated as non-negative indexes (Python + Laravel). A session no longer shows `monitoring` before frames arrive.
- MJPEG preview: AI generator emits only real JPEG parts with `Content-Length` (no placeholder frames), correct multipart content type and no-cache headers, terminates on stop/failure; Laravel `proxyLivePreview()` streams chunk-by-chunk instead of buffering with `body()`, with upstream 401/404/409/422 mapping and disconnect handling.
- Live health: diagnostics expose `camera_opened`, `capture_running`, `frames_captured`, `frames_processed`, `last_frame_timestamp`, `last_frame_age_seconds`, `processing_fps`, `preview_fps`, `inference_status`, `safe_error_code`, camera backend/index, started/stopped timestamps, and derived `display_status` (Connecting / Camera Active / Frames Receiving / AI Processing / Preview Unavailable / Camera Busy / Disconnected / Stopped). Values are measured only (0 frames ⇒ fps 0.0, null last frame).
- Live job status: `live_stream` jobs display **Monitoring** (or Stopped/Failed), never `0%`; recorded-job percent progress unchanged. Dashboard live page uses an indeterminate activity bar and honest error hints.
- Live metrics sync: new `LiveSessionSyncService` persists health snapshots to `remote_output_metadata`, upserts `ProcessingMetric`, and imports live events deduped by `remote_event_id` on stop/cancel/sync/job-detail; `SyncAnalysisJob` and job sync/cancel branch to live endpoints instead of the recorded-jobs API.
- Live reports: source-aware HTML/PDF presentation (session, camera source with credentials redacted, monitoring status, started/stopped, duration, frames captured/processed, processing/preview FPS, latency, last frame, events, evidence, human reviews) with explicit unavailable reasons instead of null blanks; zero-event sessions state no events were recorded. Disclaimer corrected: AI-generated observations require human review; where review decisions exist they are recorded with an audit trail; no academic misconduct determination is made automatically; reports without decisions no longer claim all decisions were reviewed.
### Verification (exact, 2026-12-10)
- Python: `test_live_monitoring_hotfix.py` 12 passed; `test_live.py` 16 passed; `test_inputs.py` + `test_detector.py` 8 passed; `test_live_finally_fix.py` 5 passed combined (flake-hardened for the honest connecting state). Ruff clean, Black applied to changed files.
- Laravel: full suite **293 passed (1198 assertions)**; `LiveMonitoringHotfixTest` 13 passed incl. recorded-report regression; `LiveModeTest` + `ReportsIndexTest` 27 passed. Pint applied to changed PHP files.
- Runtime (actual All-in-One webcam #0, DSHOW): 50 captured / 50 processed, ~6.1 processing FPS, ~74 ms latency, real 4247-byte MJPEG part, 0 events (empty room), stop releases camera (immediate re-open read a 640×480 frame). No browser screenshot through Apache was taken; MJPEG bytes and Laravel streaming proxy are test-verified. Details: `docs/LIVE_MONITORING_REPORT_AUDIT.md`, `docs/LIVE_MONITORING_RUNTIME_VALIDATION.md`.

## [0.9.7] - 2026-12-10
### Fixed (MediaPipe head-pose runtime validation)
- Provisioned the official MediaPipe Face Landmarker model (Google `mediapipe-models` GCS, float16 bundle; size 3758596, MD5 `b0e7274907a1644404fef66b28dd6d85`, SHA-256 `64184e22…9ff`, cross-checked byte-identical against the litert-community copy linked from Google's docs) into gitignored `ai-service/models/` via new `scripts/provision_mediapipe_model.py` (HTTPS host-allowlisted download with size/MD5/SHA-256 verification, `--check-only`/`--force`). Configured `MEDIAPIPE_FACE_MODEL_PATH` (local gitignored `.env` + documented in `.env.example`); estimator loads under mediapipe 1.0.1 and requirements now pin `mediapipe>=1.0.1,<2.0.0`.
- Runtime probe: added `--start-frame` segment seeking and a per-track fallback so geometric-v1 can be probed (it previously crashed on missing `estimate_for_tracks`). `detect_faces` no longer silently swallows Tasks-API failures (logs once) and accepts both `facial_transformation_matrixes`/`_matrices` spellings.
- Measured on authorized recorded footage (no ground truth, no accuracy claimed): classroom teacher-facing segment hybrid-v1 ROI detection 9.39%, valid orientation 9.39%, B2×1, 15.01 FPS / 57.6 ms mean vs geometric-v1 0% detected ROI, no B1/B2/B3, 26.35 FPS / 30.5 ms; portrait close-up native landmarker 196/196 face frames (forward 176, left 20) but pipeline 640×360 squish resize drops it to 2/56 matched (letterbox identified as future work). Full results: `docs/MEDIAPIPE_RUNTIME_VALIDATION.md`.
### Verification (exact, 2026-12-10)
- Python: **237 passed** across all 26 test files in batches (incl. 13 new `test_mediapipe_runtime_validation.py` tests; real-model tests run on this host, skip cleanly unprovisioned). Monolithic run exceeds host limits and the two live files hang combined in one process (pre-existing, verified with MediaPipe disabled; each passes per-file). Ruff clean, Black clean (92 files).

## [0.9.6] - 2026-12-10
### Added (unified Review Center)
- Unified Review Center at GET /reviews (reviews.index): one human-review workspace over existing IncidentGroup/DetectionEvent/ReviewDecision data with six tabs - Smart Review Queue (default: pending high+medium), Pending Reviews, Reviewed Incidents, Needs Further Review, Review History (append-only decisions) and All Incidents (incl. low/diagnostic). Incident grouping and AI detection logic untouched; no duplicated incidents, no deleted/overwritten decisions. See docs/UNIFIED_REVIEW_CENTER.md.
- Incident detail page gains a Human Review card (per-event confirm-suspicious / dismiss-as-normal / needs-further-review + notes, prior decisions, evidence preview); recording a decision re-syncs the parent incident derived review_status and audits decision + review_decision_id + incident_group_id.
- Added IncidentGroupPolicy (view: all five roles; review: reviewer/system_admin/exam_admin) enforced via role middleware + policy in ReviewCenterController; decision POST gained role middleware as defense-in-depth. Event detail no longer renders the decision form to read-only roles (invigilator/auditor).
- Sidebar Detection & Review now reads Events / Review Center / Evidence; legacy GET /incidents routes preserved unchanged for backward compatibility.
### Verification (exact, 2026-12-10)
- Laravel: **280 passed (1130 assertions)** incl. new UnifiedReviewCenterTest (14 tests); Pint --test on changed files passed; composer validate valid; Vite build succeeded.

## [0.9.5] - 2026-12-10
### Fixed (final remaining-work audit)
- VideoAsset integrity: added exception-safe physical-file helpers with re-upload guidance; analysis-job edit/retry now block missing-file assets (create already failed closed), forms disable missing assets, listings hide analysis actions for missing files, and new uploads record SHA-256 checksums. Pre-existing dev assets 4 and 5 remain preserved but require re-upload; they were not fabricated or deleted.
- Remote recovery: `ProcessAnalysisJob` now resumes already-submitted remote jobs before local-file validation, polls with bounded rescheduling while processing, preserves correlation IDs and terminal states, and syncs completed remote results idempotently without resubmission. Added `RemoteJobRecoveryTest` (10 tests).
- AI-service security: wired token authentication to all seven recorded-jobs endpoints (previously defined but never called) and made recorded/live APIs fail closed in production when the token is missing/default. Added `test_jobs_auth.py` (4 tests).
- Reports: added genuine-PDF regression coverage asserting `application/pdf` MIME type and `%PDF-` signature bytes.
- Deprecations/lint: migrated Pydantic `Config` to `ConfigDict`/`SettingsConfigDict` and FastAPI startup to lifespan; fixed generator/head-validation script lint errors.
### Verification (exact, 2026-12-10)
- Runtime: local AnalysisJob 19 completed end-to-end (16 s processing span, 8.55 FPS, 2 S3 events, 2 low-priority incidents, 4 checksum-verified evidence items, metrics persisted); simulated worker interruption resumed the same remote job with no duplicates.
- Laravel: **266 passed (1061 assertions)** on current HEAD plus this change set; targeted recovery/report rerun **20 passed**.
- Python: **224 passed** in this change-set scope in batches (220 baseline + 4 auth); 237 in the dirty worktree including a concurrent session’s MediaPipe tests. Monolithic completion not claimed.
- Ruff/Black (92 files)/Pint/Composer strict/PHP syntax/Vite build/routes/migrations pass; AI health OK. MediaPipe measured 0 faces on 20 sampled classroom frames (unvalidated on this footage); real-data evaluation remains BLOCKED. Classification: Research Prototype, not production-ready. See `docs/FINAL_REMAINING_WORK_AUDIT.md`.

## [0.9.4] - 2026-12-10
### Fixed (head orientation hotfix)
- Head ROI estimation: `geometric_head_estimate()` now assigns quality based on person bbox size (medium/high for large boxes, was always low) and supports face bbox refinement for detected faces without pose. Estimates remain `validated=False` (correct: never a detection).
- MediaPipe threshold: `min_face_width_px` lowered from 40 to 24 (matches Haar), allowing smaller faces to produce valid yaw/pitch/roll instead of uncertain/low.
- Hybrid source attribution: MediaPipe faces without pose matrix now correctly marked `detected_face` (was incorrectly `detected_haar`). Accurate `insufficient_reason` strings.
- Geometric estimator: uses ROI quality from `geometric_head_estimate()` for consistent measurement quality.
- **Root cause**: Without MediaPipe `face_landmarker.task` provisioned, system falls back to Haar (no yaw/pitch) → all observations "uncertain" → B1/B2 never fire. This is correct behavior (no guessing direction without data), but requires model provisioning for production B1/B2 detection. See `docs/HEAD_ORIENTATION_ROOT_CAUSE.md`, `docs/HEAD_ROI_EVALUATION.md`, `docs/HEAD_POSE_RUNTIME_REPORT.md`.
### Verification
- Python: **29 passed** in `test_head_orientation_hotfix.py` (16 scenarios from brief), **11 passed** in `test_final_stability.py`, **13 passed** in `test_tracking_orientation.py`. Runtime validation script `ai-service/scripts/head_orientation_runtime_validation.py` confirms MediaPipe path produces B1/B2 events (100% detection rate synthetic), geometric fallback correctly insufficient.

## [0.9.3] - 2026-12-09
### Fixed (final stability verification)
- Temporal events: seconds-based cooldown/absence/min-support-duration equivalents (FPS- and frame-skip-invariant, frame thresholds remain the fallback), absence tick vs source-frame vs seconds accounting separated, supporting observations count only the triggering reliable state, static tall person box can no longer be labelled backward, D3 emits one episode event with the highest-confidence person as primary bbox, and track generation propagates to events/API.
- Head pose: default method is now `hybrid-v1` via a single factory for recorded and live modes — MediaPipe detected face (corrected ZYX decomposition) → Haar detected ROI (uncertain, no yaw claim) → explicitly unvalidated dashed geometric estimate; exclusive face-to-track association; renderer/evidence annotator draw detected (solid) vs estimated (dashed) ROIs. No accuracy claimed: the runtime probe is blocked on this host (no real video present).
- Evidence sync: idempotence keyed by new `detection_events.remote_event_id` (migration 2026_12_09_000002) instead of the local PK; a `processing` job with a `remote_job_id` resumes and syncs instead of dead-ending; multiple evidence items per event (S3/B4 trigger + last-detected) are all imported with integrity status; `rule_score` no longer copies detector confidence; `SyncAnalysisJob` failures are logged; playback streaming resolves `video_assets/{stored_filename}` (was a nonexistent `stored_path`).
- Incident grouping: interleaved A-B-A episodes no longer split (most-recent group per event-type/track key is considered).
### Verification (exact, 2026-12-09, resume pass)
- Python: **220 passed** across five batches covering all 24 test files (single monolithic run exceeds the tool timeout on this host). Laravel: **247 passed (919 assertions)**, incl. new `FinalStabilityTest` (4 tests). Ruff clean on `ai-service/`, Black clean (88 files), Pint clean on changed files, `composer validate` valid, `npm run build` OK. Runtime: AI `/api/v1/health` ok with model loaded, dashboard `/` and `/login` HTTP 200; head-pose probe blocked (no real video on host). Details: `docs/FINAL_STABILITY_AUDIT.md`, `docs/TEMPORAL_EVENT_STABILITY_AUDIT.md`, `docs/HEAD_POSE_TRACKING_STABILITY_AUDIT.md`, `docs/EVIDENCE_SYNC_STABILITY_AUDIT.md`, `docs/INCIDENT_REVIEW_STABILITY_AUDIT.md`, `docs/FINAL_STABILITY_TEST_REPORT.md`.

## [0.9.2] - 2026-12-09
### Fixed (critical Trash hotfix)
- `GET /trash` HTTP 500 (`BadMethodCallException: Call to undefined method App\Models\ReviewDecision::event()`, TrashController linked-count for trashed AnalysisJobs): `ReviewDecision` had no Eloquent relationships despite the `detection_event_id` FK. Added `event()`/`detectionEvent()`, `session()`/`examSession()`, `reviewer()` to the model (controller unchanged; all other Trash relations/FK filters audited against migrations). Existing human review decisions are preserved through soft delete/restore, and permanent deletion of jobs/events/evidence remains restricted so review history cannot be destroyed via Trash. Regression suite `TrashReviewDecisionRelationshipTest` (12 tests) added; full Laravel suite 247 passed (919 assertions), Pint clean on changed files, `npm run build` OK, runtime `GET /trash` HTTP 200 as system_admin on the dev DB (incl. the pre-existing port-8000 server after resetting the shared Windows OPcache, `validate_timestamps=0` — restart dev servers after model changes on this box). Details: `docs/TRASH_REVIEW_RELATIONSHIP_FIX.md`. No migration/data change; `migrate:fresh` not used.

## [0.9.1] - 2026-12-09
### Fixed (final integration pass)
- Login protection: `LoginProtectionService` crashed on first failed login (`Undefined array key "count"` — empty cache array defaulted without keys) and reported pairs/IPs blocked while still counting (block-checks compared a counter array against a timestamp). Cache arrays are now normalized with defaults, block checks require a numeric timestamp, and pair/IP cache keys + security-event rows use the constructor-supplied client IP (previously the current request's IP, which made admin unblock-pair target the wrong pair). Dead `trustedClientIp()` removed.
- Security Center: `unblockPair` route passed no parameters to a controller requiring `$email, $ip` (HTTP 500 on every unblock); it now reads `email`/`ip` from the request with validation. Security index view referenced nonexistent `email`/`ip`/`reason` columns (now `normalized_email`/`normalized_ip`/`event_type`), and `layouts/app` now supports both Breeze `$slot` and `@section('content')` usage (was `Undefined variable $slot`).
- Frontend build: migrated Tailwind from v3-style config to the installed v4.3.3 integration (`@tailwindcss/vite` plugin in `vite.config.js`, `@import "tailwindcss"` + `@plugin "@tailwindcss/forms"` + `@theme` font in `app.css`, PostCSS keeps only autoprefixer, obsolete `tailwind.config.js` removed). Bootstrap dashboard styling unchanged. `npm run build` passes (CSS 37.62 kB).
- Tests repaired to match current contracts (no tests deleted): SecurityCenter/BulkDelete use the app's custom role assignment (`roles()->sync()`, seeded `system_admin`) instead of a nonexistent `users.role` column; BulkDeleteReproTest now builds real fixtures under `RefreshDatabase`; EvidenceImportDeterministicTest follows the production submit flow (mocked `createRecordedJob`, array `config`) instead of presetting `remote_job_id`.
- Applied Pint formatting (33 files), Black formatting (5 Python files), and Ruff autofixes (import sorting/unused imports).
### Verification (exact, 2026-12-09)
- Laravel: `php artisan test` — **231 passed, 0 failed** (800 assertions). Previously 185 passed / 13 failed.
- Python: **180 passed** across per-file runs (monolithic run exceeds 15 min tool limit; recorded-pipeline and live suites included). Ruff: all checks passed. Black: clean (82 files unchanged after formatting).
- Runtime (dev DB): analysis job 16 (video 4) completed 2026-12-09 with 35 events, 35 evidence, metrics, and 20 incident groups; `incidents:group 16` re-run is idempotent. `GET /playback/4`, `/incidents`, `/incidents?job_id=16`, `/incidents/1` all HTTP 200 as system_admin. AI service healthy (`/api/v1/health`: model loaded). A fresh re-analysis attempt (job 17) failed fast because video 4's file is no longer present under `storage/app/video_assets` — re-upload required before new analysis of that asset (see KNOWN_LIMITATIONS).

## [0.9.0] - 2026-12-09
### Fixed / Changed (corrective pipeline pass, see docs/AI_PIPELINE_CORRECTIVE_AUDIT.md)
- B4 Possible Seat Departure no longer fires from missing-track duration alone: requires configured seat ROI + established occupancy + observed departure; occlusion/camera-move/detector-failure block it; B4 is experimental and priority-capped at medium in Laravel. Track loss alone is diagnostic S3.
- D3 Multiple Persons: one informational episode event instead of repeated union-box events; individual person boxes (`person_bboxes`/`person_count`), dead IoU logic removed, `requires_review=false`.
- Tracking: stale (unmatched) tracks no longer feed orientation/temporal rules in recorded or live mode; deleted tracks archived and forgotten by all stateful rules; reassociations recorded in metrics.
- Temporal buffers reset after long gaps; event start frames use real first-observation frames under frame skipping.
- Playback fixed: events resolved via VideoAsset -> AnalysisJob -> DetectionEvent (was querying nonexistent `detection_events.video_asset_id`); defaults to latest completed job with a job selector; jobs never mixed.
- MediaPipe FaceLandmarker evaluated on real footage (~17.5 ms/frame CPU at 640x360, faces in 6.7% of sampled frames) and implemented opt-in as `mediapipe-headpose-v1`; geometric-v1 remains the default. No accuracy claimed without labeled ground truth.
### Added
- Laravel incident grouping (`incident_groups` + additive event columns, migration 2026_12_09_000001, no fresh/copy of existing data), `EventGroupingService`/`EvidenceQualityService`/`IncidentPriorityService`/`BestEvidenceSelector`, auto-grouping after sync plus `php artisan incidents:group`, and the Smart Incident Review Queue at `/incidents` (default: pending high+medium; D3 informational and S3 diagnostic stay low). Human decisions and raw events are preserved.
- Regression tests: Python corrective suite + Laravel IncidentGroupingTest (5 tests). Runtime-validated on an existing local video (13 events, 0 B4, D3 individual boxes visually confirmed).

## [0.8.1] - 2026-08-30
### Fixed
- Cross-service video transfer: Laravel now streams `video_assets/{stored_filename}` via `Storage::readStream`/`fopen` + multipart `file` (not path), FastAPI `POST /api/v1/jobs/recorded` now accepts `file` + `original_filename`/`mime_type`/`file_size`/`file_checksum`/`model_version`/`config`/`correlation_id`/`dashboard_job_id`, validates MIME/size/checksum/video readability via `VideoCapture`, generates safe `uuid+ext` in `ai_input` temp, returns `remote_job_id`, no path traversal, no trust in original filename, no arbitrary local path, correlation ID logging, temp cleanup, idempotency via `dashboard_job_id`/`correlation_id`, no absolute paths or credentials in responses/logs, stream closed in `finally` (success/failure), job state `pending->queued->processing->completed` with `started_at` on processing, `completed_at` only for completed/failed/cancelled, `remote_job_id` saved immediately, progress not invented
- UI defect: `analysis-jobs/show` and `reports/show`/`pdf` now show `Not started`/`Not completed`/`Not assigned`/`Not available`/`No remote job`/`No room assigned` instead of `?`
- Tests: 22 new cross-service integration tests with two distinct temp dirs (Laravel `storage/app/private` vs AI `ai_input`), plus 6 existing updated, all 133 dashboard + 22 AI cross-service + 16 live + 8 benchmark = 135+ tests pass
## [0.8.0] - 2026-08-30
### Added
- Low-resource performance benchmarking: reproducible `scripts/benchmark.py` with 6 recorded configs (640x360/480x270 x 1/3/5) + live 480x270/3, warm-up separate, measures 16 metrics (duration, frames, processed/skipped, calls, wall, FPS, latency p50, E2E, CPU, memory, GPU, dropped, events, output/evidence size) on synthetic 640x360 10fps 90f (no PII), hardware Ultra 7 155H 16c/22t 15.5GB, HP Optimized, yolo11n.pt 0ebbc80d, opencv 5.0.0/ultralytics 8.4.135/torch 2.13.0+cpu, all values actual execution (5.299s 16.98 FPS for 640x1 vs 1.092s 27.47 FPS for 480x3)
- Optimization evaluation (13 options individually): lower resolution (640?480 +62% FPS), frame skipping (every 3rd +64% FPS, every 5th +62% but more miss), ROI/pose/thread/queue/model-singleton/alert-only documented, before/after 640x1 16.98?480x3 27.47 FPS (+62%, -79% wall, -60% output) with preserved semantics
- Low-resource profile `low_resource` (480x270 every 3rd, 27.47 FPS, 1.092s, 25555 B, config_version low_resource_v1) selected evidence-based, ultra-low 480x5 (27.62 FPS, 0.652s) alternative, definitions real-time >=15 FPS, near-real-time 5-15, offline <5 (project), no "real time" claim without definition+measured
- Docs: BENCHMARK_REPORT, PERFORMANCE_TUNING, LOW_RESOURCE_PROFILE, BENCHMARK_REPRODUCTION, scripts/benchmark.py, research/experiments/benchmark_manifest.json, research/results/benchmark_results.json + low_resource_profile.json (sanitized, no C:\ or token), 8 tests (config, schema, zero-frame, failed source, metrics, comparison, sanitization, profile)
## [0.7.1] - 2026-08-30
### Fixed
- Model Version dropdown empty on Create Analysis Job: added `is_active` boolean to `model_versions` (migration 2026_08_30_144216), updated `ModelVersion` model with `is_active` cast and `scopeActive`, created `ModelVersionSeeder` for YOLO11 Nano (name YOLO11 Nano, version 1.0, checksum 0ebbc80d4a7680d14987a577cd21342b65ecfd94632bd9a8da63ae6417644ee1, is_active true), updated `DatabaseSeeder` to always seed ModelVersion, updated `AnalysisJobController@create` to use `ModelVersion::active()->get()`, ensure fresh install has at least one active model, added 5 tests (dropdown populated, active model available, job creation succeeds, fresh install, inactive not in dropdown) -> 99 tests
## [0.7.0] - 2026-08-30
### Added
- Live camera surveillance mode: verified local webcam (device 0, 640x480) and test stream (synthetic), EZVIZ CP1 Lite RTSP/ONVIF/HTTP unverified (documented, not assumed), single-source low-resource limit (409 if already monitoring)
- Source abstraction: CameraSourceConfig (source_type, identifier, timeout, reconnect 1-30s bounded, frame_timeout 3s), WebcamInput, RtspStreamInput, TestStreamInput, health last-frame timestamp, stop token, guaranteed release, 9 source states (unconfigured/testing/connected/monitoring/reconnecting/degraded/disconnected/stopped/failed)
- Live processing: shared engine (YOLO11n detector, SimpleCentroidTracker, geometric-v1 orientation, TemporalEventEngine, renderer, evidence, metrics) with start/stop graceful shutdown, reconnect bounded delay, stale-frame detection, duplicate-alert suppression, live metrics (FPS, latency, last_frame_time, reconnect_count), incident evidence, annotated 320x180 preview (not full-res)
- Dashboard delivery: evaluated MJPEG vs WebSocket vs SSE vs polling ? chose MJPEG (320x180 multipart) + polling fallback (health/events every 2s), separate preview from alert metadata
- Live UI: camera name, connection/monitoring/session, annotated preview (320x180), processing FPS, alert latency, last frame time, recent events, evidence preview, start/stop controls, degraded/offline warning, credentials never displayed
- Live API: POST /api/v1/live/start, POST /api/v1/live/{id}/stop (idempotent), GET /health, GET /events, GET /preview (MJPEG), with auth, duplicate start 409, audit start/stop, stop clean release, abnormal termination recorded
- Tests: 16 AI service (webcam/test, invalid URL, auth, timeout, interruption, stale, stop during reconnect, duplicate, repeated stop, event, evidence, unauthorized, credential redaction, cleanup, crash) + 17 dashboard (webcam/test, invalid, auth, timeout, interruption, stale, stop, duplicate, repeated, event, evidence, unauthorized, preview, redaction, cleanup, crash, recovery) -> 94 dashboard + 16 AI = 110 total
- Docs: LIVE_SURVEILLANCE_MODE, CAMERA_SETUP, STREAMING_ARCHITECTURE, LIVE_MODE_TEST_REPORT, EZVIZ_CP1_LITE_COMPATIBILITY; updated README, ARCHITECTURE, THREAT_MODEL, SECURITY, TROUBLESHOOTING, CHANGELOG, risk register; EZVIZ live marked unverified, recorded fully operational
## [0.6.0] - 2026-08-30
### Added
- AI service integration: typed AiServiceClient (base URL, token, timeout 10s, retry safe GET only, correlation ID X-Correlation-Id, secret redaction, health check), no synchronous AI processing (ProcessAnalysisJob queued, timeout 600)
- Job workflow: upload validated video (MIME/size, uuid storage, outside public, temp cleanup), create dashboard job (pending) with duplicate prevention (5 min window), submit to AI service via multipart, store remote_job_id, poll getJob every 2s (30 attempts), sync progress (not invented), import events idempotently, link evidence via protected copy (ai-service/evidence -> storage/app/evidence), handle failed/cancelled/duplicate/retry, safe retry (new job)
- Status UI: Pending/Queued/Processing/Cancelling/Cancelled/Failed/Completed with badge text+color, progress bar (remote_progress), processed frames, started/completed, failure sanitized, retry/cancel/sync/report actions, config/model version display, metrics
- Event sync: deduplication via event_id or idempotent key (job+track+type+start_frame), preserve timestamp, track ID, event type, machine evidence, model/config version, review_status
- Evidence delivery: Laravel-controlled protected copy (storage outside public, Storage::disk local, evidence/{job_id}/{event_id}.jpg, checksum, no absolute path, auth+role+path traversal check, audited)
- Human review: reviewer can select confirmed_suspicious/dismissed_normal/needs_further_review with note, creates ReviewDecision append-only, updates DetectionEvent, audit logged
- Reporting: authorized report with exam session, source mode, job, model version, config, events, human review, metrics, disclaimer "AI-generated alerts indicate observable events that require human review. An alert is not proof of academic misconduct." (HTML/PDF)
- Tests: 16 new integration tests (e2e, invalid upload, AI down/timeout/auth, duplicate, job failure/cancellation/retry, event duplicate, unauthorized evidence/report, reviewer decision, audit, safe error, no secret) -> total 65 passed
# Changelog

## [0.5.0] - 2026-08-30
### Added
- Laravel 12.68.0 dashboard foundation (PHP 8.2.12, MySQL 10.4.32 MariaDB, Node 24.14.0, npm 11.17.0) with Breeze 2.4.2 Blade, Vite 7.3, Bootstrap 5.3, Chart.js, DataTables native
- Auth: login/logout/password-reset/email-verification, rate limiting (throttle:5), session regeneration, strong password (8+ letters numbers symbols), no public registration, production-safe seeders (local/testing only)
- Roles: system_admin, exam_admin, invigilator, reviewer, auditor with RoleMiddleware, server-side policies, authorization matrix
- 15 modules: Dashboard overview (stats), Exam Rooms CRUD, Exam Sessions CRUD, Camera Sources (encrypted placeholders), Video Assets (upload validation), Analysis Jobs, Detection Events (filter), Evidence (protected, not in public), Review Decisions (confirm/dismiss), Model Versions, Metrics (Chart.js), Audit Logs, Users/Roles, Settings, Help with AI notice
- Database: 16 tables (roles, permissions, pivot, exam_rooms, exam_sessions, camera_sources, video_assets, analysis_jobs, model_versions, detection_events, event_evidence, review_decisions, processing_metrics, audit_logs, retention_actions) with FKs, indexes, encrypted credentials, safe serialization, factories
- Evidence protection: storage outside public, authorized controller with role + safe path, audited access, no user-supplied path, traversal blocked
- Audit logging: AuditHelper logs room/session/camera/video/job/event/review/model/user actions with actor, IP, result, metadata
- Design System: color tokens, typography, spacing, borders, shadows, buttons, forms, tables, badges, alerts, empty/loading/error, responsive, focus, AI notice (text+color)
- Tests: 24 new Pest tests (login, rate limiting, session, password reset, roles, unauthorized, room/session/camera/video/job/event/evidence/review/auditor/model/audit/seeder/csrf/validation/direct URL/password/evidence) + Breeze 25 = 49 passed
- Docs: DESIGN_SYSTEM, UI_COMPONENTS, DASHBOARD_ARCHITECTURE, AUTHORIZATION_MATRIX, DATABASE_IMPLEMENTATION, INSTALLATION_WINDOWS, LOCAL_DEVELOPMENT, DASHBOARD_TEST_REPORT

## [0.4.0] - 2026-08-30
### Added
- Anonymous tracking: Tracker interface + SimpleCentroidTracker (temporary IDs, no embeddings, max_distance 80, max_missing 10)
- Orientation: GeometricOrientationEstimator (geometric-v1) with typed OrientationObservation (track_id, timestamp, orientation_state forward/left/right/backward/uncertain/unavailable, quality, geometry, landmark_count, insufficient_reason, method_version)
- Temporal engine: 5 rules (RepeatedLookingLeft/Right, LookingBackward, LeavingSeat, InsufficientEvidence) with BehaviorConfig (window 15, min_supporting 8, max_missing 4, min_duration 10, cooldown 45, leaving_absence 30, config_version v1) recorded per job, explainable output, cooldown/duplicate suppression, track-loss handling
- Visualization: Green/Amber/Red/Blue/Gray (normal/accumulating/suspicious/phone/insufficient) with anonymous track ID + observed state + duration/q
- Docs: ORIENTATION_METHOD_EVALUATION, TRACKING_DESIGN, ORIENTATION_METHOD, TEMPORAL_EVENT_RULES, BEHAVIOR_EVENT_LIMITATIONS, PHASE_4_TEST_REPORT; updated EVENT_TAXONOMY, EVIDENCE_FORMAT
- 13 new tests for tracking/orientation/temporal fixtures (stable forward, brief/repeated left/right, backward, missing landmarks, occlusion, track switching/reappearance, seat departure, cooldown, concurrent tracks, insufficient)

## [0.3.0] - 2026-08-30
### Added
- Recorded video analysis pipeline: AnalysisJob lifecycle (pending/queued/processing/cancelling/cancelled/failed/completed), state machine, RecordedAnalysisService, upload safety (MIME/size/traversal/temp cleanup), output metadata, progress, cancellation, retry, metrics
- Mobile Phone Detected event with cooldown (30 frames) and duplicate suppression, requires_review=true, evidence manager (limited JPG snapshots with checksum, retention status)
- FastAPI jobs endpoints: POST /jobs/recorded, GET /jobs/{id}, POST /jobs/{id}/cancel, POST /jobs/{id}/retry, GET /jobs/{id}/events, GET /jobs/{id}/metrics
- CLI `app.cli` with --input/--output-dir/--model-path/--imgsz/--frame-interval/--conf/--device/--enable-evidence/--json validation
- Docs: RECORDED_VIDEO_MODE, ANALYSIS_JOB_LIFECYCLE, EVIDENCE_FORMAT, RECORDED_MODE_TEST_REPORT
- 26 new tests (valid e2e, invalid/empty, cancellation, retry, state transition, detector/writer/evidence failure, suppression, cooldown, no detections, person/phone, traversal, upload validation, temp cleanup, metrics, API lifecycle, CLI)

## [0.2.0] - 2026-08-30
### Added
- ai-service shared foundation: config, inputs (recorded/webcam/rtsp/test), scheduler, yolo detector, renderer, metrics, health/version
- Typed DetectionResult, secret-redaction logging, resource cleanup
- 17 tests (config, logging, inputs, detector, render, metrics, api)
- Docs: PHASE_2_IMPLEMENTATION, MODEL_BASELINE, VIDEO_IO_VALIDATION, KNOWN_LIMITATIONS

### Fixed
- ruff import order, black formatting

## [0.1.0] - 2026-08-30
### Added
- Phase 1 architecture docs (15 docs), AGPL compliance, THIRD_PARTY_NOTICES
- Phase 0 audit docs, requirements.txt pinned






## Reports & Trash (2026-12-09)
- Reports sidebar now opens the dedicated Reports Index (GET /reports, reports.index) listing reportable analysis jobs with summary cards, search/filter/pagination; job-scoped Events/Evidence links; report detail gains Print/All Reports. See docs/REPORTS_MODULE_AUDIT.md and docs/REPORTS_DASHBOARD_DESIGN.md.
- Trash redesigned as a unified, searchable, paginated table with guarded restore (parent/linked/physical-file checks) and restricted permanent deletion (only unlinked rooms/cameras). See docs/TRASH_MODULE_AUDIT.md and docs/TRASH_MANAGEMENT_DESIGN.md.

## [Unreleased] - 2026-12-10 — Dashboard UX, Help Site Map, Trash Workflow
### Added
- Interactive Help Center **System Site Map**: grouped Overview / Exam Management / Monitoring / Detection & Review / Analytics / Administration / Support; links rendered only when the named route exists and the user's role/policy allows it; current module highlighted (`aria-current="page"`); searchable via existing help search; Bootstrap accordion for mobile/keyboard.
- Help **Glossary** (10 terms) and **Your Role Shortcuts** for the signed-in user's role(s).

### Changed
- Sidebar, footer and user dropdown hide unauthorized modules (Live, Evidence, Trash, Reports, Audit Logs, Video/Automated jobs, Users) instead of showing 403 dead-ends; added missing **Incidents** link; active links carry `aria-current`. Users link now matches the `system_admin` route middleware (no `UserPolicy` exists).
- Trash: restore/permanent blockers categorised (missing_file, parent_deleted, missing_parent, linked_records, retention_restricted, protected_audit_history, eligible); permanent-deletion eligibility now checks actual live+trashed FK children for DetectionEvent/ModelVersion/User/ExamSession (previously blanket-blocked by type); force-delete row removal wrapped in a DB transaction. Videos, jobs and evidence remain always retained; foreign-key protection unchanged.
- Responsive: dashboard status cards full-width below `sm` (320px overflow), glossary table fixed layout, support-link wrapping, global `img/video{max-width:100%}`, wrapping pagination.

### Verified
- Browser (Edge/Playwright): 9 pages × 9 viewports, all 200, 0 page overflow, 0 console errors; mobile sidebar opens.
- New `DashboardUxSitemapTrashTest` (8 tests). See `docs/FINAL_DASHBOARD_QA_REPORT.md` for exact suite/build results.

