# Recorded End-to-End Validation — 2026-12-13

Runtime validation of the recorded-video path through the real stack
(Laravel :8000 + queue worker + FastAPI :8001 + MySQL), including recovery of
the dev database's missing video files. No accuracy is claimed (no ground
truth); this validates the lifecycle, sync, and storage behaviour.

## Missing-file situation found (Phase 9 forensics)

All four dev `VideoAsset` records (ids 4–7) were soft-deleted **and** their
physical files were missing:

| Asset | Original name | Size (bytes) | Recorded SHA-256 | Surviving identical copy in `ai-service/storage/` |
|---|---|---|---|---|
| 4 | student-exam.mp4 | 7,513,736 | none (legacy) | `a997b836…mp4` (size-identical) |
| 5 | student-exam.mp4 | 7,513,736 | none (legacy) | `a997b836…mp4` (size-identical) |
| 6 | classroom-e2e-test.mp4 | 1,249,873 | `2e210682…` | `1f55a0f4…mp4` (hash-identical) |
| 7 | student-exam.mp4 | 7,513,736 | `0806f1cf…` | `a997b836…mp4` (hash-identical) |

Before this work there was no in-place recovery: Trash restore was blocked for
missing files and the asset page 404'd for trashed records. Linked jobs
(18/19/22) were trashed `completed` records.

## Recovery endpoint (implemented Phase 9)

- `GET /video-assets/{id}/recover` — recovery page (works for trashed assets
  via `withTrashed` lookup; `update` policy + `role:system_admin,exam_admin`).
- `POST /video-assets/{id}/replace-file` — accepts the original recording:
  - refuses if a physical file is already present (no silent overwrite);
  - validates `video` upload (mp4/avi/mov/mkv, <=512 MB, same mime allowlist
    as upload; non-empty);
  - when a checksum is recorded, SHA-256 must `hash_equals` it, else the
    recovery is refused, audited (`video_recovery_checksum_mismatch`), and
    nothing changes;
  - legacy records without a checksum must match the recorded byte size
    exactly (`video_recovery_size_mismatch` otherwise) and the checksum is
    backfilled, audit-flagged `checksum_previously_absent`;
  - writes atomically (temp file + move) to the asset's **original** stored
    path, re-verifies the written checksum, then in one DB transaction
    updates mime/size/checksum/validation and un-trashes the asset;
  - audit `video_file_recovered` records `checksum_verified`, `was_trashed`,
    and linked job ids. Linked jobs, evidence, and reviews are preserved.
- Tests: `VideoAssetRecoveryTest` (6 tests: checksum recovery of trashed asset
  preserving trashed job, checksum-mismatch refusal, legacy size-match +
  backfill, size-mismatch refusal, present-file refusal, reviewer 403s).

## Runtime recovery (2026-12-13, dev database)

All four assets recovered over HTTP as admin using the surviving identical
files: `200` redirects to each asset page. Post-checks (DB + disk):

- Assets 4–7: not trashed, files present on the local disk at their original
  stored paths (`video_assets/<stored_filename>`).
- Checksums: asset 6 `2e210682…` (verified), asset 7 `0806f1cf…` (verified),
  assets 4/5 backfilled to `0806f1cf…` via the size-match path.
- Trashed jobs 18/19/22 untouched (recovery restores the asset, not its jobs).

## Recorded job E2E (job 34)

Submitted through `POST /analysis-jobs` (exam session 1, `recorded_video`,
model `yolo11n.pt`, asset 6). Observed lifecycle:

- Local job 34: `queued/QUEUED` -> `completed/COMPLETED`, progress 100,
  correlation `b7564a3f-e50c-47ce-bdb2-571dc1497b0d`, remote job
  `1a4a9f72-84c8-49fa-887e-fc3f9856e3ab`; started 09:35:49, completed 09:36:10
  (~21 s including queueing; 270 source frames, 90 processed at
  `process_every_n_frames=3`, config `640x360`, conf 0.25).
- FastAPI: async ack (status `queued`), background processing completed;
  `GET /jobs/by-correlation/{id}` resolves with status `completed`.
- Laravel sync imported **9 detection events**, **9 evidence records**, and
  **1 processing-metric row**; job page and report page render HTTP 200
  (report ~35 KB).
- Restart durability: after a uvicorn restart, the job record, progress,
  frame counters (90/270), and metrics still resolve by id and by
  correlation. The events endpoint returns `total: 0` after restart
  (in-memory events — known limitation, see
  `docs/FASTAPI_DURABLE_JOBS_DESIGN.md`); the Laravel-side synced copies are
  unaffected.

## Defect found and fixed during final runs

Idempotent submissions echoed the *request* correlation id in the ack even
when returning a previously accepted job stored under a different correlation
id, so acknowledgement claimed a mapping that `by-correlation` could not
resolve (reproduced when test files with fixed dashboard ids were re-run
against a persistent store). Fixed: the ack now returns the job's stored
correlation id (`existing.correlation_id or corr`). Test files
`test_durable_jobs_async.py` and `test_job_idempotency_reconciliation.py` now
use per-run unique dashboard ids and pass repeatedly against the same
persistent DB (verified: 2 consecutive runs on a pre-populated store).
