# Known Limitations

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
- Dev database asset `video_assets.id=4` has no file under `storage/app/video_assets/` (storage was cleaned): its historical job 16 artifacts (35 events/evidence, 20 incident groups) remain intact and playback works, but a fresh analysis of that asset fails fast with "Video file not found" until the video is re-uploaded. Do not delete the asset row to hide this.
- `ProcessAnalysisJob` returns early when a job already has `remote_job_id` (duplicate-submission guard after marking the job `processing`). Production dispatch paths never preset `remote_job_id` (retries create a new job), so this only affects manually crafted rows; a resume-sync path is now implemented (see final bullet in this section).
- Python suite: all 220 tests pass in five batches covering all 24 test files, but a single monolithic `pytest` run exceeds the tool timeout on this CPU-only host (recorded/live video-processing tests dominate). No test is skipped for slowness.
- Head pose default is `hybrid-v1` (MediaPipe detected face when provisioned → Haar detected ROI with uncertain state → unvalidated geometric estimate). No accuracy is claimed without labeled ground truth, and the runtime probe (`ai-service/scripts/head_pose_runtime_probe.py`) is currently blocked on this host because no real video file is present (only 0-12 byte fixtures); re-upload a real authorized video before measuring real-footage rates. See `docs/HEAD_POSE_TRACKING_STABILITY_AUDIT.md`.
- `ProcessAnalysisJob` now resumes sync for a `processing` job that already has `remote_job_id` (fetch remote result, handle cancelled/failed/processing, then import idempotently by `remote_event_id`) instead of returning early, as the earlier bullet above described. Fresh submissions still cannot duplicate a remote submission.
- Authorization is role-based only (custom `roles()` relation, not Spatie): `User::assignRole()` does not exist; assign via `roles()->sync([...])` with seeded role rows.
- Report download falls back to HTML (DomPDF not installed) — see Reports & Trash below.

## Head Orientation (2026-12-10 hotfix)
- **MediaPipe model required for B1/B2**: Without `face_landmarker.task` provisioned, system falls back to Haar (head bbox only, no yaw/pitch) → all observations "uncertain" → B1/B2 events never fire. This is correct (no direction guessing without data). Provision model in `ai-service/models/face_landmarker.task` or set `MEDIAPIPE_FACE_MODEL_PATH` env var for production head orientation detection. See `docs/HEAD_ORIENTATION_ROOT_CAUSE.md`.
- **Geometric fallback quality**: After hotfix, quality reflects person bbox size (medium/high for large boxes). Still `validated=False`, source `estimated_geometric`, drawn dashed. Never supports left/right claims in hybrid mode.
- **Face width threshold**: MediaPipe `min_face_width_px` lowered 40→24 (2026-12-10). Faces <24px still rejected as uncertain/low.
- **Source attribution**: MediaPipe faces without pose matrix now correctly marked `detected_face` (was `detected_haar`). Rendering solid blue either way; metadata accurate for debugging.
- **No accuracy claims**: Precision/recall/F1 not measured (no labeled ground truth). Runtime validation uses synthetic data only. See `docs/HEAD_POSE_RUNTIME_REPORT.md`.

## Reports & Trash
- DomPDF is not installed: report download falls back to an HTML attachment (labelled Download, not PDF).
- Trash permanent deletion is intentionally restricted to unlinked exam rooms/camera sources; records tied to jobs/evidence/reviews are preserved. No deleted_by column exists, so Trash shows Deleted By as '�'.
- Authorization is role-based only; there is no per-session ownership scoping in the schema.

## Dashboard UX / Trash (2026-12-10)
- Trash permanent deletion is now **evidence-based per record**, superseding the blanket wording above: unlinked leaf DetectionEvents (no evidence/reviews/incident group), ModelVersions (no jobs/events), ExamSessions (no linked records) and Users (no created/uploaded/reviewed records) are eligible for system-admin force-delete; VideoAssets, AnalysisJobs and EventEvidence remain **always retained**. Restore of a VideoAsset whose physical file is missing stays blocked ("Missing physical file") — re-upload is required; missing files are never auto-restored.
- The briefed "73 deleted records" state was **not present** in the dev DB at audit time (1 trashed VideoAsset). Category mapping for that pattern is documented in `docs/TRASH_RESTRICTION_EXPLANATION.md`.
- **Dev-server OPcache pitfall**: XAMPP Windows OPcache (`validate_timestamps=Off`) serves stale classes/views to long-running `php artisan serve` processes (observed as a false `/video-assets` 500 after model edits). Restart the dev server after changing models, or enable timestamp revalidation locally. Not a production-code defect.
- Accessibility is aligned in practice (labels, focus, ARIA on sitemap/accordion, text+colour status) but **no formal WCAG certification or screen-reader lab testing** was performed. Browser responsive validation used the seeded local admin account; other roles were covered by feature tests, not separate browser sessions.
- Report PDF download still depends on DomPDF being installed (see above); playback overlay tracks remain fixture-based (`storage/app/playback/{id}/tracks.json`).

