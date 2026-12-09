# Tracking Stability Report

## Defects found in SimpleCentroidTracker usage
- `update()` returned unmatched tracks (`missing>0`) indistinguishable from
  active detections; recorded/live loops fed them to orientation + temporal
  rules → stale observations, phantom behavior events, flicker.
- Deleted tracks vanished without record; temporal/orientation buffers for
  deleted IDs were never cleaned.

## Corrections (tracker kept, lifecycle made explicit)
- `get_active_tracks()` (missing==0) is the only input to orientation/temporal
  logic in both recorded and live paths; `get_stale_tracks()`, `is_active()`.
- On deletion: track archived in `history` (last bbox/frame/hits), ID drained
  via `drain_deleted_track_ids()` so callers forget orientation/temporal state.
- Reappearance near a recently deleted track records a `reassociation` and a
  new generation — visible in metrics (`track_switch_count`,
  `deleted_track_count`) instead of silently reusing identity.
- Temporal engine `cleanup_expired()` forgets tracks absent beyond
  leaving+buffer thresholds; rule buffers reset after long gaps.

## ByteTrack evaluation (not adopted)
ByteTrack would likely reduce ID switches under occlusion, but: it adds a
dependency/maintenance surface (supervision or a vendored port), needs
two-stage (high/low confidence) association plumbing through detector →
tracker, and **no measured evidence on this footage** shows it beats the
corrected centroid tracker enough to justify the integration risk now.
Decision: keep corrected SimpleCentroidTracker; revisit only with a labeled
tracking benchmark (ID-switch count on authorized footage). Track IDs remain
temporary and anonymous; no biometric/re-ID features.

Runtime observation (2026-12-09 recorded run): 11 tracks, 3 recorded
reassociations, 5 deleted tracks over 231 processed frames — reported, not hidden.
