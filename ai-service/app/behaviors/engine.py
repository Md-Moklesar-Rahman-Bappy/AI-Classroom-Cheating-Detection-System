from ..orientation.models import OrientationObservation
from .config import BehaviorConfig
from .models import BehaviorEvent
from .rules import (
    ExcessiveHeadMovementRule,
    InsufficientEvidenceRule,
    LeavingSeatRule,
    LookingBackwardRule,
    RepeatedLookingLeftRule,
    RepeatedLookingRightRule,
    TrackingLostRule,
)


class TemporalEventEngine:
    def __init__(self, config: BehaviorConfig):
        self.config = config
        self.left_rule = RepeatedLookingLeftRule(config)
        self.right_rule = RepeatedLookingRightRule(config)
        self.backward_rule = LookingBackwardRule(config)
        self.head_movement_rule = ExcessiveHeadMovementRule(config)
        self.leaving_rule = LeavingSeatRule(config)
        self.tracking_lost_rule = TrackingLostRule(config)
        self.insufficient_rule = InsufficientEvidenceRule()
        self.events: list[BehaviorEvent] = []

    def _orientation_rules(self):
        return [self.left_rule, self.right_rule, self.backward_rule, self.head_movement_rule]

    def process_observation(
        self, obs: OrientationObservation, frame: int, job_id: str
    ) -> list[BehaviorEvent]:
        if isinstance(obs.supporting_geometry, dict):
            obs.supporting_geometry.setdefault("frame_number", frame)
        emitted: list[BehaviorEvent] = []
        for rule in self._orientation_rules():
            ev = rule.observe_with_job(obs, frame, job_id)
            if ev:
                ev.job_id = job_id
                self.events.append(ev)
                emitted.append(ev)

        if obs.orientation_state in ("uncertain", "unavailable"):
            pass

        return emitted

    def mark_seen(
        self,
        track_id: int,
        frame: int,
        bbox: dict | None = None,
        timestamp: float = 0,
        generation: int = 1,
    ):
        self.leaving_rule.mark_seen(
            track_id, frame, bbox=bbox, timestamp=timestamp, generation=generation
        )
        self.tracking_lost_rule.mark_seen(
            track_id, frame, bbox=bbox, timestamp=timestamp, generation=generation
        )

    def mark_missing_tracks(
        self,
        missing_ids: list[int],
        frame: int,
        job_id: str,
        timestamp: float = 0,
        *,
        occluded_ids: set[int] | None = None,
        camera_moved: bool = False,
        detector_failure: bool = False,
    ) -> list[BehaviorEvent]:
        emitted = []
        occluded_ids = occluded_ids or set()
        for tid in missing_ids:
            ev_lost = self.tracking_lost_rule.mark_missing(tid, frame, timestamp=timestamp)
            if ev_lost:
                ev_lost.job_id = job_id
                self.events.append(ev_lost)
                emitted.append(ev_lost)
                continue
            ev = self.leaving_rule.mark_missing(
                tid,
                frame,
                timestamp=timestamp,
                occluded=tid in occluded_ids,
                camera_moved=camera_moved,
                detector_failure=detector_failure,
            )
            if ev:
                ev.job_id = job_id
                self.events.append(ev)
                emitted.append(ev)
        return emitted

    def reset_orientation_track(self, track_id: int) -> None:
        for rule in self._orientation_rules():
            rule.reset_track(track_id)

    def forget_track(self, track_id: int) -> None:
        self.reset_orientation_track(track_id)
        self.leaving_rule.forget_track(track_id)
        self.tracking_lost_rule.forget_track(track_id)

    def cleanup_expired(self, frame: int) -> list[int]:
        threshold = self.config.leaving_absence_frames + max(
            self.config.buffer_max_gap_frames, self.config.tracking_lost_cooldown
        )
        expired = []
        for tid in list(self.leaving_rule.last_seen.keys()):
            if (frame - self.leaving_rule.last_seen[tid]) > threshold:
                expired.append(tid)
                self.forget_track(tid)
        return expired

    def is_insufficient(self, obs: OrientationObservation) -> bool:
        return self.insufficient_rule.check(obs)

    def get_track_status(self, track_id: int) -> dict:
        """Reliable-supporting snapshot for one track (renderer labels).

        All orientation rules buffer the same observations; the left rule's
        buffer is the canonical window. Counts include only medium/high
        quality observations, matching event emission.
        """
        buf = self.left_rule.buffers.get(track_id, [])
        counts: dict[str, int] = {}
        missing = 0
        for o in buf:
            if o.measurement_quality in ("medium", "high") and o.orientation_state not in (
                "uncertain",
                "unavailable",
            ):
                counts[o.orientation_state] = counts.get(o.orientation_state, 0) + 1
            else:
                missing += 1
        last = buf[-1] if buf else None
        return {
            "track_id": track_id,
            "supporting_by_state": counts,
            "reliable_total": sum(counts.values()),
            "missing": missing,
            "window": len(buf),
            "last_state": getattr(last, "orientation_state", None),
            "last_quality": getattr(last, "measurement_quality", None),
        }

    def get_track_statuses(self, track_ids) -> dict[int, dict]:
        return {tid: self.get_track_status(tid) for tid in track_ids}
