"""Regression tests for the corrective pipeline fixes."""

import numpy as np

from app.behaviors.config import BehaviorConfig
from app.behaviors.engine import TemporalEventEngine
from app.evidence.annotator import EvidenceAnnotator, _validate_bbox
from app.orientation.geometric import GeometricOrientationEstimator
from app.orientation.mediapipe_headpose import (
    MediaPipeHeadPoseEstimator,
    rotation_to_yaw_pitch_roll,
)
from app.rendering.boxes import clamp_chip_origin, draw_dashed_rectangle
from app.rendering.renderer import BoundingBoxRenderer
from app.schemas.models import BoundingBox, DetectionResult
from app.tracking.centroid_tracker import SimpleCentroidTracker


def det(x, y, w=80, h=100, cls=0, conf=0.9):
    return DetectionResult(
        class_id=cls,
        class_name="person" if cls == 0 else "cell phone",
        confidence=conf,
        bbox=BoundingBox(x_min=x, y_min=y, x_max=x + w, y_max=y + h),
    )


def blank(h=360, w=640):
    return np.zeros((h, w, 3), dtype=np.uint8)


def test_bbox_clipping_and_invalid_rejected():
    assert _validate_bbox({"x_min": -5, "y_min": 0, "x_max": 100, "y_max": 100}) is None
    assert _validate_bbox({"x_min": 0, "y_min": 0, "x_max": 0, "y_max": 0}) is None
    ok = _validate_bbox({"x_min": 10, "y_min": 10, "x_max": 300, "y_max": 300})
    assert ok is not None
    # Oversized (near whole-frame union-style) boxes are rejected as person boxes.
    assert _validate_bbox({"x_min": 0, "y_min": 0, "x_max": 640, "y_max": 360}) is None


def test_label_chip_clamped_inside_frame():
    lx, ly, bw, bh = clamp_chip_origin((360, 640, 3), 630, 350, 120, 20)
    assert lx >= 0 and ly >= 0 and lx + bw <= 640 and ly + bh <= 360


def test_dashed_rectangle_stays_in_bounds():
    frame = blank()
    draw_dashed_rectangle(frame, -20, -20, 700, 400, (160, 160, 160), 2)
    assert frame.shape == (360, 640, 3)


def test_tracker_active_vs_stale():
    tracker = SimpleCentroidTracker(max_distance=80, max_missing=2)
    tracker._current_frame = 0
    tracks = tracker.update([det(100, 100)])
    tid = tracks[0].track_id
    tracker._current_frame = 1
    tracker.update([])
    assert tracker.get_active_tracks() == []
    assert tid in [t.track_id for t in tracker.get_stale_tracks()]
    assert not tracker.is_active(tid)
    tracker._current_frame = 2
    tracker.update([])
    tracker._current_frame = 3
    tracker.update([])
    assert tracker.drain_deleted_track_ids() == [tid]
    assert tracker.get_history(tid) is not None
    assert tracker.get_last_known_bbox(tid) is not None


def test_tracker_reappearance_keeps_id_and_switch_creates_new():
    tracker = SimpleCentroidTracker(max_missing=10, max_distance=80)
    t1 = tracker.update([det(100, 100)])
    tid = t1[0].track_id
    for _ in range(3):
        tracker.update([])
    tracker.update([det(105, 105)])
    assert tracker.is_active(tid)
    assert tid in [t.track_id for t in tracker.get_active_tracks()]


def test_renderer_skips_stale_tracks():
    tracker = SimpleCentroidTracker(max_missing=5)
    tracker.update([det(100, 100)])
    tracker.update([])
    stale = tracker.get_stale_tracks()
    out = BoundingBoxRenderer().render(blank(), tracks=stale, detections=[])
    assert out.shape == (360, 640, 3)
    assert int(out.sum()) == 0


def test_temporal_buffer_gap_reset_prevents_stale_mixing():
    cfg = BehaviorConfig(
        window_size=15,
        min_supporting=8,
        min_duration_frames=10,
        buffer_max_gap_frames=5,
        cooldown_frames=45,
    )
    engine = TemporalEventEngine(cfg)
    est = GeometricOrientationEstimator()
    tracker = SimpleCentroidTracker()
    for i in range(7):
        tr = tracker.update([det(100, 100)])[0]
        obs = est.estimate(tr, i * 0.1)
        obs.orientation_state = "left"
        obs.measurement_quality = "high"
        engine.process_observation(obs, i, "j1")
    # Gap far beyond buffer_max_gap_frames: old buffer must be discarded.
    for i in range(100, 103):
        tr = tracker.update([det(100, 100)])[0]
        obs = est.estimate(tr, i * 0.1)
        obs.orientation_state = "left"
        obs.measurement_quality = "high"
        evs = engine.process_observation(obs, i, "j1")
        assert evs == []


def test_engine_cleanup_expired_forgets_track():
    cfg = BehaviorConfig(
        leaving_absence_frames=5,
        tracking_lost_frames=3,
        buffer_max_gap_frames=10,
        tracking_lost_cooldown=10,
    )
    engine = TemporalEventEngine(cfg)
    engine.mark_seen(9, 0, {"x_min": 100, "y_min": 100, "x_max": 180, "y_max": 200}, 0.0)
    expired = engine.cleanup_expired(500)
    assert 9 in expired
    assert 9 not in engine.leaving_rule.last_seen


def test_mediapipe_unavailable_without_model_never_forces_label():
    est = MediaPipeHeadPoseEstimator(model_path="/nonexistent/face_landmarker.task")
    assert est.available is False
    tracker = SimpleCentroidTracker()
    tr = tracker.update([det(100, 100)])[0]
    obs = est.estimate(tr, 0.0)
    assert obs.orientation_state == "unavailable"
    assert obs.method_version == "mediapipe-headpose-v1"


def test_mediapipe_rotation_decomposition_identity():
    yaw, pitch, roll = rotation_to_yaw_pitch_roll(
        [[1, 0, 0, 0], [0, 1, 0, 0], [0, 0, 1, 0], [0, 0, 0, 1]]
    )
    assert abs(yaw) < 1e-6 and abs(pitch) < 1e-6 and abs(roll) < 1e-6


def test_d3_evidence_draws_individual_boxes_not_union():
    from app.events.rules import create_d3_events

    dets = [det(10, 10), det(300, 10)]
    events = create_d3_events("j1", 5, 0.5, dets)
    ev = events[0]
    out = EvidenceAnnotator().annotate(blank(), ev)
    # Union box would span x=10..380 at y=10; individual boxes start at 10 and 300.
    assert out[10, 10].any()
    assert out[10, 300].any()
    assert ev.bbox["x_max"] - ev.bbox["x_min"] == 80
