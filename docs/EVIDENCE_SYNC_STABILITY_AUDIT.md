# Evidence Sync Stability Audit — 2026-12-09

## Findings fixed in `ProcessAnalysisJob` / sync path

- **Remote-id keying:** sync previously looked up the local auto-increment
  PK with the remote UUID (`where('id', $ev['event_id'])`), so retries
  could duplicate. New nullable `detection_events.remote_event_id`
  (migration `2026_12_09_000002`, indexed with `analysis_job_id`,
  `DetectionEvent::$fillable`) is the idempotence key; the column is only
  read/written when present (`Schema::hasColumn` guards), so pre-migration
  databases still work.
- **Resume instead of dead-end:** a `processing` job that already has a
  `remote_job_id` now fetches the remote result and syncs it (handling
  cancelled/failed/still-processing) instead of returning early.
  `SyncAnalysisJob` failures are now logged (`Log::warning`) instead of
  silently swallowed.
- **Multiple evidence per event:** remote evidence is grouped as a list per
  `event_id`; S3/B4 trigger + last-detected frames both import (previously
  the second overwrote the first in `$evidenceByEventId[$event_id] = $ed`).
  Re-sync backfills evidence that failed previously, and `copyEvidence`
  skips already-imported items (matched by `evidence_id` in `debug_json`).
- **Event mapping/duration:** `started_at_*` use `start_frame/start_time`
  (falling back to `frame_number/timestamp_seconds` for point events),
  `ended_at_*` use `end_*`; unknown types map to `S2` (insufficient
  evidence) instead of defaulting to `B1`; `rule_score` is left `null`
  (detector confidence is no longer copied into an unrelated field).
  Temporal fields (`trigger_*`, `last_detection_*`,
  `absence_processed_frames`, `temporal_status`, `track_generation`) are
  imported, omitting null optionals so NOT-NULL-without-default columns
  are not violated.
- **Evidence integrity:** checksum comparison now records
  `integrity_status` (`verified` / `checksum_mismatch` / `unverified`)
  plus `completeness_status`, `render_mode` (trigger vs last_detected),
  and the temporal/two-frame columns when present in the schema.
- **Playback stream:** `PlaybackController::stream` resolved a
  nonexistent `stored_path` column; it now serves
  `video_assets/{stored_filename}` from the local (then public) disk with
  range support.

## Verification

`dashboard/tests/Feature/FinalStabilityTest.php` (4 tests, 27 assertions):
multi-evidence preservation with distinct checksums/paths and verified
integrity, full event duration/temporal fields, idempotent re-sync via a
processing job with a remote id (no resubmission), playback by
`stored_filename` incl. HTTP 206 range, and A-B-A grouping (see incident
audit). All pass; full Laravel suite passes (see test report).
