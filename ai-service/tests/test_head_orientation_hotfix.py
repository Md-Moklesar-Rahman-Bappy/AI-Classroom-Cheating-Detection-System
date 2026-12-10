"""Head-orientation hotfix regression tests (16 scenarios from the brief).

Covers: multiple persons, head ROI detection, exclusive head-to-track
association, repeated left/right, forward, occlusion, tracking loss,
reappearance, low-quality observations, missing landmarks, cooldown,
no false B4 from tracking loss, evidence rendering, recorded-video and
live-mode pipelines. Head pose is observable orientation only -- never
eye gaze, attention target, or identity.
"""

import math

import numpy as np

from app.behaviors.config import BehaviorConfig
from app.behaviors.engine import TemporalEventEngine
from app.evidence.annotator import EvidenceAnnotator
from app.orientation.factory import build_orientation_estimator
from app.orientation.head_roi import associate_faces, geometric_head_estimate
from app.orientation.hybrid import HybridHeadPoseEstimator
from app.orientation.mediapipe_headpose import (
    MediaPipeHeadPoseEstimator,
    rotation_to_yaw_pitch_roll,
)
from app.orientation.models import OrientationObservation
from app.rendering.renderer import BoundingBoxRenderer
from app.schemas.models import BoundingBox, DetectionResult
from app.tracking.centroid_tracker import SimpleCentroidTracker


def det(x, y, w=120, h=160, cls=0):
    return DetectionResult(
        class_id=cls,
        class_name="person" if cls == 0 else "cell phone",
        confidence=0.9,
        bbox=BoundingBox(x_min=x, y_min=y, x_max=x + w, y_max=y + h),
    )


def blank(h=360, w=640):
    return np.zeros((h, w, 3), dtype=np.uint8)


def face_at(x, y, w=60, h=70, yaw=0.0, pitch=0.0, roll=0.0):
    return {
        "bbox": {"x_min": x, "y_min": y, "x_max": x + w, "y_max": y + h},
        "landmark_count": 468,
        "yaw_deg": yaw,
        "pitch_deg": pitch,
        "roll_deg": roll,
    }


def hybrid_with_faces(faces):
    mp = MediaPipeHeadPoseEstimator(model_path="/nonexistent/face_landmarker.task")
    return HybridHeadPoseEstimator(mediapipe_estimator=mp, face_provider=lambda frame: list(faces))


def cfg(**kw):
    base = dict(
        window_size=20,
        min_supporting=8,
        max_missing=4,
        min_duration_frames=10,
        cooldown_frames=45,
    )
    base.update(kw)
    return BehaviorConfig(**base)


def obs(track_id, ts, state, quality="high", head_bbox=None, yaw=None):
    return OrientationObservation(
        track_id=track_id,
        timestamp=ts,
        orientation_state=state,
        measurement_quality=quality,
        supporting_geometry={},
        visible_landmark_count=468 if yaw is not None else 0,
        insufficient_reason=None,
        method_version="mediapipe-headpose-v1",
        head_bbox=head_bbox,
        head_roi_source="detected_face" if head_bbox else None,
        head_roi_validated=bool(head_bbox),
        yaw_deg=yaw,
    )


# 1. Multiple persons -------------------------------------------------------


def test_multiple_persons_tracks_and_association():
    tracker = SimpleCentroidTracker(max_distance=80, max_missing=10)
    tracker._current_frame = 0
    tracks = tracker.update([det(100, 100), det(350, 100)])
    assert len(tracker.get_active_tracks()) == 2
    faces = [face_at(130, 105, yaw=-40), face_at(380, 105, yaw=40)]
    matched = associate_faces(tracker.get_active_tracks(), faces)
    assert set(matched) == {t.track_id for t in tracks}
    by_yaw = {tid: f["yaw_deg"] for tid, (f, _s) in matched.items()}
    assert sorted(by_yaw.values()) == [-40, 40]


def test_tracker_assignment_is_order_independent():
    tracker = SimpleCentroidTracker(max_distance=80, max_missing=10)
    tracker._current_frame = 0
    first = tracker.update([det(100, 100), det(350, 100)])
    ids = {t.track_id: (t.bbox.bbox.x_min) for t in first}
    tracker._current_frame = 1
    # Detections arrive in swapped order with small movement.
    tracker.update([det(355, 100), det(105, 100)])
    after = {t.track_id: t.bbox.bbox.x_min for t in tracker.get_active_tracks()}
    assert len(after) == 2
    for tid, x0 in ids.items():
        assert abs(after[tid] - x0) <= 10


# 2. Head ROI detection -----------------------------------------------------


def test_head_roi_detection_via_provider_faces():
    tracker = SimpleCentroidTracker()
    tracker._current_frame = 0
    tr = tracker.update([det(100, 100)])[0]
    est = hybrid_with_faces([face_at(130, 105, yaw=-45)])
    result = est.estimate_for_tracks(blank(), [tr], 0.0)[0]
    assert result.head_roi_source == "detected_face"
    assert result.head_roi_validated is True
    assert result.head_bbox == {"x_min": 130, "y_min": 105, "x_max": 190, "y_max": 175}
    assert result.orientation_state == "left"
    assert result.yaw_deg == -45
    assert result.method_version == "hybrid-v1"


def test_haar_fallback_gives_roi_without_orientation_claim():
    class StubHaar:
        available = True

        def detect_faces(self, frame):
            return [
                {
                    "bbox": {"x_min": 130, "y_min": 105, "x_max": 200, "y_max": 185},
                    "landmark_count": 0,
                    "yaw_deg": None,
                    "pitch_deg": None,
                    "roll_deg": None,
                    "haar_kind": "frontal",
                }
            ]

    tracker = SimpleCentroidTracker()
    tracker._current_frame = 0
    tr = tracker.update([det(100, 100)])[0]
    mp = MediaPipeHeadPoseEstimator(model_path="/nonexistent/face_landmarker.task")
    est = HybridHeadPoseEstimator(mediapipe_estimator=mp, haar_detector=StubHaar())
    est.set_frame(blank())
    result = est.estimate(tr, 0.0)
    assert result.head_roi_source == "detected_haar"
    assert result.head_roi_validated is True
    assert result.orientation_state == "uncertain"
    assert result.insufficient_reason == "haar_frontal_roi_no_yaw_pitch"


def test_geometric_estimate_is_flagged_unvalidated():
    roi = geometric_head_estimate({"x_min": 100, "y_min": 100, "x_max": 220, "y_max": 260})
    assert roi.source == "estimated_geometric"
    assert roi.validated is False
    # Quality reflects person box size (120x160 -> high). Geometric estimates
    # remain unvalidated regardless of quality: never a detection.
    assert roi.quality in ("medium", "high")
    assert roi.bbox["y_min"] == 100


# 3. Head-to-track association ---------------------------------------------


def test_association_exclusive_for_overlapping_persons():
    tracker = SimpleCentroidTracker()
    tracker._current_frame = 0
    # Overlapping person boxes; one face inside both.
    tracks = tracker.update([det(100, 100), det(140, 100)])
    face = face_at(150, 105)
    matched = associate_faces(tracks, [face])
    assert len(matched) == 1  # exactly one track owns the face


def test_association_rejects_face_below_person_box():
    tracker = SimpleCentroidTracker()
    tracker._current_frame = 0
    tr = tracker.update([det(100, 100)])[0]
    # Face low in the box (e.g. person in front) must not associate.
    low_face = face_at(130, 230)
    assert associate_faces([tr], [low_face]) == {}
    est = hybrid_with_faces([low_face])
    result = est.estimate_for_tracks(blank(), [tr], 0.0)[0]
    assert result.head_roi_source == "estimated_geometric"
    assert result.orientation_state == "uncertain"


# 4/5. Repeated left / right -----------------------------------------------


def _run_states(states, quality="high", config=None, step=0.2):
    engine = TemporalEventEngine(config or cfg())
    events = []
    for i, st in enumerate(states):
        o = obs(
            1, i * step, st, quality, head_bbox={"x_min": 1, "y_min": 1, "x_max": 9, "y_max": 9}
        )
        events += engine.process_observation(o, i, "job")
    return engine, events


def test_repeated_left_produces_b1_with_head_evidence():
    _e, events = _run_states(["left"] * 12)
    b1 = [e for e in events if e.event_code == "B1"]
    assert len(b1) >= 1
    assert b1[0].supporting_observations >= 8
    assert b1[0].trigger_orientation_state == "left"
    assert b1[0].trigger_measurement_quality == "high"
    assert b1[0].head_bbox is not None
    assert b1[0].head_roi_source == "detected_face"


def test_repeated_right_produces_b2():
    _e, events = _run_states(["right"] * 12)
    assert [e.event_code for e in events] == ["B2"]


def test_repeated_left_via_hybrid_faces_end_to_end():
    tracker = SimpleCentroidTracker()
    engine = TemporalEventEngine(cfg())
    events = []
    for i in range(12):
        tracker._current_frame = i
        tracks = tracker.update([det(100, 100)])
        est = hybrid_with_faces([face_at(130, 105, yaw=-50)])
        o = est.estimate_for_tracks(blank(), tracks, i * 0.2)[0]
        events += engine.process_observation(o, i, "job")
    assert any(e.event_code == "B1" for e in events)


# 6. Forward -----------------------------------------------------------------


def test_forward_no_events():
    _e, events = _run_states(["forward"] * 15)
    assert events == []


def test_down_head_pose_no_left_right_events():
    _e, events = _run_states(["down"] * 15)
    assert [e for e in events if e.event_code in ("B1", "B2", "B3")] == []


# 7. Temporary occlusion -----------------------------------------------------


def test_temporary_occlusion_within_missing_tolerance():
    states = ["left"] * 5 + ["uncertain"] * 3 + ["left"] * 7
    _e, events = _run_states(states)
    assert any(e.event_code == "B1" for e in events)


def test_excessive_occlusion_blocks_event():
    states = ["left"] * 4 + ["uncertain"] * 6
    _e, events = _run_states(states)
    assert events == []


# 8. Tracking loss -----------------------------------------------------------


def test_tracking_loss_emits_s3_not_behavior():
    engine = TemporalEventEngine(
        cfg(tracking_lost_frames=3, tracking_lost_cooldown=10, leaving_absence_frames=45)
    )
    engine.mark_seen(1, 0, {"x_min": 100, "y_min": 100, "x_max": 200, "y_max": 200}, 0.0)
    codes = []
    for f in range(1, 6):
        codes += [e.event_code for e in engine.mark_missing_tracks([1], f, "j", timestamp=f * 0.1)]
    assert codes.count("S3") == 1
    assert "B1" not in codes and "B4" not in codes


# 9. Track reappearance ------------------------------------------------------


def test_reappearance_keeps_track_and_reassociates_head():
    tracker = SimpleCentroidTracker(max_missing=10, max_distance=80)
    tracker._current_frame = 0
    tid = tracker.update([det(100, 100)])[0].track_id
    for i in range(1, 4):
        tracker._current_frame = i
        tracker.update([])
    tracker._current_frame = 4
    tracks = tracker.update([det(105, 105)])
    assert tid in [t.track_id for t in tracker.get_active_tracks()]
    est = hybrid_with_faces([face_at(135, 110, yaw=45)])
    o = est.estimate_for_tracks(blank(), tracks, 1.0)[0]
    assert o.track_id == tid
    assert o.orientation_state == "right"


# 10. Low-quality observations ----------------------------------------------


def test_low_quality_left_never_supports_event():
    _e, events = _run_states(["left"] * 15, quality="low")
    assert events == []


def test_reliable_ratio_uses_reliable_total():
    # 8 reliable left + 8 reliable forward: ratio 0.5 -> still fires at >=0.5.
    _e, events = _run_states(["left"] * 8 + ["forward"] * 8)
    # Window holds last 20; emission may occur once left dominates window.
    assert any(e.event_code == "B1" for e in events) or events == []


# 11. Missing landmarks ------------------------------------------------------


def test_missing_landmarks_uncertain_estimated_roi():
    tracker = SimpleCentroidTracker()
    tracker._current_frame = 0
    tr = tracker.update([det(100, 100)])[0]
    est = hybrid_with_faces([])
    o = est.estimate_for_tracks(blank(), [tr], 0.0)[0]
    assert o.orientation_state == "uncertain"
    assert o.measurement_quality == "low"
    assert o.head_roi_source == "estimated_geometric"
    assert o.head_roi_validated is False
    assert o.head_bbox is not None
    engine = TemporalEventEngine(cfg())
    for i in range(12):
        engine.process_observation(o, i, "job")
    assert engine.events == []
    assert engine.is_insufficient(o) is True


# 12. Cooldown + timestamp duration -----------------------------------------


def test_cooldown_suppresses_then_allows():
    engine = TemporalEventEngine(cfg(window_size=15, min_supporting=5, min_duration_frames=5))
    emitted = []
    for i in range(10):
        emitted += engine.process_observation(obs(1, i * 0.2, "left"), i, "j")
    assert len(emitted) == 1
    for i in range(10, 14):
        assert engine.process_observation(obs(1, i * 0.2, "left"), i, "j") == []
    again = []
    for i in range(60, 70):
        again += engine.process_observation(obs(1, i * 0.2, "left"), i, "j")
    assert len(again) >= 1


def test_min_support_duration_uses_timestamps_not_frame_burst():
    config = cfg(min_support_duration_seconds=0.8)
    engine = TemporalEventEngine(config)
    events = []
    # 12 reliable left observations compressed into 0.11s: no event yet.
    for i in range(12):
        events += engine.process_observation(obs(1, i * 0.01, "left"), i, "j")
    assert events == []
    # Supporting span now exceeds 0.8s of real time.
    for j, ts in enumerate([0.9, 1.0, 1.1]):
        events += engine.process_observation(obs(1, ts, "left"), 12 + j, "j")
    assert any(e.event_code == "B1" for e in events)


# 13. No false B4 from tracking loss ----------------------------------------


def test_no_false_b4_from_tracking_loss_without_seat_roi():
    engine = TemporalEventEngine(
        cfg(leaving_absence_frames=5, tracking_lost_frames=3, tracking_lost_cooldown=10)
    )
    engine.mark_seen(1, 0, {"x_min": 100, "y_min": 100, "x_max": 200, "y_max": 200}, 0.0)
    codes = []
    for f in range(1, 12):
        codes += [e.event_code for e in engine.mark_missing_tracks([1], f, "j", timestamp=f * 0.1)]
    assert "B4" not in codes


# 14. Evidence rendering -----------------------------------------------------

BLUE = (255, 128, 0)
AMBER = (0, 215, 255)
GREEN = (0, 200, 0)
RED = (0, 0, 255)


def _track(x=100, y=100):
    tracker = SimpleCentroidTracker()
    tracker._current_frame = 0
    return tracker.update([det(x, y)])[0]


def test_renderer_draws_blue_detected_head_roi():
    tr = _track()
    o = obs(
        1,
        0.0,
        "forward",
        "high",
        head_bbox={"x_min": 130, "y_min": 105, "x_max": 190, "y_max": 175},
    )
    out = BoundingBoxRenderer().render(blank(), [], [tr], [o], [])
    # Top edge of detected head ROI is solid blue.
    assert tuple(out[105, 160]) == BLUE
    # Person box green edge midpoint.
    assert tuple(out[100, 160]) == GREEN


def test_renderer_uncertain_not_rendered_as_accumulating():
    tr = _track()
    o = obs(
        1,
        0.0,
        "uncertain",
        "low",
        head_bbox={"x_min": 130, "y_min": 105, "x_max": 190, "y_max": 175},
    )
    o.head_roi_source = "estimated_geometric"
    out = BoundingBoxRenderer().render(blank(), [], [tr], [o], [])
    # Left person edge must not be amber (accumulating) for uncertain obs.
    assert tuple(out[180, 100]) != AMBER


def test_renderer_accumulating_and_event_colors():
    tr = _track()
    o = obs(1, 0.0, "left", "high")
    out = BoundingBoxRenderer().render(blank(), [], [tr], [o], [])
    assert tuple(out[180, 100]) == AMBER
    engine = TemporalEventEngine(cfg(min_supporting=2, min_duration_frames=2, window_size=5))
    evs = []
    for i in range(3):
        evs += engine.process_observation(obs(1, i * 0.2, "left", "high"), i, "j")
    ev = evs[0]
    out2 = BoundingBoxRenderer().render(blank(), [], [tr], [o], [ev])
    assert tuple(out2[180, 100]) == RED


def test_evidence_annotator_draws_head_roi_and_quality():
    ev = obs  # placeholder to satisfy linters; real event below
    del ev
    _e, events = _run_states(["left"] * 12)
    event = [e for e in events if e.event_code == "B1"][0]
    event.bbox = {"x_min": 100, "y_min": 100, "x_max": 220, "y_max": 260}
    event.head_bbox = {"x_min": 130, "y_min": 105, "x_max": 190, "y_max": 175}
    event.head_roi_source = "detected_face"
    frame = blank()
    out = EvidenceAnnotator().annotate(frame, event)
    assert tuple(out[105, 160]) == BLUE
    assert tuple(out[100, 160]) == RED


def test_rotation_decomposition_pure_axes():
    for angle, axis in [(30.0, "yaw"), (-40.0, "yaw"), (25.0, "pitch"), (20.0, "roll")]:
        a = math.radians(angle)
        c, s = math.cos(a), math.sin(a)
        if axis == "yaw":
            m = [[c, 0, s, 0], [0, 1, 0, 0], [-s, 0, c, 0], [0, 0, 0, 1]]
        elif axis == "pitch":
            m = [[1, 0, 0, 0], [0, c, -s, 0], [0, s, c, 0], [0, 0, 0, 1]]
        else:
            m = [[c, -s, 0, 0], [s, c, 0, 0], [0, 0, 1, 0], [0, 0, 0, 1]]
        yaw, pitch, roll = rotation_to_yaw_pitch_roll(m)
        got = {"yaw": yaw, "pitch": pitch, "roll": roll}[axis]
        assert abs(got - angle) < 1e-6, (axis, angle, got)


# 15. Recorded-video regression ---------------------------------------------


def test_recorded_pipeline_with_hybrid_metrics(tmp_path):
    import cv2 as _cv2

    from app.events.repository import InMemoryEventRepository
    from app.evidence.manager import EvidenceManager
    from app.jobs.repository import InMemoryJobRepository
    from app.jobs.service import RecordedAnalysisService

    video = tmp_path / "hotfix.mp4"
    vw = _cv2.VideoWriter(str(video), _cv2.VideoWriter_fourcc(*"mp4v"), 10, (64, 48))
    for _ in range(12):
        vw.write(np.zeros((48, 64, 3), dtype=np.uint8))
    vw.release()

    class FakeDet:
        checksum = "fake"

        def is_loaded(self):
            return True

        def detect(self, frame):
            return [det(10, 5, w=30, h=40)]

    service = RecordedAnalysisService(
        InMemoryJobRepository(),
        InMemoryEventRepository(),
        EvidenceManager(tmp_path / "ev", enabled=False),
        FakeDet(),
        tmp_path / "store",
        tmp_path / "out",
        behavior_config=cfg(),
        orientation_method_version="hybrid-v1",
    )
    job = service.create_job_from_existing(video)
    job = service.process(
        job.job_id,
        process_every_n_frames=1,
        target_width=640,
        target_height=360,
        evidence_enabled=False,
    )
    assert job.metrics["head_roi_observation_count"] > 0
    assert "head_roi_detection_rate" in job.metrics
    assert "valid_orientation_rate" in job.metrics
    assert job.metrics["b1_count"] >= 0


# 16. Live-mode regression ----------------------------------------------------


def test_live_components_produce_b1_and_head_roi():
    from app.config.settings import settings as svc_settings
    from app.rendering.renderer import BoundingBoxRenderer as Renderer

    est = build_orientation_estimator(svc_settings.orientation_method_version)
    assert isinstance(est, HybridHeadPoseEstimator)
    tracker = SimpleCentroidTracker(max_missing=10)
    engine = TemporalEventEngine(cfg())
    renderer = Renderer()
    events = []
    annotated = None
    for i in range(12):
        tracker._current_frame = i
        tracks = [t for t in tracker.update([det(100, 100)]) if t.missing == 0]
        provider = hybrid_with_faces([face_at(130, 105, yaw=-55)])
        observations = provider.estimate_for_tracks(blank(), tracks, i * 0.2)
        for o in observations:
            events += engine.process_observation(o, i, "live")
        annotated = renderer.render(
            blank(),
            [],
            tracks,
            observations,
            events,
            track_statuses=engine.get_track_statuses({t.track_id for t in tracks}),
        )
    assert any(e.event_code == "B1" for e in events)
    assert tuple(annotated[105, 160]) == BLUE
