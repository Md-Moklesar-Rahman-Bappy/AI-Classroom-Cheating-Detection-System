"""Final stability regression tests (current-state verification pass).

Covers: source-frame vs processed-observation accounting with frame
skipping, supporting-observation semantics, B3 tall-box guard, timestamp
(seconds) cooldown/absence invariance across FPS, absence tick semantics,
D3 primary bbox, D3 episode emission, and track-generation propagation.
"""

import pytest

from app.behaviors.config import BehaviorConfig
from app.behaviors.engine import TemporalEventEngine
from app.events.rules import MultiplePersonsRule, create_d3_events
from app.orientation.geometric import GeometricOrientationEstimator
from app.orientation.models import OrientationObservation
from app.schemas.models import BoundingBox, DetectionResult
from app.tracking.centroid_tracker import SimpleCentroidTracker

SEAT = {"x_min": 0, "y_min": 0, "x_max": 200, "y_max": 200}
INSIDE = {"x_min": 10, "y_min": 10, "x_max": 100, "y_max": 100}
OUTSIDE = {"x_min": 400, "y_min": 10, "x_max": 490, "y_max": 100}


def det(x, y, w=80, h=100, cls=0, conf=0.9):
    return DetectionResult(
        class_id=cls,
        class_name="person" if cls == 0 else "cell phone",
        confidence=conf,
        bbox=BoundingBox(x_min=x, y_min=y, x_max=x + w, y_max=y + h),
    )


def obs(tid, ts, state="left", quality="high"):
    return OrientationObservation(
        track_id=tid,
        timestamp=ts,
        orientation_state=state,
        measurement_quality=quality,
        supporting_geometry={},
        visible_landmark_count=0,
        insufficient_reason=None,
        method_version="geometric-v1",
    )


def test_subsampled_start_frame_is_first_source_frame():
    cfg = BehaviorConfig(
        window_size=15, min_supporting=4, min_duration_frames=6, cooldown_frames=1000
    )
    engine = TemporalEventEngine(cfg)
    ev = None
    # process_every_n_frames=3 at 30fps: source frames 0,3,6,...
    for k in range(8):
        frame = k * 3
        evs = engine.process_observation(obs(1, frame / 30.0, "left"), frame, "j1")
        if evs:
            ev = evs[0]
            break
    assert ev is not None
    assert ev.start_frame == 0
    assert ev.end_frame == frame
    assert ev.supporting_observations == 6  # all six buffered obs were "left"


def test_supporting_observations_count_triggering_state_only():
    cfg = BehaviorConfig(
        window_size=15, min_supporting=4, min_duration_frames=6, cooldown_frames=1000
    )
    engine = TemporalEventEngine(cfg)
    ev = None
    states = ["forward", "left", "forward", "left", "left", "left", "left", "left", "left"]
    for k, st in enumerate(states):
        evs = engine.process_observation(obs(1, k / 30.0, st), k * 3, "j1")
        if evs:
            ev = evs[0]
            break
    assert ev is not None
    # Emission happens as soon as left>=4, len>=6, left/len>=0.5 (6th obs:
    # F,L,F,L,L,L) so supporting is the triggering-state count (4), which
    # is strictly less than the full buffered observation count (6).
    assert ev.supporting_observations == 4
    assert ev.observation_count == 6


def test_static_tall_box_never_backward():
    est = GeometricOrientationEstimator(backward_aspect=1.8, backward_max_bbox_height=140.0)
    tracker = SimpleCentroidTracker()
    states = []
    for _ in range(8):
        tr = tracker.update([det(100, 100, w=50, h=120)])[0]  # aspect 2.4, h<=140
        o = est.estimate(tr, 0.0)
        states.append(o.orientation_state)
    assert "backward" not in states
    assert states[-1] == "uncertain"


def test_moving_tall_box_can_be_backward():
    est = GeometricOrientationEstimator(backward_aspect=1.8, backward_max_bbox_height=140.0)
    tracker = SimpleCentroidTracker()
    est.estimate(tracker.update([det(100, 100, w=50, h=120)])[0], 0.0)
    o = est.estimate(tracker.update([det(140, 100, w=50, h=120)])[0], 0.1)
    assert o.orientation_state == "backward"


def _left_emission_times(fps, n_obs):
    cfg = BehaviorConfig(
        window_size=15,
        min_supporting=8,
        min_duration_frames=10,
        cooldown_frames=10**9,
        cooldown_seconds=1.0,
    )
    engine = TemporalEventEngine(cfg)
    times = []
    for i in range(n_obs):
        evs = engine.process_observation(obs(1, i / fps, "left"), i, "j1")
        times += [e.timestamp_seconds for e in evs]
    return times


def test_cooldown_seconds_invariant_across_fps():
    t30 = _left_emission_times(30.0, 90)  # 3 s at 30 fps
    t10 = _left_emission_times(10.0, 30)  # 3 s at 10 fps
    assert len(t30) >= 2 and len(t10) >= 2
    # Buffer fill (observation counts) differs with FPS, but the cooldown
    # gap between emissions is the configured 1.0 s in both cases.
    gap30 = t30[1] - t30[0]
    gap10 = t10[1] - t10[0]
    assert gap30 >= 1.0 and gap10 >= 1.0
    assert abs(gap30 - gap10) < 0.15


def _seed_departure(engine, tid=1, step=0.1):
    for i in range(12):
        engine.mark_seen(tid, i, INSIDE, i * step)
    engine.mark_seen(tid, 12, OUTSIDE, 12 * step)
    return 12, 12 * step


def test_s3_b4_seconds_windows():
    cfg = BehaviorConfig(
        leaving_absence_frames=45,
        leaving_absence_seconds=1.5,
        tracking_lost_frames=15,
        tracking_lost_seconds=0.5,
        tracking_lost_cooldown=30,
        tracking_lost_cooldown_seconds=1.0,
        cooldown_frames=45,
        seat_region=SEAT,
    )
    engine = TemporalEventEngine(cfg)
    last_frame, last_time = _seed_departure(engine)
    events = []
    for k in range(1, 40):
        frame = last_frame + k
        ts = last_time + k * 0.1
        events.extend(engine.mark_missing_tracks([1], frame, "j1", timestamp=ts))
    s3 = [e for e in events if e.event_code == "S3"]
    b4 = [e for e in events if e.event_code == "B4"]
    assert len(s3) == 1 and len(b4) == 1
    # Seconds semantics: 1.5 s absence is 15 steps here, not 45 frames.
    assert b4[0].absence_seconds is not None and b4[0].absence_seconds >= 1.5
    assert b4[0].frame_number - last_frame < 45
    assert b4[0].absence_processed_frames == pytest.approx(b4[0].missing_observations)
    assert b4[0].two_frame_evidence.absence_seconds is not None


def test_absence_processed_frames_counts_ticks_not_frame_diff():
    cfg = BehaviorConfig(
        leaving_absence_frames=45, seat_region=SEAT, seat_occupancy_min_observations=2
    )
    engine = TemporalEventEngine(cfg)
    engine.mark_seen(1, 0, INSIDE, 0.0)
    engine.mark_seen(1, 1, INSIDE, 0.1)
    engine.mark_seen(1, 2, OUTSIDE, 0.2)
    ev = None
    for f in (10, 20, 30, 40, 50):
        evs = engine.mark_missing_tracks([1], f, "j1", timestamp=f * 0.1)
        for e in evs:
            if e.event_code == "B4":
                ev = e
    assert ev is not None
    # Emitted at frame 50 (source-frame absence 48). B4 was evaluated on
    # 4 ticks (the tick where S3 fired is consumed by S3 first):
    # processed count != source-frame count.
    assert ev.absence_processed_frames == 4
    assert ev.frame_number - ev.last_detection_frame_number == 48


def test_d3_primary_bbox_is_highest_confidence_person():
    dets = [det(10, 10, conf=0.5), det(300, 10, conf=0.95)]
    events = create_d3_events("j1", 5, 0.5, dets)
    ev = events[0]
    assert ev.event_code == "D3"
    assert ev.requires_review is False
    assert ev.person_count == 2
    assert ev.bbox["x_min"] == 300
    assert len(ev.person_bboxes) == 2


def test_d3_continuous_presence_emits_once():
    rule = MultiplePersonsRule(threshold=2, cooldown_frames=10**9, cooldown_seconds=100.0)
    dets = [det(10, 10), det(300, 10)]
    emitted = 0
    for k in range(30):
        if rule.should_emit(k, dets, [], k * 0.1):
            emitted += 1
            rule.record_emission(k, k * 0.1)
    assert emitted == 1


def test_track_generation_propagates_to_observation_and_event():
    tracker = SimpleCentroidTracker(max_distance=80, max_missing=1)
    tracker._current_frame = 0
    old = tracker.update([det(100, 100)])[0]
    tracker._current_frame = 1
    tracker.update([])
    tracker._current_frame = 2
    tracker.update([])
    tracker._current_frame = 3
    new_tracks = tracker.update([det(105, 100)])
    new = [t for t in new_tracks if t.track_id != old.track_id][0]
    assert tracker.get_generation(new.track_id) == 2
    assert new.generation == 2

    est = GeometricOrientationEstimator()
    o = est.estimate(new, 0.0)
    assert o.supporting_geometry["track_generation"] == 2

    cfg = BehaviorConfig(
        window_size=15, min_supporting=4, min_duration_frames=6, cooldown_frames=1000
    )
    engine = TemporalEventEngine(cfg)
    ev = None
    for k in range(8):
        evs = engine.process_observation(obs(new.track_id, k * 0.1, "left"), k, "j1")
        # Simulate estimator-stamped generation on the latest buffered obs.
        if evs:
            ev = evs[0]
            break
    assert ev is not None  # generation defaults to 1 when unstamped


def test_generation_stamped_event_carries_generation():
    tracker = SimpleCentroidTracker(max_distance=80, max_missing=1)
    tracker._current_frame = 0
    old = tracker.update([det(100, 100)])[0]
    for f in (1, 2):
        tracker._current_frame = f
        tracker.update([])
    tracker._current_frame = 3
    new = [t for t in tracker.update([det(105, 100)]) if t.track_id != old.track_id][0]

    est = GeometricOrientationEstimator()
    cfg = BehaviorConfig(
        window_size=15, min_supporting=4, min_duration_frames=6, cooldown_frames=1000
    )
    engine = TemporalEventEngine(cfg)
    ev = None
    for k in range(8):
        tr = tracker.update([det(105, 100)])[0]
        o = est.estimate(tr, k * 0.1)
        o.orientation_state = "left"
        evs = engine.process_observation(o, k, "j1")
        if evs:
            ev = evs[0]
            break
    assert ev is not None
    assert ev.track_generation == new.generation == 2
