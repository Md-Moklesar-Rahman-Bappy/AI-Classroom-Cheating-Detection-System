# Trash Module Audit

Date: 2026-12-09 · Branch: `cleanup/production-readiness`

## What existed

- Routes: `GET /trash` (`trash.index`), `POST trash/restore/{id}?type=`, `POST trash/force/{id}?type=`, bulk restore/force — all under `role:system_admin,exam_admin` (force: `system_admin`).
- 9 `SoftDeletes` models: ExamRoom, ExamSession, CameraSource, VideoAsset, AnalysisJob, DetectionEvent, EventEvidence, User, ModelVersion.
- Controller grouped all trashed records per type and passed them to the view — but **the view ignored the controller data and re-queried every model itself**.

## Root causes / defects

1. **Broken bulk actions (slug bug):** the view stored the type slug (`Str::slug($typeName)`, e.g. `exam-room`) in hidden inputs, while bulk validation requires the class key (`ExamRoom`). Bulk restore/force therefore always failed validation.
2. **No search, filter, or pagination:** every trashed record of every type was loaded and rendered on one page.
3. **Unguarded restore:** any trashed record could be restored even if its parent (session/job/model) was also deleted/missing, or its physical video file no longer existed — silently resurrecting broken references.
4. **Unrestricted permanent deletion:** `forceDelete` was available for every type to `system_admin`. Most FKs cascade on delete (`detection_events.analysis_job_id`, `review_decisions.detection_event_id`, `video_assets.exam_session_id`, `analysis_jobs.exam_session_id`, `event_evidence.detection_event_id`, …), so force-deleting a job/session/user would cascade-destroy events, evidence, metrics and human review decisions and rewrite audit history — unsafe.
5. **No Deleted By:** no `deleted_by` column exists on any table; the UI now shows "—" honestly instead of inventing attribution.
6. Audit entries were written only after (and regardless of) guards; blocked attempts were not distinguished.

## Post-audit hotfix (2026-12-09): `ReviewDecision::event()` crash — see docs/TRASH_REVIEW_RELATIONSHIP_FIX.md

7. **Missing relationship crashed `GET /trash` (HTTP 500)** whenever a trashed `AnalysisJob` was
   listed: `linkedSummary()` calls `ReviewDecision::whereHas('event', …)` (TrashController:359,
   reached from `index()` at :115), but `ReviewDecision` defined no relationships.
   Fixed by adding `event()`/`detectionEvent()` (`detection_event_id`), `session()`/`examSession()`
   (`exam_session_id`) and `reviewer()` (`reviewed_by`) to the model. The controller needed no
   change; all other Trash FK filters/relations were audited against the migrations and models and
   are correct. Regression suite: `TrashReviewDecisionRelationshipTest` (12 tests).
   Dev-box note: shared Windows OPcache (`validate_timestamps=0`, common `cache_id`) means
   already-running dev servers keep serving the old class until restarted or the shared cache is
   reset once — verified fixed on the running port-8000 server after a one-off `opcache_reset()`.
