# Temporal Event Validation

Corrections applied to `TemporalEventEngine` / rules:

- **Buffer-gap reset** (`buffer_max_gap_frames=120` processed frames): a
  track reappearing after a long gap starts a fresh buffer instead of
  combining stale observations into a phantom sustained event.
- **Real start frames**: event `start_frame` uses the first buffered
  observation's frame number (`supporting_geometry.frame_number`), not
  `frame − len(buffer) + 1` under frame skipping.
- **Cleanup**: `cleanup_expired()` forgets orientation/B4/S3 state for tracks
  absent beyond leaving+buffer thresholds; deleted tracks are forgotten via
  `drain_deleted_track_ids()` in recorded and live loops.
- **Stale tracks excluded**: only `missing==0` tracks produce observations.
- **Missing ≠ behavior**: track-loss path can only emit S3 (diagnostic) or,
  with seat-ROI evidence, B4. Orientation rules never fire on missing tracks.
- **Cooldowns retained**: B1/B2/B3/B5 45 processed frames per (rule, track);
  S3 30; D3 episode-based (90-frame cooldown only gates re-emission on
  count change/new episode).

Validated by: `test_tracking_orientation.py` (sustained vs brief looks,
cooldown, concurrent tracks), `test_corrective_regression.py` (gap reset,
cleanup), and the recorded runtime run (see AI_CORRECTIVE_RUNTIME_REPORT.md).
No precision/recall claim: no labeled ground truth exists in this repo.
