# Trash Management Design

## Interface (Dashboard Design System V3)

- Summary cards: Total Deleted, Deleted Videos, Deleted Analysis Jobs, Recoverable Items, Restricted Items (all computed from live `onlyTrashed()` counts).
- Search (`q`, per-type name fields) and record-type filter (`type`, with per-type counts), pagination (15/page, unified across types, newest-deleted first).
- Unified responsive table + mobile cards: SL, Record Type (+ID), Name, Deleted At, Deleted By ("—", see audit), Linked Records (child counts incl. trashed children), Recoverability (Recoverable / Blocked + reason; "Permanent delete restricted" badge), Actions.
- Confirmation dialogs (`Swal` with native fallback) for single/bulk restore and permanent delete; bulk force requires typing `DELETE PERMANENTLY`. Bulk payloads now use a unified `items[] = "Type:id"` format; the legacy `ids[] + type` format remains accepted by the controller.
- Access unchanged: `system_admin`/`exam_admin` (route middleware + controller re-check); force actions only rendered for `system_admin`.

## Restore guards (`TrashController::restoreBlocker`)

Restore is blocked (error flash + `failure` audit entry, record stays trashed) when: the direct parent is missing or itself trashed (VideoAsset→session, AnalysisJob→session/model/video, DetectionEvent→job/session, EventEvidence→event, ExamSession→room, CameraSource→session), or — for VideoAsset — the physical file `video_assets/{stored_filename}` no longer exists on the local disk. Blocked rows show a disabled Restore button with the reason.

## Permanent deletion policy (intentionally narrow)

Allowed only for leaf records with no linked history: `ExamRoom` with zero sessions (incl. trashed) and `CameraSource` with zero analysis jobs. Everything else — VideoAsset, AnalysisJob, DetectionEvent, EventEvidence, ExamSession, User, ModelVersion — is restricted with an explanatory message and a `failure` audit entry, because cascade FKs would otherwise destroy evidence, review decisions and audit-linked history. Bulk force deletes eligible items and preserves/reports restricted ones. There is no self-service retention/purge job; retention remains an operational/manual process outside this UI.

## Linked-record counts and review history

Linked counts include trashed children. For a trashed `AnalysisJob` the counts are events
(`analysis_job_id`), evidence (via `EventEvidence::event()`), and reviews (via
`ReviewDecision::event()` → `detection_events.analysis_job_id`, `withTrashed()` so reviews of
soft-deleted events still count); for a trashed `DetectionEvent`, evidence and reviews
(`detection_event_id`). `ReviewDecision::event()`/`detectionEvent()`/`session()`/`examSession()`/
`reviewer()` were added 2026-12-09 to fix a crash in exactly this count — see
`docs/TRASH_REVIEW_RELATIONSHIP_FIX.md`. Review decisions are append-only history: soft delete and
restore never modify them, and permanent deletion of jobs/events/evidence stays restricted so
human review history cannot be destroyed through Trash.

## Audit logging

Every restore/force attempt (single and bulk) writes an audit entry with `success`/`failure`, bulk flag, and blocker reason where applicable.
