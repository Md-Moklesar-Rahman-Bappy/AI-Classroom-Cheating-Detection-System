# Trash Restore & Permanent-Deletion Validation — 2026-12-10

## Restore workflow (as implemented in `TrashController`)
1. **Eligibility**: `restoreBlocker()` walks the real parent chain per type (job→session/model/video, event→job/session, evidence→event, video→session, session→room, camera→session) and, for videos, verifies the physical file exists on the local disk. Missing physical files are **never** auto-restored (the record would return as a broken asset); the UI says "Missing physical file — re-upload required".
2. **Parent first**: a trashed parent blocks the child with the message "parent record is also deleted — restore the parent first" and the UI category **Restore parent first**. Restore parents in order job → event → evidence.
3. **Confirmation**: single restore asks via SweetAlert/`confirm()`; bulk restore requires the typed confirmation token `RESTORE SELECTED` (server-validated). Blocked items in a bulk restore are skipped and counted in the flash message, each skip audited as a failure.
4. **Audit**: every attempt logs `{type}.restore` success/failure with the blocker reason. Review decisions are never modified by restore (tested: decision note/status survive event trash→restore).
5. **Authorization**: index/restore/bulk-restore — `system_admin, exam_admin` (route middleware + controller guard). Reviewer/no-role get 403 (tested).

## Permanent deletion policy (as implemented)
- **Who**: `system_admin` only (route + controller guard). Exam admins get 403 even for eligible records.
- **Confirmation**: single delete confirms in UI; bulk requires typed `DELETE PERMANENTLY` (server-validated).
- **Eligible** (no live **or trashed** child references the record — FKs mostly cascade, so the check must include trashed rows):
  ExamRoom (no sessions), CameraSource (no jobs), DetectionEvent (no evidence, no reviews, no incident group), ModelVersion (no jobs/events), ExamSession (no jobs/videos/events/cameras/incident groups), User (no created sessions/jobs, uploaded videos, or reviews — those FKs cascade from users).
- **Always retained**: VideoAsset, AnalysisJob, EventEvidence (retention + cascade-tree reasons in TRASH_RESTRICTION_EXPLANATION.md).
- **Execution**: row removal wrapped in `DB::transaction`; evidence file removal (unreachable while evidence is retained, kept for safety) happens only after the transaction commits. Restricted items in a bulk request are preserved, audited as failures with reasons, and reported in the flash message. Foreign-key protection was **not** weakened anywhere.

## Validation evidence
- Existing suites: `TrashManagementTest` (12 tests) and `TrashReviewDecisionRelationshipTest` (12 tests) — all pass, including missing-file blocks, parent-deleted blocks, bulk payloads, pagination, review-history preservation.
- New `DashboardUxSitemapTrashTest`: category labelling (missing_file / parent_deleted), eligible-vs-linked force-delete for ModelVersion and User, leaf DetectionEvent eligible vs with-evidence blocked.
- Live dev DB: Trash page loads 200 at all 9 browser viewports; its single trashed record is correctly shown with its blocker category.
