# Known Limitations

## 2026-12-16 live inference/browser/torch/mediapipe validation addendum
- **Live inference root cause (fixed):** Broken `torchvision==0.28.0+cpu` / `torch==2.13.0+cpu` runtime in the active Python 3.14 env caused Ultralytics warmup to fail (`operator torchvision::nms does not exist`), making every live `detect()` fail (`frames_captured` increased, `frames_processed` stayed 0). Fixed with a targeted CPU warmup workaround in `ai-service/app/detection/yolo_detector.py`; the running FastAPI service must be restarted to pick up code.
- **Torch/torchvision permanent compatibility:** NOT permanently resolved by package reinstall. Isolated venv probe created (`C:\Users\risin\AppData\Local\Temp\opencode\torchcompat-venv`) but no local wheels/network install used; compatible official wheel pair not installed/validated in this run. Keep workaround until a compatible pair is validated in an isolated env.
- **Browser visual preview:** PARTIAL/BLOCKED. Chrome login page smoke passed (Playwright, no console errors). Authenticated Live Monitoring browser visual (video/bbox/track/ROI/FPS UI/fullscreen/30s-5min soak) NOT TESTED due unavailable credentials without DB mutation. Service-side real-webcam preview generation was verified (frames processed/preview sequence/person detections increased; stop/restart released camera).
- **MediaPipe live accuracy:** BLOCKED. Model initializes (`hybrid-v1`) and pipeline runs, but no consenting-participant ground-truth evaluation was performed; no precision/recall/F1/angular-error claims.

## Final validation updates (2026-12-13)
- Recorded-job records are now durable across AI-service restarts (SQLite `JOB_STORE_PATH`, default `storage/jobs.db`) and processing is asynchronous (`JOB_PROCESSING_MODE=async`, `sync` restores legacy behaviour). See `docs/FASTAPI_DURABLE_JOBS_DESIGN.md`. **Events/behavior buffers remain in-memory**: after an AI-service restart a completed job's record and metrics survive but `GET /jobs/{id}/events` returns 0 events; anything Laravel already synced is unaffected. Persisting events is future work.
- Tests must isolate the job store (`JOB_STORE_PATH` to a fresh temp file per run/file): the store now persists across runs by design, and suites written against a per-process empty store must not share one file across runs. Two suites were updated to per-run unique dashboard ids (2026-12-13) and are rerun-safe.
- `dashboard/bootstrap/app.php` previously replaced the default global middleware stack via `$middleware->use()`, dropping `TrimStrings`/`ConvertEmptyStringsToNull`; empty-string form fields for nullable integer columns (e.g. no-camera live start) failed with SQLSTATE 22007. Fixed 2026-12-13 to `$middleware->append()` and runtime-verified.
- The idempotent-duplicate ack in `POST /jobs/recorded` previously echoed the request correlation id instead of the stored one; fixed to return the stored mapping so acknowledgements always resolve via by-correlation.
- Live subject/head-pose validation remains environment-BLOCKED on the AiO host (webcam frames near-black during probes; no detectable subject). Browser-visual preview UAT remains NOT TESTED in this environment (HTTP/MJPEG-proxy bytes verified instead).
- `ENVIRONMENT` defaults to `development` in the AI service: the debug endpoint is enabled by default and the jobs API token check is lenient. Production deployments MUST set `ENVIRONMENT=production` (jobs API then fails closed 503 without a configured token) and run uvicorn bound appropriately.
- Public self-registration remains enabled; new accounts have no role until an administrator assigns one, and role-guarded routes deny them (fail-closed). Registration should be disabled or gated for any non-development deployment.

## Live monitoring (2026-12-10 hotfix)
- Live metrics are only as available as the AI session: if a live job is stopped while the AI service is unreachable, the report honestly shows "not synced / Unavailable" with the recorded reason instead of numbers. Use Sync Status after the AI service recovers; sessions are in-memory in the AI service, so an AI-service restart loses unsynced counters/events.
- The live events endpoint returns the most recent 20 events for dashboard polling; `LiveSessionSyncService` imports those. Very long sessions with >20 events between syncs can miss earlier events in the local report (polling/sync during the session imports incrementally because imports dedupe by remote event id).
- Preview FPS is windowed from actual emitted parts and reads 0.0 until at least 2 parts have been emitted to a consumer; it is not the camera's nominal FPS.
- First-frame latency on this host was several seconds (DSHOW open + estimator build); during warm-up the dashboard now truthfully shows connecting/frames-receiving/preview-unavailable rather than healthy monitoring.
- MJPEG bytes and the Laravel streaming proxy are verified by automated tests and an endpoint-level runtime run; a human-observed browser preview through Apache on the production host is still recommended before release use.
- `progress_percent` remains 0 in the database for live jobs (column default, not null-able); all live presentations ignore it and show Monitoring/runtime counters instead. Do not reintroduce percent rendering for `live_stream`.
- Simultaneous camera use by browsers/Teams/Zoom can still block the webcam; the UI now surfaces `camera_busy`/`camera_no_frames` with remediation text, but the operator must close other camera apps and restart monitoring.

## Phase 2
- No tracking (ByteTrack/DeepSORT in Phase 4)
- No behavior events (looking left/right/back, leaving seat) and no temporal rules until Phase 4
- Phone detection only if COCO pretrained YOLO identifies class 67; not fine-tuned
- No Laravel dashboard (Phase 5)
- No GPU; CPU-only inference on i5-14500, 8GB RAM; FPS not yet benchmarked
- RTSP input is placeholder with validation but not tested against EZVIZ CP1 Lite (unverified stream capability)
- Debug endpoint `/debug/analyze-local` dev-only, restricted roots; not a production API
- Pydantic class-based Config and FastAPI on_event deprecation warnings (non-blocking, to be migrated in Phase 3)
- Model checksum `0ebbc80d...` is local; may vary per download; verify per install

## Phase 3
- InMemory repositories (no persistence across restarts); suitable for development only
- Synchronous processing (no background queue/worker); job completes within request
- No tracking/ByteTrack, no temporal behavior rules beyond phone cooldown 30
- Person detection via COCO YOLO only; not fine-tuned for classroom
- Validated on Python 3.14.3, Ultra 7 155H 16c/22t 16GB RAM, torch 2.13.0+cpu, fastapi 0.141.1; FPS not benchmarked vs low-resource profile (Phase 8)
- Evidence JPG only; no video clip 증거; retention active only
- Bearer token check is configurable but not enforced in tests beyond 401 path; hardening in Phase 9

## Phase 4
- Tracking is SimpleCentroid (80px/10 frames), not ByteTrack/DeepSORT; ID switch on crossing/occlusion >10 frames
- Orientation is geometric-v1 (bbox delta/aspect), not MediaPipe/YOLO-pose; coarse, backward via aspect proxy
- Leaving seat is proxy (track missing 30 frames), not true seat ROI; marked partially implemented
- No facial recognition, no embeddings; track IDs temporary per job
- Validated on Python 3.14.3, torch 2.13.0+cpu; geometric <1ms, YOLO 1.29s/frame CPU; no invented FPS
- Evidence best frame only, no clip yet; behavior events require_review=True

## Hardware
- 8GB RAM insufficient for large models; process-every-3 required (Phase 3 now validated on 16GB, still uses every-N)
- 512GB SSD shared for OS, models, videos, evidence; storage/ evidence dirs auto-created

## Privacy
- No facial recognition/bio storage; evidence incident-only limited to phone events pending Phase 4+

## Current integration (2026-12-09, branch cleanup/production-readiness)
- Dev database assets `video_assets.id=4` and `id=5` are marked `valid` but have no physical file under private storage (`video_assets/{stored_filename}`): historical linked records remain intact, but new analysis/edit/retry for those assets is blocked until the videos are re-uploaded. Do not delete the rows or mark them valid by fiat to hide this. (Supersedes the earlier asset-4-only wording.)
- `ProcessAnalysisJob` no longer dead-ends on an existing `remote_job_id`: it resumes polling/sync without resubmitting, preserves correlation IDs and terminal states, and reschedules bounded polling while the remote job is still processing (see the `remote_event_id` bullet below and `docs/FINAL_REMAINING_WORK_AUDIT.md`).
- Python suite: all 237 tests pass in batches covering all 26 test files (2026-12-10, see `docs/MEDIAPIPE_RUNTIME_VALIDATION.md`), but a single monolithic `pytest` run exceeds the tool timeout on this CPU-only host (recorded/live video-processing tests dominate), and `test_live.py` + `test_live_finally_fix.py` hang on the last test when run in one process (pre-existing cross-file session leak, verified identical with MediaPipe disabled — run live files per-file). No test is skipped for slowness.
- Head pose default is `hybrid-v1` (MediaPipe detected face when provisioned → Haar detected ROI with uncertain state → unvalidated geometric estimate). No accuracy is claimed without labeled ground truth. The official MediaPipe model is now provisioned locally and measured on real footage (2026-12-10): face ROI detection is camera-angle dependent (3.5% of sampled native frames on the wide classroom video showing students' backs; 196/196 on a facing-camera portrait close-up at native resolution), so MediaPipe remains unvalidated for representative classroom distance/small faces and the hybrid fallback must remain. See `docs/MEDIAPIPE_RUNTIME_VALIDATION.md`.
- `ProcessAnalysisJob` now resumes sync for a `processing` job that already has `remote_job_id` (fetch remote result, handle cancelled/failed/processing, then import idempotently by `remote_event_id`) instead of returning early, as the earlier bullet above described. Fresh submissions still cannot duplicate a remote submission.
- Authorization is role-based only (custom `roles()` relation, not Spatie): `User::assignRole()` does not exist; assign via `roles()->sync([...])` with seeded role rows.
- Report download uses DomPDF when installed (verified genuine PDF here) and otherwise falls back to an honestly labelled HTML download — see Reports & Trash below.

## Head Orientation (2026-12-10 hotfix)
- **MediaPipe model required for B1/B2**: Without `face_landmarker.task` provisioned, system falls back to Haar (head bbox only, no yaw/pitch) → all observations "uncertain" → B1/B2 events never fire. This is correct (no direction guessing without data). Provision model in `ai-service/models/face_landmarker.task` or set `MEDIAPIPE_FACE_MODEL_PATH` env var for production head orientation detection. See `docs/HEAD_ORIENTATION_ROOT_CAUSE.md`.
- **Geometric fallback quality**: After hotfix, quality reflects person bbox size (medium/high for large boxes). Still `validated=False`, source `estimated_geometric`, drawn dashed. Never supports left/right claims in hybrid mode.
- **Face width threshold**: MediaPipe `min_face_width_px` lowered 40→24 (2026-12-10). Faces <24px still rejected as uncertain/low.
- **Source attribution**: MediaPipe faces without pose matrix now correctly marked `detected_face` (was `detected_haar`). Rendering solid blue either way; metadata accurate for debugging.
- **No accuracy claims**: Precision/recall/F1 not measured (no labeled ground truth). Real-footage runtime was measured 2026-12-10 (ROI/valid-orientation rates, B1/B2/B3 counts, FPS/latency for hybrid-v1 vs geometric-v1) — see `docs/MEDIAPIPE_RUNTIME_VALIDATION.md`. Two measured limitations: (1) portrait sources are broken by the fixed 640×360 pipeline resize (landmarker finds 0 faces squashed vs 196/196 native; letterbox resize is future work); (2) while MediaPipe is available there is no per-frame Haar fallback — unmatched tracks use the unvalidated geometric estimate at `uncertain`.

## Reports & Trash
- DomPDF is installed in this environment and genuine PDF output is regression-verified (`application/pdf` + `%PDF-` signature). Installations without the package fall back to an HTML attachment (labelled Download, not PDF); HTML must never be called PDF.
- Trash permanent deletion is intentionally restricted to unlinked exam rooms/camera sources; records tied to jobs/evidence/reviews are preserved. No deleted_by column exists, so Trash shows Deleted By as '�'.
- Authorization is role-based only; there is no per-session ownership scoping in the schema.

## Dashboard UX / Trash (2026-12-10)
- Trash permanent deletion is now **evidence-based per record**, superseding the blanket wording above: unlinked leaf DetectionEvents (no evidence/reviews/incident group), ModelVersions (no jobs/events), ExamSessions (no linked records) and Users (no created/uploaded/reviewed records) are eligible for system-admin force-delete; VideoAssets, AnalysisJobs and EventEvidence remain **always retained**. Restore of a VideoAsset whose physical file is missing stays blocked ("Missing physical file") — re-upload is required; missing files are never auto-restored.
- The briefed "73 deleted records" state was **not present** in the dev DB at audit time (1 trashed VideoAsset). Category mapping for that pattern is documented in `docs/TRASH_RESTRICTION_EXPLANATION.md`.
- **Dev-server OPcache pitfall**: XAMPP Windows OPcache (`validate_timestamps=Off`) serves stale classes/views to long-running `php artisan serve` processes (observed as a false `/video-assets` 500 after model edits). Restart the dev server after changing models, or enable timestamp revalidation locally. Not a production-code defect.
- Accessibility is aligned in practice (labels, focus, ARIA on sitemap/accordion, text+colour status) but **no formal WCAG certification or screen-reader lab testing** was performed. Browser responsive validation used the seeded local admin account; other roles were covered by feature tests, not separate browser sessions.
- Report PDF download depends on DomPDF being installed (installed and verified here; see above); playback overlay tracks remain fixture-based (`storage/app/playback/{id}/tracks.json`).

## Final remaining-work audit (2026-12-10)
- **Classification:** Research Prototype — not production-ready. Production gates remain: release-candidate browser UAT, production token/environment configuration, queue supervision, storage linking/capacity, backup/restore rehearsal, monitoring/alerting, log retention, rollback, and institutional approval.
- **Missing files:** dev assets 4 and 5 require operator re-upload before new analysis. The system now blocks create/edit/retry analysis paths for missing physical files instead of dispatching doomed work.
- **Head pose:** MediaPipe initialized fast locally but detected 0 faces on 20 sampled representative classroom frames; treat MediaPipe head pose as unvalidated on this footage. No accuracy/precision/recall/F1 claimed.
- **Live cameras:** EZVIZ compatibility remains unverified without device/credentials. No completed live webcam session is claimed by the final audit.
- **Research data:** real-participant evaluation remains BLOCKED pending approved consent, labeled data, and ground truth. Synthetic results must not be presented as participant results.
- **Testing:** full Laravel suite passes (266) on current HEAD plus the audit change set. Python evidence is batched (224 change-set scope); a monolithic `pytest` completion is not claimed on this CPU-only host. Loose repository-root debug scripts retain pre-existing Ruff debt outside the AI-service CI scope.
- **Security:** production deployments must set a strong non-default AI-service token and `environment=production` (both APIs fail closed otherwise). The development sentinel is local-only.

## Master audit (2026-12-13)
- **Letterbox implemented (supersedes the "future work" note under Head Orientation above):** `FrameScheduler.preprocess()` now aspect-preservingly letterboxes into 640×360 for the recorded path (16:9 unchanged). Live detection uses raw frames and is unaffected. No accuracy claim is added by this change.
- **Subject-present validation still missing:** on 2026-12-13 the webcam delivered near-black frames (mean ≈7/255), so YOLO/MediaPipe inference was exercised on real frames but no person/face was present; detection and pose accuracy remain **NOT TESTED** on the live webcam. Re-run with a subject in frame and adequate lighting before claiming anything. See `docs/LIVE_WEBCAM_RUNTIME_VALIDATION.md`.
- **Camera-busy is driver-dependent:** on this host's DSHOW driver a second concurrent open succeeded (degraded to ~1 FPS captured) instead of failing exclusively, so the `camera_busy` runtime path could not be reproduced here (unit-covered). The earlier bullet about browsers/Teams blocking the webcam remains possible on other configurations — treat busy behaviour as environment-specific, not guaranteed either way.
- **AI sessions/jobs are in-memory:** restarting the AI service loses live sessions and recorded-job state; Laravel rows then show stale `processing/monitoring` until synced/cancelled (legacy soft-deleted live job 21 from 2026-12-10 is an example). Production needs persistence or a startup reconciliation sweep.
- **Open self-registration:** anyone can register a role-less account (email verification required for staff pages). Mutating routes for rooms/sessions/cameras/model-versions are now role-guarded (2026-12-13), and analysis jobs/evidence already use policies, but read lists remain visible to verified role-less users. Disable registration or add approval before non-localhost deployment. See `docs/SECURITY_AUDIT.md` (2026-12-13 addendum).
- **Dev-server discipline:** run exactly one `php artisan serve` (two instances on :8000 wedge requests) and one `queue:work`; restart both after code changes (XAMPP OPcache `validate_timestamps=Off` serves stale classes/views to long-running processes). The dev server was found wedged twice during the audit for these reasons — operational, not application, defects.
- **`down` head-pose state has no event rule:** MediaPipe pitch-down observations exist, but no temporal behavior event consumes a "down" state (B3 is backward). Deliberately unchanged — do not invent an event type without separate validation.
- **Unattributable live start:** a live session (job 24) was found actively monitoring at audit start with only a Laravel `live_start` audit row as provenance. It was stopped through Laravel and synced; jobs 23/24 were then soft-deleted via the UI (recoverable in Trash). Audit-trail attribution for live starts records the session, not a richer actor trail — consider logging user agent/IP for live start/stop in future.

