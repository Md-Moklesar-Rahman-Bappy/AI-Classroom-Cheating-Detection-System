# Incident Review Stability Audit — 2026-12-09

## What changed

- **Interleaved-episode grouping** (`EventGroupingService::groupJob`):
  grouping previously only compared against the immediately preceding
  group, so an A-B-A sequence (e.g. B1 track 7, B2 track 7, B1 track 7
  within the window) split one B1 episode into two incidents. It now
  tracks the most recent group per `(event_type, track_role)` key and
  merges into that group when still within the time window. Grouping
  remains idempotent and preserves raw events and human review decisions.
- **Review-side stability from the sync fixes** (see
  `docs/EVIDENCE_SYNC_STABILITY_AUDIT.md`): incidents now receive the
  correct event duration, trigger/last-detection frames,
  `track_generation`, and both S3/B4 evidence frames
  (`render_mode` trigger vs last_detected), with integrity status
  recorded — reviewers see the same two frames the AI service emitted,
  and re-running sync cannot duplicate incidents' underlying events or
  evidence.
- **Playback** resolves the video file by `stored_filename` and only ever
  shows events of the selected job for that asset (existing behaviour,
  now actually serving the file).

## Verification

- `FinalStabilityTest`: "grouping does not split interleaved A-B-A
  episodes" — two B1 events (t=0s, t=10s, track 7) around a B2 at t=5s
  form exactly one B1 incident group with `raw_event_count=2`, and both
  events share its `incident_group_id`.
- Existing `IncidentGroupingTest` (merge within window, separation,
  idempotence, decision preservation, playback job scoping, smart-queue
  defaults, auth) still passes, as does the full Laravel suite.
- No change was made to review decisions, priorities, or incident
  schemas in this pass; human decisions remain append-only and untouched
  by sync/grouping.
