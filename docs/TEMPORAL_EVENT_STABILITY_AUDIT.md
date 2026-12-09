# Temporal Event Stability Audit — 2026-12-09

## What changed

- **Seconds-based equivalents** (`BehaviorConfig` in
  `ai-service/app/behaviors/config.py`, wired from
  `ai-service/app/config/settings.py` via `app/main.py` and live
  `app/live/session.py`): `cooldown_seconds=1.5`,
  `leaving_absence_seconds=1.5`, `tracking_lost_seconds=0.5`,
  `tracking_lost_cooldown_seconds=1.0`, `buffer_max_gap_seconds=4.0`,
  `multiple_persons_cooldown_seconds=3.0`, `event_cooldown_seconds=1.0`
  (phone rule), plus `min_support_duration_seconds=0.8`. When a seconds
  value and a caller timestamp are both present they take precedence;
  otherwise the legacy frame thresholds apply unchanged (unit tests and
  direct callers unaffected).
- **Absence accounting split:** `absence_processed_frames` now counts
  processed-observation ticks (`absence_ticks`), distinct from the
  source-frame span (`frame - last_detection_frame_number`) and from
  `absence_seconds`. B4/S3 `mandatory_*` fields report
  `supporting_observations=0`, `missing_observations=ticks`.
- **Supporting observations** for B1/B2/B3 count only observations in the
  triggering state (previously any of left/right/backward/forward), and
  only reliable (medium/high quality) observations can support an event.
  Reliable supporting observations must also span
  `min_support_duration_seconds` of real time, so a same-timestamp burst
  cannot satisfy the duration instantly.
- **B3 tall-box guard** (`geometric.py`): a tall/narrow person box alone is
  `uncertain` (`tall_bbox_aspect_only`), never "backward"; backward
  requires centroid movement plus non-low quality.
- **D3 (MultiplePersonsRule):** continuous presence emits one episode event
  (episode-active suppression, cooldown recorded only when an event is
  actually emitted); `create_d3_events` uses the highest-confidence person
  as the primary bbox instead of `boxes[0]`.
- **Track generation** is stamped on observations/events and propagated to
  the API payloads (`track_generation`, `absence_seconds`,
  `absence_source_frames` in `app/api/jobs.py`).
- Buffer gaps now reset on timestamp gaps (`buffer_max_gap_seconds`) as
  well as frame gaps.

## Verification

`ai-service/tests/test_final_stability.py` (11 tests) encodes: subsampled
start-frame = first source frame under `process_every_n_frames=3`;
triggering-state-only supporting counts; static tall box never backward /
moving tall box can be; cooldown-seconds invariance across 10/30 fps;
S3-at-0.5s/B4-at-1.5s windows; tick-vs-source-frame absence accounting;
D3 primary bbox and single-episode emission; generation propagation.
All 11 pass, together with `test_b4_state_machine.py`,
`test_corrective_regression.py` (batch total 70/70).
