# FastAPI Durable Jobs Design — 2026-12-13

Design and operational notes for the durable, asynchronous recorded-job store
implemented in Phases 10–11. Rollback switches are included; residual
limitations are stated honestly.

## Problem

Previously the AI service kept all recorded-job state in an in-memory dict:
a FastAPI restart lost every job record (including correlation-id
reconciliation mappings), and `POST /jobs/recorded` processed synchronously
inside the request, so the HTTP response waited for the whole video.

## Design

### Store: SQLite via stdlib `sqlite3` (`app/jobs/repository.py`)

- `SqliteJobRepository` is a write-through cache over one SQLite file
  (`JOB_STORE_PATH`, default `storage/jobs.db`): every `create`/`update`
  upserts the full job payload plus indexed `correlation_id` /
  `dashboard_job_id` columns under a lock, then updates the in-memory cache.
- WAL mode, `synchronous=FULL`, `busy_timeout=30000`.
- Identity semantics are preserved: `get()` returns the canonical in-memory
  object, so the processing loop still observes in-place mutations such as
  `cancel_requested` exactly as the in-memory repository behaved.
- A process-wide singleton registry (`SqliteJobRepository.for_path`) keyed by
  resolved path prevents duplicate connections when the app lifespan (or
  repeated `TestClient` startups in tests) runs more than once in a process;
  duplicate `create` of the same job id raises `ValueError`.
- `JOB_STORE_PATH=""` (empty) restores the previous in-memory behaviour.
- Startup failure of the store falls back to `InMemoryJobRepository` with a
  logged warning (service stays up; durability degraded, not fatal).

Why SQLite: single-host research deployment, stdlib-only (no new service or
dependency), transactional upserts, human-inspectable file. A multi-worker /
multi-host deployment would need a shared database instead — out of scope here
(the app is run as one uvicorn process on 127.0.0.1).

### Async processing (`app/api/jobs.py`, `app/jobs/service.py`)

- `POST /jobs/recorded` persists the job **and** its correlation/dashboard
  keys (`repo.update(job)`) before acknowledging, then dispatches processing:
  `JOB_PROCESSING_MODE=async` (default) uses FastAPI `BackgroundTasks`;
  `sync` keeps the legacy process-inside-the-request behaviour. The ack may
  therefore carry status `queued` — Laravel already polls remote status.
- Detector work is serialized by a service-level processing lock (single
  camera/model pipeline); daemon threads are used for recovery re-runs.
- Retry (`POST /jobs/{id}/retry`) follows the same dispatch path.
- `GET /jobs/by-correlation/{id}` semantics are unchanged (fast audit finding
  `f82f7e5` preserved). One correction: the idempotent-duplicate ack now
  reports the job's *stored* correlation id rather than echoing the request's
  (see `docs/RECORDED_END_TO_END_VALIDATION.md`).

### Laravel side (`ProcessAnalysisJob`)

- The fresh-submission path already polled the remote job (30 x 2 s) and had
  a recovery path. With async acks, a remote job legitimately outlives the
  poll budget: the worker now marks the local job `processing` with the
  remote progress, audit-logs `job_submission_waiting`, and re-dispatches
  itself delayed 15 s instead of falling through to a partial sync or false
  completion. Covered by `AnalysisJobAsyncWaitingTest` (2 tests).

### Restart recovery (`recover_interrupted_jobs`, run at startup)

- Terminal jobs (completed/failed/cancelled): untouched.
- Queued/pending jobs: re-enqueued for processing.
- Processing/cancelling jobs: reset to queued with progress counters cleared
  (direct assignment — deliberately no state-machine edge), then re-enqueued.
- Jobs whose input file no longer exists: marked `failed` with an explicit
  reason instead of being silently dropped.
- Controlled by `JOB_RECOVERY_ON_STARTUP` (default `true`).

## Configuration / rollback

| Variable | Default | Effect |
|---|---|---|
| `JOB_STORE_PATH` | `storage/jobs.db` | Empty = legacy in-memory store |
| `JOB_PROCESSING_MODE` | `async` | `sync` = legacy process-in-request |
| `JOB_RECOVERY_ON_STARTUP` | `true` | `false` = no startup re-enqueue scan |

Full rollback = set `JOB_PROCESSING_MODE=sync` and `JOB_STORE_PATH=` (empty)
and restart the AI service; no data migration is required because Laravel
remains the system of record for jobs/events it has already synced.

## Residual limitations (honest)

- **Events and behavior-event buffers remain in-memory.** After an AI-service
  restart, a completed job's record and metrics survive, but
  `GET /jobs/{id}/events` returns 0 events. Laravel-side copies already
  synced are unaffected; a not-yet-synced job reconciled after restart would
  import 0 events. Persisting events is future work.
- Evidence *files* are on disk and survive; their index falls back to a
  manager listing when the in-memory index is cold.
- BackgroundTasks processing lives in the web process: a hard kill mid-job
  relies on startup recovery (above) rather than a worker queue. Acceptable
  for the single-host research deployment; not a production queue.
- Tests must isolate the store (`JOB_STORE_PATH` to a temp file, fresh per
  run/file): the store is persistent by design, and earlier suites assumed a
  per-process empty store. Fixed-dashboard-id tests were updated to per-run
  unique ids (2026-12-13) and are rerun-safe against a persistent DB.

## Verification (2026-12-13)

- `test_durable_jobs_async.py` (3 tests): reopen persistence, duplicate-create
  rejection, recovery semantics (re-enqueue / reset / missing-input-failed /
  terminal-untouched), async POST ack -> poll -> completed with
  events/metrics/by-correlation.
- Affected suites re-run green individually: jobs API, idempotency/
  reconciliation, auth, cross-service transfer, recorded pipeline.
- Runtime: job 34 completed via async ack; after a uvicorn restart its
  record/metrics still resolve by id and correlation while events read 0
  (limitation above). Full results: `docs/FINAL_REAL_WORLD_VALIDATION.md`.
