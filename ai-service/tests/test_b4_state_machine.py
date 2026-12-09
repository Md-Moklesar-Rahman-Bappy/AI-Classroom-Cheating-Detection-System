"""B4/S3 corrective semantics.

Missing-track duration alone is diagnostic S3 evidence only. B4 "Possible
Seat Departure" additionally requires a configured seat ROI, established
occupancy inside the ROI, and an observed departure outside it.
"""

from app.behaviors.config import BehaviorConfig
from app.behaviors.engine import TemporalEventEngine
from app.behaviors.rules import LeavingSeatRule, TrackingLostRule

SEAT = {"x_min": 0, "y_min": 0, "x_max": 200, "y_max": 200}
INSIDE = {"x_min": 10, "y_min": 10, "x_max": 100, "y_max": 100}
OUTSIDE = {"x_min": 400, "y_min": 10, "x_max": 490, "y_max": 100}


def _cfg(**kw):
    base = dict(
        leaving_absence_frames=45,
        tracking_lost_frames=15,
        tracking_lost_cooldown=30,
        cooldown_frames=45,
    )
    base.update(kw)
    return BehaviorConfig(**base)


def _seed_roi(rule_or_engine_mark_seen, tid=1, start=0):
    for i in range(start, start + 12):
        rule_or_engine_mark_seen(tid, i, INSIDE, i * 0.1)
    rule_or_engine_mark_seen(tid, start + 12, OUTSIDE, (start + 12) * 0.1)
    return start + 12


def test_missing_alone_emits_s3_never_b4():
    cfg = _cfg()
    rule = LeavingSeatRule(cfg)
    track = TrackingLostRule(cfg)
    rule.mark_seen(1, 0, INSIDE, 0.0)
    track.mark_seen(1, 0, INSIDE, 0.0)
    b4_events, s3_events = [], []
    for f in range(1, 100):
        s3 = track.mark_missing(1, f, f * 0.1)
        if s3:
            s3_events.append(s3)
        b4 = rule.mark_missing(1, f, f * 0.1)
        if b4:
            b4_events.append(b4)
    assert len(s3_events) == 1
    assert b4_events == []
    assert s3_events[0].requires_review is False


def test_roi_departure_emits_one_b4():
    cfg = _cfg(seat_region=SEAT)
    rule = LeavingSeatRule(cfg)
    last_seen = _seed_roi(lambda tid, f, b, t: rule.mark_seen(tid, f, b, t))
    b4_events = []
    for f in range(last_seen + 1, last_seen + 100):
        b4 = rule.mark_missing(1, f, f * 0.1)
        if b4:
            b4_events.append(b4)
    assert len(b4_events) == 1
    assert b4_events[0].frame_number >= last_seen + 45
    assert b4_events[0].experimental is True
    assert b4_events[0].seat_validation["seat_occupancy_observations"] >= 10


def test_return_resets_b4():
    cfg = _cfg(seat_region=SEAT)
    rule = LeavingSeatRule(cfg)
    last_seen = _seed_roi(lambda tid, f, b, t: rule.mark_seen(tid, f, b, t))
    b4_1 = None
    for f in range(last_seen + 1, last_seen + 60):
        b4 = rule.mark_missing(1, f, f * 0.1)
        if b4:
            b4_1 = b4
            break
    assert b4_1 is not None
    base = last_seen + 100
    last2 = _seed_roi(lambda tid, f, b, t: rule.mark_seen(tid, f, b, t), start=base)
    b4_2 = None
    for f in range(last2 + 1, last2 + 60):
        b4 = rule.mark_missing(1, f, f * 0.1)
        if b4:
            b4_2 = b4
            break
    assert b4_2 is not None
    assert b4_2.frame_number >= last2 + 45


def test_no_repeated_b4_while_absent():
    cfg = _cfg(seat_region=SEAT)
    engine = TemporalEventEngine(cfg)
    last_seen = _seed_roi(lambda tid, f, b, t: engine.mark_seen(tid, f, b, t))
    events = []
    for f in range(last_seen + 1, last_seen + 200):
        events.extend(engine.mark_missing_tracks([1], f, "job1", timestamp=f * 0.1))
    assert len([e for e in events if e.event_code == "S3"]) == 1
    assert len([e for e in events if e.event_code == "B4"]) == 1


def test_occlusion_blocks_b4():
    cfg = _cfg(seat_region=SEAT)
    rule = LeavingSeatRule(cfg)
    last_seen = _seed_roi(lambda tid, f, b, t: rule.mark_seen(tid, f, b, t))
    for f in range(last_seen + 1, last_seen + 60):
        assert rule.mark_missing(1, f, f * 0.1, occluded=True) is None


def test_evidence_single_pair_per_b4_state():
    cfg = BehaviorConfig(
        leaving_absence_frames=45, seat_region=SEAT, seat_occupancy_min_observations=2
    )
    rule = LeavingSeatRule(cfg)
    rule.mark_seen(1, 0, INSIDE, 0.0)
    rule.mark_seen(1, 1, INSIDE, 0.1)
    rule.mark_seen(1, 2, OUTSIDE, 0.2)
    ev1 = rule.mark_missing(1, 50, 5.0)
    assert ev1 is not None
    assert ev1.two_frame_evidence is not None
    assert rule.mark_missing(1, 60, 6.0) is None
