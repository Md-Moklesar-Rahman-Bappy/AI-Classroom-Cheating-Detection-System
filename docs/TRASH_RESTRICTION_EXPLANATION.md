# Trash Restriction Explanation — 2026-12-10

## Reported state vs actual state
The task brief reported 73 deleted records (1 Video Asset, 2 Analysis Jobs, 35 Detection Events, 35 Evidence; 0 recoverable / 73 restricted). **The live dev database at audit time contains exactly 1 trashed record** (`VideoAsset` ×1; all other types ×0, counted via `onlyTrashed()`). The 73-record state is not present in this database (it likely describes an earlier/other dataset whose events/evidence may since have been restored or force-deleted, or a different environment). No data was deleted or restored by this audit to manufacture that state. The explanations below are therefore derived from the actual `TrashController` logic, the FK schema, and targeted test fixtures — which reproduce each reported reason deterministically.

## Why records here were/are blocked, by category

### Restore blockers (`restoreBlocker()` — unchanged logic, new labels)
| Category (new UI label) | Trigger | Real example |
|---|---|---|
| **Missing physical file** | VideoAsset whose `video_assets/{stored_filename}` is absent/empty on the local disk (`Storage::disk('local')->exists`) | The 1 live trashed video if its file is gone; test `missing-file.mp4` |
| **Restore parent first** | Parent exists but is itself trashed: event→job/session, evidence→event, job→session/model/video, video→session, session→room, camera→session | Evidence/event of a deleted job (the reported 35+35 pattern: a deleted job cascades the *appearance* — children stay blocked until the job is restored) |
| **Parent missing** | Parent row no longer exists at all | Only after a parent was force-deleted while children remained (prevented by permanent-deletion guards) |
| **Linked records** | (fallback label for other integrity blockers) | — |

So for the reported 73: the 35 events + 35 evidence were almost certainly blocked as **Restore parent first** (their Analysis Job was trashed), the 2 jobs were blocked by whichever of session/model/video they referenced (or missing-file knock-ons), and the 1 video by a missing physical file and/or its session. Restoring the parents first (job → events → evidence) unblocks the chain in order — that is the intended workflow, now labelled as such.

### Permanent-deletion restrictions (`permanentBlocker()`)
Before this session the check was a **blanket ban by type** — every DetectionEvent/User/ModelVersion/ExamSession was blocked with a misleading "still has linked …" message even with zero links. That over-restriction is corrected (see TRASH_RESTORE_VALIDATION.md): blockers now test real children with `withTrashed()` so a trashed child still counts.

Types that remain **always retained**, with the schema reason:
- **VideoAsset** — jobs reference it (`video_asset_id` NULLs on delete); history linkage would be destroyed.
- **AnalysisJob** — events, incident groups, metrics and (via events) evidence + reviews cascade from a job.
- **EventEvidence** — evidence-preservation/retention policy; files are legal-review artefacts, not deletable from Trash.

Conditionally blocked (message now reflects the actual child found):
- DetectionEvent: linked evidence → blocked; review decisions → **protected audit history**; member of an incident group → blocked.
- ModelVersion: any job/event (incl. trashed) references it → blocked.
- User: `created_by` sessions/jobs, `uploaded_by` videos, or `reviewed_by` decisions exist → blocked (these FKs **cascade**, so force-deleting the user would silently erase them).
- ExamSession: any job/video/event/camera/incident-group exists → blocked.
- ExamRoom / CameraSource: linked sessions/jobs → blocked (unchanged).

## Audit trail
Every restore/force attempt (success or blocked) writes an `audit_logs` row via `AuditHelper` (`{type}.restore` / `{type}.force_delete`, `permanent` flag). There is no `deleted_by` column in the soft-delete layer, so the Deleted By column honestly shows "—".
