# Analysis Job Submission & Sync Fix

Fix for `SYNC_ERROR` / "No remote job to sync — job never submitted to AI
service" on Analysis Jobs whose remote submission was in flight, lost, or
half-recorded. Commit: `fix(jobs): repair AI submission and remote synchronization`.

## Root cause (affected correlation `4fa93ecc-29d2-4037-80a9-1000b375008b`, local job 22)

Timeline reconstructed from the live MySQL `analysis_jobs`/`audit_logs`
rows, `dashboard/storage/logs/laravel.log`, the running `queue:work`
(database connection, 0 pending / 0 failed jobs), and the FastAPI service:

| Time (log) | Event |
|---|---|
| 03:36:04 | Job 22 created (`pending`/`QUEUED`), correlation `4fa93ecc-…` assigned |
| 03:36:06 | `ProcessAnalysisJob` runs; file validation passes; code persisted `status=processing`, `remote_status=PROCESSING`, then `remote_status=SUBMITTED` + audit `job_submitted` — **before** the HTTP call |
| 03:36:06–03:36:27 | `POST /api/v1/jobs/recorded` in flight. FastAPI processes the video **synchronously inside the request**, so no acknowledgement (hence no remote job id) exists until processing finishes (~21 s here) |
| 03:36:20 | User clicks Sync: `remote_job_id` still `NULL` → controller logged `job_sync_no_remote`, overwrote `remote_status` with `SYNC_ERROR`, and told the user the job was "never submitted" — false; submission was in flight |
| 03:36:27 | FastAPI returns job `9ac762b6-8531-45cd-9184-42d8d29a426b`; Laravel saves it |
| 03:36:32 | Job completes locally: 12 events, 18 evidence items, metrics synced |

So the affected job was **accepted remotely but its acknowledgement had
not yet been received/saved when Sync was clicked** (case 5/6, not
"never submitted"). Final state today: local `completed` /
`completed`, remote id above. FastAPI has since been restarted, so its
in-memory repository now correctly 404s that id — the Laravel record is
the durable copy.

Latent defects that turn the same window into a permanently stuck job:

1. `SUBMITTED`/`PROCESSING` were written **before** `createRecordedJob()`
   was called. A killed/timed-out worker left the row
   `processing`/`SUBMITTED`/`remote_job_id=NULL` forever (`$tries = 1`).
2. A lost/timed-out acknowledgement threw into the generic catch, marking
   the job `failed`/`FAILED` even when FastAPI had accepted it — enabling
   a blind duplicate resubmission.
3. FastAPI idempotency was dead code: it looked up
   `job_repo.get(dashboard_job_id)` although the repository is keyed by
   remote `job_id`, so the lookup could never match. There was also no
   correlation-id lookup endpoint.
4. The sync endpoint overwrote the diagnostic `remote_status` with
   `SYNC_ERROR` and asserted "never submitted" whenever the remote id was
   absent — including while a submission was legitimately in flight.
5. The only retry created a **new** local job with a new correlation id.

## State machine

Two orthogonal states are now tracked. `status` keeps its existing
lifecycle meaning (`pending → queued → processing → completed|failed|cancelled`)
for backward compatibility; the new `submission_status` column tracks the
AI-submission leg (`PENDING`, `QUEUED`, `SUBMITTING`, `SUBMITTED`,
`FAILED`, `SUBMISSION_UNKNOWN`). `remote_status` is only ever written from
remote evidence (or `SUBMITTING`/`SUBMISSION_UNKNOWN` for our own attempt).

Rules enforced in `ProcessAnalysisJob`:

- `SUBMITTING` (with `last_submission_attempt_at`, incrementing
  `submission_attempts`) is claimed by one **atomic conditional update**;
  concurrent workers that lose the claim return without submitting.
- `SUBMITTED` and `status=processing` are set only after a valid
  acknowledgement containing a remote job id. A late ack for a locally
  cancelled/completed job is audited and does not resurrect it.
- Definitive rejection (HTTP 400/401/404/413/422 from the client layer)
  → `submission_status=FAILED`, `status=failed`: safe to retry in place.
- Timeout / unavailable / 5xx / ack without job id → `SUBMISSION_UNKNOWN`,
  `status=processing` (non-terminal), original safe error preserved in
  `failure_reason`. Never marked failed, never blindly resubmitted.
- Local file-validation failures are confirmed non-submissions → `FAILED`.

Legacy rows (`submission_status IS NULL`) are derived in
`AnalysisJob::submissionStatus()`: remote id ⇒ `SUBMITTED`;
`failed`/`FAILED` ⇒ `FAILED`; `processing` with a pre-ack marker
(`PROCESSING`/`SUBMITTED`/`SYNC_ERROR`) and no remote id ⇒
`SUBMISSION_UNKNOWN` (must reconcile, per the incident above).

Migration: `2026_12_13_000000_add_submission_tracking_to_analysis_jobs`
adds `submission_status`, `submission_attempts`,
`last_submission_attempt_at`, `last_sync_attempt_at` (all nullable/defaulted).

## Retry behavior

- **Retry Submission** (`POST analysis-jobs/{job}/retry-submission`,
  policy `retrySubmission`: system/exam admin + confirmed-failed only):
  resets the **same** local job in one atomic conditional update
  (`FAILED` + no remote id → `pending`/`QUEUED`, failure cleared) and
  redispatches `ProcessAnalysisJob` with the **same correlation id**.
  Double-clicks/concurrency lose the conditional update or the policy
  check. Missing video file blocks with the existing re-upload guidance.
- The pre-existing **Retry — new job** action is unchanged for jobs that
  were submitted and then failed remotely; the detail page hides it when
  an in-place submission retry is the safe action.

## Reconciliation behavior

`App\Services\RemoteJobReconciler` + FastAPI
`GET /api/v1/jobs/by-correlation/{correlation_id}` (token-protected like
the other job endpoints; 404 = definitively absent):

- **Found** → attach the remote id with a conditional
  `whereNull('remote_job_id')` update (audit `job_submission_reconciled`),
  then dispatch the idempotent `ProcessAnalysisJob`, which resumes
  polling/sync without resubmitting.
- **Not found (404)** → `markConfirmedAbsent`: `FAILED`/`failed` with the
  original error preserved; in-place retry becomes available.
- **Unavailable/other error** → keep `SUBMISSION_UNKNOWN`; no state is
  guessed away. (`SUBMITTING` rows are only reconcilable once stale —
  after `AnalysisJob::SUBMISSION_STALE_SECONDS = 360`, covering the 300 s
  upload timeout — so an in-flight synchronous submission is never
  declared absent.)

Reconciliation runs from `ProcessAnalysisJob` (unknown/stale rows before
any submission attempt), from the **Reconcile Remote Job** action
(policy `reconcile`), and inline from **Sync** when the outcome is unknown.

FastAPI idempotency was fixed properly: `correlation_id` /
`dashboard_job_id` are real `AnalysisJob` dataclass fields, the repository
gained `get_by_correlation_id()` / `get_by_dashboard_job_id()`, duplicate
POSTs of a non-terminal job return the existing remote job, and
`service.retry()` copies the idempotency keys to the new remote job.
Verified live: two POSTs with the same keys returned the same `job_id`,
and by-correlation recovered it.

## Sync endpoint & dashboard

`sync()` now records `last_sync_attempt_at` and never rewrites
`remote_status` to `SYNC_ERROR`. With no remote id it reports the actual
submission state: in-progress (fresh `SUBMITTING`), unknown (reconciles,
or explains why it cannot), confirmed-failed (points at Retry
Submission), or not-yet-submitted (queued). With a remote id it behaves
as before (and now also stamps `remote_progress`).

The job detail page shows local status, submission status + attempts,
last submission attempt, last sync attempt, remote status/id, correlation
id and the safe failure reason. **Reconcile Remote Job** and
**Retry Submission** buttons render only under their policies and only in
safe states; **Sync Status** remains the refresh action.

## Tests

- Laravel (Pest): `tests/Feature/AnalysisJobSubmissionSyncTest.php` —
  18 tests covering ack-ordering, unavailable/timeout/invalid-response →
  unknown, definitive rejection → failed, concurrent `SUBMITTING` guard,
  worker-death reconciliation, lost-ack recovery, legacy derivation,
  sync non-overwrite (in-flight + unavailable), sync-triggered
  reconciliation, confirmed-absent → safe retry, duplicate retry clicks,
  authorization, dashboard gating, legacy completed compatibility.
  Full Laravel suite: **311 passed**.
- Python (pytest): `tests/test_job_idempotency_reconciliation.py` —
  repository lookups, duplicate POST returns existing job (exactly one
  remote job stored), by-correlation found/404. Full Python suite was run
  per-file/batch (all green); a single-process full run exceeds 30 min in
  this environment because each `TestClient` startup reloads YOLO/MediaPipe.
- Live smoke (this machine): restarted FastAPI (uvicorn :8001) and
  `queue:work` on the new code; health OK; duplicate submission and
  by-correlation recovery verified against the running service.

## Affected job verification (4fa93ecc-29d2-4037-80a9-1000b375008b)

- Local job 22: `completed` / `completed`, remote
  `9ac762b6-8531-45cd-9184-42d8d29a426b`, 12 events imported.
- FastAPI **did** receive and process the request (Laravel log
  "AI job created" 03:36:27; remote completed in the then-running
  process). The reported `SYNC_ERROR` snapshot was taken at 03:36:20,
  mid-submission. No recovery was needed for this record; with the fix,
  the same click now reports "submission still in progress".
- Current FastAPI process no longer holds that job (in-memory repository,
  restarted since) — by-correlation correctly 404s it; local completion
  evidence (events/evidence/metrics) is already synced and durable.

## Remaining limitations

- FastAPI job state is in-memory (`InMemoryJobRepository`): a FastAPI
  restart loses remote jobs and makes reconciliation report "not found"
  for jobs accepted before the restart. Durable remote storage is the
  proper long-term fix; until then, reconciliation-after-restart of an
  unknown-outcome job can mark it `FAILED` and allow an in-place retry
  (which may then duplicate work that completed pre-restart remotely,
  though the old remote result is gone anyway).
- FastAPI still processes recorded jobs synchronously inside the POST
  (blocking the event loop); the submission window is therefore real and
  the `SUBMITTING` grace period must stay above the upload timeout.
- `tries` remains 1 by design: recoverability comes from the submission
  state machine + reconciliation, not queue retries (which could
  double-submit against the synchronous endpoint).
- Live-stream submission is untouched (separate synchronous start flow);
  its jobs derive submission state only through the legacy rules.
- Unrelated in-progress work in the tree (letterbox scheduler change and
  its test, audit probe scripts) was deliberately left out of this commit.
