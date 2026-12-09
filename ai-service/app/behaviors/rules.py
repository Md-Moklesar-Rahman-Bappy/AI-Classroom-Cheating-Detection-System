import uuid

from ..orientation.models import OrientationObservation
from .config import BehaviorConfig
from .models import (
    BEHAVIOR_CATEGORY_MAP,
    BEHAVIOR_CODE_MAP,
    BEHAVIOR_LABEL_MAP,
    BehaviorEvent,
    TwoFrameEvidence,
)


class TemporalRule:
    def __init__(self, config: BehaviorConfig):
        self.config = config
        self.buffers: dict[int, list[OrientationObservation]] = {}
        self.last_event_frame: dict[int, int] = {}
        self.last_event_time: dict[int, float] = {}
        self.active_events: dict[int, bool] = {}
        self._last_observed_frame: dict[int, int] = {}
        self._last_observed_time: dict[int, float] = {}

    def _buffer_for(self, track_id: int) -> list[OrientationObservation]:
        return self.buffers.setdefault(track_id, [])

    def _prepare_buffer(
        self, track_id: int, frame: int, timestamp: float | None = None
    ) -> list[OrientationObservation]:
        gap_seconds = self.config.buffer_max_gap_seconds
        last_time = self._last_observed_time.get(track_id)
        if (
            gap_seconds is not None
            and timestamp is not None
            and last_time is not None
            and (timestamp - last_time) > gap_seconds
        ):
            self.buffers[track_id] = []
        else:
            last = self._last_observed_frame.get(track_id)
            if (
                gap_seconds is None
                and last is not None
                and self.config.buffer_max_gap_frames > 0
                and (frame - last) > self.config.buffer_max_gap_frames
            ):
                self.buffers[track_id] = []
        self._last_observed_frame[track_id] = frame
        if timestamp is not None:
            self._last_observed_time[track_id] = timestamp
        return self._buffer_for(track_id)

    def reset_track(self, track_id: int) -> None:
        self.buffers.pop(track_id, None)
        self.last_event_frame.pop(track_id, None)
        self.last_event_time.pop(track_id, None)
        self.active_events.pop(track_id, None)
        self._last_observed_frame.pop(track_id, None)
        self._last_observed_time.pop(track_id, None)

    def _should_suppress(self, track_id: int, frame: int, timestamp: float | None = None) -> bool:
        if self.config.cooldown_seconds is not None and timestamp is not None:
            last_time = self.last_event_time.get(track_id)
            if last_time is not None:
                return (timestamp - last_time) < self.config.cooldown_seconds
        last = self.last_event_frame.get(track_id)
        if last is None:
            return False
        return (frame - last) < self.config.cooldown_frames

    def _record_emission(self, track_id: int, frame: int, timestamp: float | None = None) -> None:
        self.last_event_frame[track_id] = frame
        if timestamp is not None:
            self.last_event_time[track_id] = timestamp

    def _prune(self, track_id: int):
        buf = self._buffer_for(track_id)
        if len(buf) > self.config.window_size:
            self.buffers[track_id] = buf[-self.config.window_size :]

    # --- reliability helpers (head-orientation hotfix) ---
    # Only medium/high-quality observations may support a reviewable event.
    # Low-quality or uncertain/unavailable observations count as missing
    # (insufficient evidence), never as supporting behaviour.
    @staticmethod
    def _reliable(obs) -> bool:
        return getattr(obs, "measurement_quality", None) in ("medium", "high")

    def _supporting(self, buf, state: str) -> list:
        return [o for o in buf if o.orientation_state == state and self._reliable(o)]

    def _missing_count(self, buf) -> int:
        n = 0
        for o in buf:
            if o.orientation_state in ("uncertain", "unavailable"):
                n += 1
            elif not self._reliable(o):
                n += 1
        return n

    def _reliable_total(self, buf) -> int:
        return sum(
            1
            for o in buf
            if self._reliable(o) and o.orientation_state not in ("uncertain", "unavailable")
        )

    def _duration_ok(self, supporting: list) -> bool:
        need = getattr(self.config, "min_support_duration_seconds", None)
        if need is None or len(supporting) < 2:
            return need is None
        ts = [float(o.timestamp) for o in supporting]
        if any(ts[i] < ts[i - 1] for i in range(1, len(ts))):
            return False
        return (ts[-1] - ts[0]) >= need

    def observe(self, obs: OrientationObservation, frame: int) -> BehaviorEvent | None:
        raise NotImplementedError

    def _make_event(
        self,
        track_id: int,
        job_id: str,
        typ: str,
        buf: list[OrientationObservation],
        frame: int,
        missing: int,
    ) -> BehaviorEvent:
        start = buf[0]
        end = buf[-1]
        # Source frame of the first buffered observation. The engine/job
        # service stamps frame_number into supporting_geometry; the legacy
        # frame-len+1 fallback is only for direct callers without stamps
        # (values are processed-observation indices there, not source frames
        # under frame skipping).
        start_frame = frame - len(buf) + 1
        if isinstance(start.supporting_geometry, dict) and isinstance(
            start.supporting_geometry.get("frame_number"), int
        ):
            start_frame = int(start.supporting_geometry["frame_number"])
        code = BEHAVIOR_CODE_MAP.get(typ, "B1")
        label = BEHAVIOR_LABEL_MAP.get(typ, typ)
        category = BEHAVIOR_CATEGORY_MAP.get(code, "behavior")
        bbox = (
            end.supporting_geometry.get("bbox")
            if isinstance(end.supporting_geometry, dict)
            else None
        )
        _state_by_type = {
            "Repeated Looking Left": "left",
            "Repeated Looking Right": "right",
            "Looking Backward": "backward",
        }
        _trigger_state = _state_by_type.get(typ)
        if _trigger_state is not None:
            supporting_obs = self._supporting(buf, _trigger_state)
        else:
            supporting_obs = [
                o
                for o in buf
                if o.orientation_state in ("left", "right", "backward") and self._reliable(o)
            ]
        supporting = len(supporting_obs)
        trigger_obs = supporting_obs[-1] if supporting_obs else end
        _generation = 1
        if isinstance(end.supporting_geometry, dict):
            _g = end.supporting_geometry.get("track_generation")
            if isinstance(_g, int) and _g >= 1:
                _generation = _g
        return BehaviorEvent(
            event_id=str(uuid.uuid4()),
            job_id=job_id,
            track_id=track_id,
            event_type=typ,
            event_code=code,
            event_label=label,
            event_category=category,
            start_frame=start_frame,
            end_frame=frame,
            start_time=start.timestamp,
            end_time=end.timestamp,
            frame_number=frame,
            timestamp_seconds=end.timestamp,
            bbox=bbox,
            observation_count=len(buf),
            supporting_observations=supporting,
            missing_observations=missing,
            track_generation=_generation,
            config_version=self.config.config_version,
            method_version=end.method_version,
            explanation=f"{typ} with {len(buf)} obs window, min_supporting={self.config.min_supporting}, missing={missing}",
            head_bbox=(
                dict(trigger_obs.head_bbox) if getattr(trigger_obs, "head_bbox", None) else None
            ),
            head_roi_source=getattr(trigger_obs, "head_roi_source", None),
            trigger_orientation_state=getattr(trigger_obs, "orientation_state", None),
            trigger_measurement_quality=getattr(trigger_obs, "measurement_quality", None),
            yaw_deg=getattr(trigger_obs, "yaw_deg", None),
            pitch_deg=getattr(trigger_obs, "pitch_deg", None),
            roll_deg=getattr(trigger_obs, "roll_deg", None),
        )


class RepeatedLookingLeftRule(TemporalRule):
    def observe(self, obs: OrientationObservation, frame: int) -> BehaviorEvent | None:
        return self.observe_with_job(obs, frame, "")

    def observe_with_job(self, obs, frame, job_id):
        buf = self._prepare_buffer(obs.track_id, frame, obs.timestamp)
        buf.append(obs)
        self._prune(obs.track_id)
        if self._should_suppress(obs.track_id, frame, obs.timestamp):
            return None
        supporting = self._supporting(buf, "left")
        missing = self._missing_count(buf)
        reliable_total = self._reliable_total(buf)
        if (
            len(supporting) >= self.config.min_supporting
            and missing <= self.config.max_missing
            and len(buf) >= self.config.min_duration_frames
            and reliable_total > 0
            and len(supporting) / reliable_total >= 0.5
            and self._duration_ok(supporting)
        ):
            self._record_emission(obs.track_id, frame, obs.timestamp)
            return self._make_event(
                obs.track_id, job_id, "Repeated Looking Left", buf, frame, missing
            )
        return None


class RepeatedLookingRightRule(TemporalRule):
    def observe_with_job(self, obs, frame, job_id):
        buf = self._prepare_buffer(obs.track_id, frame, obs.timestamp)
        buf.append(obs)
        self._prune(obs.track_id)
        if self._should_suppress(obs.track_id, frame, obs.timestamp):
            return None
        supporting = self._supporting(buf, "right")
        missing = self._missing_count(buf)
        reliable_total = self._reliable_total(buf)
        if (
            len(supporting) >= self.config.min_supporting
            and missing <= self.config.max_missing
            and len(buf) >= self.config.min_duration_frames
            and reliable_total > 0
            and len(supporting) / reliable_total >= 0.5
            and self._duration_ok(supporting)
        ):
            self._record_emission(obs.track_id, frame, obs.timestamp)
            return self._make_event(
                obs.track_id, job_id, "Repeated Looking Right", buf, frame, missing
            )
        return None


class LookingBackwardRule(TemporalRule):
    def observe_with_job(self, obs, frame, job_id):
        buf = self._prepare_buffer(obs.track_id, frame, obs.timestamp)
        buf.append(obs)
        self._prune(obs.track_id)
        if self._should_suppress(obs.track_id, frame, obs.timestamp):
            return None
        supporting = self._supporting(buf, "backward")
        missing = self._missing_count(buf)
        reliable_total = self._reliable_total(buf)
        if (
            len(supporting) >= max(3, self.config.min_supporting // 2)
            and missing <= self.config.max_missing
            and len(buf) >= self.config.min_duration_frames
            and reliable_total > 0
            and len(supporting) / reliable_total >= 0.3
            and self._duration_ok(supporting)
        ):
            self._record_emission(obs.track_id, frame, obs.timestamp)
            return self._make_event(obs.track_id, job_id, "Looking Backward", buf, frame, missing)
        return None


class ExcessiveHeadMovementRule(TemporalRule):
    def observe_with_job(self, obs, frame, job_id):
        buf = self._prepare_buffer(obs.track_id, frame, obs.timestamp)
        buf.append(obs)
        window = self.config.head_movement_window or self.config.window_size
        if len(buf) > window:
            self.buffers[obs.track_id] = buf[-window:]
            buf = self.buffers[obs.track_id]
        if self._should_suppress(obs.track_id, frame, obs.timestamp):
            return None
        if len(buf) < max(6, window // 2):
            return None
        switches = 0
        valid_states = {"left", "right", "backward", "forward"}
        filtered = [
            o.orientation_state
            for o in buf
            if o.orientation_state in valid_states and self._reliable(o)
        ]
        if len(filtered) < 4:
            return None
        for i in range(1, len(filtered)):
            if filtered[i] != filtered[i - 1]:
                if {filtered[i], filtered[i - 1]} <= {"left", "right"} or "backward" in {
                    filtered[i],
                    filtered[i - 1],
                }:
                    switches += 1
        covers_lr = "left" in filtered and "right" in filtered
        instability = switches >= self.config.head_movement_switch_threshold and covers_lr
        if instability:
            missing = self._missing_count(buf)
            if missing <= self.config.max_missing:
                self._record_emission(obs.track_id, frame, obs.timestamp)
                return self._make_event(
                    obs.track_id, job_id, "Excessive Head Movement", buf, frame, missing
                )
        return None


def _centroid_inside_seat(bbox: dict | None, seat_region: dict | None) -> bool | None:
    if not bbox or not seat_region:
        return None
    try:
        cx = (float(bbox["x_min"]) + float(bbox["x_max"])) / 2
        cy = (float(bbox["y_min"]) + float(bbox["y_max"])) / 2
        return bool(
            float(seat_region["x_min"]) <= cx <= float(seat_region["x_max"])
            and float(seat_region["y_min"]) <= cy <= float(seat_region["y_max"])
        )
    except Exception:
        return None


class LeavingSeatRule(TemporalRule):
    def __init__(self, config: BehaviorConfig):
        super().__init__(config)
        self.absence: dict[int, int] = {}
        self.last_seen: dict[int, int] = {}
        self.last_known_bbox: dict[int, dict] = {}
        self.last_seen_time: dict[int, float] = {}
        self.last_known_frame: dict[int, int] = {}
        self.state: dict[int, str] = {}
        self.b4_emitted: dict[int, bool] = {}
        self.seat_seen_count: dict[int, int] = {}
        self.seat_inside_count: dict[int, int] = {}
        self.seat_outside_after_inside_count: dict[int, int] = {}
        self.seat_validation_history: dict[int, dict] = {}
        self.absence_ticks: dict[int, int] = {}
        self.generations: dict[int, int] = {}

    def _reset_seat_counts(self, track_id: int) -> None:
        self.seat_seen_count[track_id] = 0
        self.seat_inside_count[track_id] = 0
        self.seat_outside_after_inside_count[track_id] = 0

    def seat_validation(self, track_id: int) -> dict:
        return {
            "seat_region_configured": bool(self.config.seat_region),
            "requires_roi": bool(self.config.b4_requires_seat_roi),
            "seat_occupancy_observations": int(self.seat_inside_count.get(track_id, 0)),
            "required_occupancy_observations": int(self.config.seat_occupancy_min_observations),
            "observed_departure_observations": int(
                self.seat_outside_after_inside_count.get(track_id, 0)
            ),
            "required_departure_observations": int(
                self.config.seat_departure_min_outside_observations
            ),
            "experimental": True,
        }

    def mark_seen(
        self,
        track_id: int,
        frame: int,
        bbox: dict | None = None,
        timestamp: float = 0,
        generation: int = 1,
    ):
        self.last_seen[track_id] = frame
        self.last_known_frame[track_id] = frame
        self.absence[track_id] = 0
        self.absence_ticks[track_id] = 0
        if generation:
            self.generations[track_id] = generation
        prev = self.state.get(track_id, "PRESENT")
        if prev in ("ABSENT_PENDING", "ABSENT_CONFIRMED"):
            self._reset_seat_counts(track_id)
            self.state[track_id] = "PRESENT"
        else:
            self.state[track_id] = "PRESENT"
        self.b4_emitted[track_id] = False
        self.last_event_frame.pop(track_id, None)
        self.last_event_time.pop(track_id, None)
        if bbox is not None:
            self.last_known_bbox[track_id] = dict(bbox)
            self.seat_seen_count[track_id] = self.seat_seen_count.get(track_id, 0) + 1
            inside = _centroid_inside_seat(bbox, self.config.seat_region)
            if inside is True:
                self.seat_inside_count[track_id] = self.seat_inside_count.get(track_id, 0) + 1
            elif inside is False and self.seat_inside_count.get(track_id, 0) > 0:
                self.seat_outside_after_inside_count[track_id] = (
                    self.seat_outside_after_inside_count.get(track_id, 0) + 1
                )
        if timestamp is not None:
            self.last_seen_time[track_id] = timestamp

    def forget_track(self, track_id: int) -> None:
        if track_id in self.last_seen:
            self.seat_validation_history[track_id] = {
                "last_seen_frame": self.last_seen.get(track_id),
                "last_known_bbox": self.last_known_bbox.get(track_id),
                "validation": self.seat_validation(track_id),
                "state": self.state.get(track_id),
            }
        for store in (
            self.absence,
            self.last_seen,
            self.last_known_bbox,
            self.last_seen_time,
            self.last_known_frame,
            self.state,
            self.b4_emitted,
            self.seat_seen_count,
            self.seat_inside_count,
            self.seat_outside_after_inside_count,
            self.absence_ticks,
            self.generations,
        ):
            store.pop(track_id, None)
        self.last_event_frame.pop(track_id, None)
        self.last_event_time.pop(track_id, None)

    def mark_missing(
        self,
        track_id: int,
        frame: int,
        timestamp: float = 0,
        *,
        occluded: bool = False,
        camera_moved: bool = False,
        detector_failure: bool = False,
    ) -> BehaviorEvent | None:
        if track_id not in self.last_seen:
            return None
        absence = frame - self.last_seen[track_id]
        self.absence[track_id] = absence
        ticks = self.absence_ticks.get(track_id, 0) + 1
        self.absence_ticks[track_id] = ticks
        absence_seconds = None
        last_time = self.last_seen_time.get(track_id)
        if timestamp is not None and last_time is not None:
            absence_seconds = max(0.0, timestamp - last_time)
        cur_state = self.state.get(track_id, "PRESENT")
        if cur_state == "PRESENT" and absence >= 1:
            self.state[track_id] = "ABSENT_PENDING"
            cur_state = "ABSENT_PENDING"
        if self.b4_emitted.get(track_id, False):
            return None
        if self._should_suppress(track_id, frame, timestamp):
            return None
        if occluded or camera_moved or detector_failure:
            return None
        if self.config.b4_requires_seat_roi and not self.config.seat_region:
            return None
        validation = self.seat_validation(track_id)
        if (
            validation["seat_occupancy_observations"]
            < validation["required_occupancy_observations"]
        ):
            return None
        if (
            validation["observed_departure_observations"]
            < validation["required_departure_observations"]
        ):
            return None
        if self.config.leaving_absence_seconds is not None and absence_seconds is not None:
            absent_long_enough = absence_seconds >= self.config.leaving_absence_seconds
        else:
            absent_long_enough = absence >= self.config.leaving_absence_frames
        if absent_long_enough:
            self._record_emission(track_id, frame, timestamp)
            self.state[track_id] = "ABSENT_CONFIRMED"
            self.b4_emitted[track_id] = True
            last_detection_frame = self.last_known_frame.get(track_id, self.last_seen[track_id])
            last_detection_timestamp = self.last_seen_time.get(track_id, 0)
            last_detection_bbox = self.last_known_bbox.get(track_id)
            two_frame_evidence = TwoFrameEvidence(
                trigger_frame_number=frame,
                trigger_timestamp=timestamp,
                last_detection_frame_number=last_detection_frame,
                last_detection_timestamp=last_detection_timestamp,
                last_detection_bbox=last_detection_bbox,
                absence_processed_frames=ticks,
                absence_seconds=absence_seconds,
                absence_source_frames=list(range(last_detection_frame + 1, frame)),
                bbox_format="xyxy",
                processed_frame_size={"width": 640, "height": 360},
                source_frame_size={"width": 64, "height": 48},
            )
            return BehaviorEvent(
                event_id=str(uuid.uuid4()),
                job_id="",
                track_id=track_id,
                event_type="Leaving Seat",
                event_code="B4",
                event_label="Possible Seat Departure",
                event_category="behavior",
                start_frame=self.last_seen[track_id],
                end_frame=frame,
                start_time=self.last_seen_time.get(track_id, 0),
                end_time=timestamp,
                frame_number=frame,
                timestamp_seconds=timestamp,
                bbox=last_detection_bbox,
                observation_count=ticks,
                supporting_observations=0,
                missing_observations=ticks,
                absence_seconds=absence_seconds,
                track_generation=self.generations.get(track_id, 1),
                config_version=self.config.config_version,
                method_version="centroid-v1",
                explanation=(
                    f"Possible Seat Departure - Requires Review (experimental): "
                    f"seat occupancy {validation['seat_occupancy_observations']} obs, "
                    f"observed departure {validation['observed_departure_observations']} obs, "
                    f"absence {absence} source frames / {ticks} processed observations"
                    + (f" / {absence_seconds:.2f}s" if absence_seconds is not None else "")
                ),
                two_frame_evidence=two_frame_evidence,
                last_detection_frame_number=last_detection_frame,
                last_detection_timestamp=last_detection_timestamp,
                last_detection_bbox=last_detection_bbox,
                trigger_frame_number=frame,
                trigger_timestamp=timestamp,
                absence_processed_frames=ticks,
                seat_validation=validation,
                experimental=True,
            )
        return None

    def observe_with_job(self, obs, frame, job_id):
        return None


class TrackingLostRule:
    def __init__(self, config: BehaviorConfig):
        self.config = config
        self.last_event_frame: dict[int, int] = {}
        self.last_seen: dict[int, int] = {}
        self.last_known_bbox: dict[int, dict] = {}
        self.last_seen_time: dict[int, float] = {}
        self.last_known_frame: dict[int, int] = {}
        self.state: dict[int, str] = {}
        self.s3_emitted: dict[int, bool] = {}
        self.history: dict[int, dict] = {}
        self.absence_ticks: dict[int, int] = {}
        self.generations: dict[int, int] = {}
        self.last_event_time: dict[int, float] = {}

    def forget_track(self, track_id: int) -> None:
        if track_id in self.last_seen:
            self.history[track_id] = {
                "last_seen_frame": self.last_seen.get(track_id),
                "last_known_bbox": self.last_known_bbox.get(track_id),
                "state": self.state.get(track_id),
            }
        for store in (
            self.last_seen,
            self.last_known_bbox,
            self.last_seen_time,
            self.last_known_frame,
            self.state,
            self.s3_emitted,
            self.absence_ticks,
            self.generations,
        ):
            store.pop(track_id, None)
        self.last_event_frame.pop(track_id, None)
        self.last_event_time.pop(track_id, None)

    def mark_seen(
        self,
        track_id: int,
        frame: int,
        bbox: dict | None = None,
        timestamp: float = 0,
        generation: int = 1,
    ):
        self.last_seen[track_id] = frame
        self.last_known_frame[track_id] = frame
        self.absence_ticks[track_id] = 0
        if generation:
            self.generations[track_id] = generation
        prev = self.state.get(track_id, "PRESENT")
        if prev in ("ABSENT_PENDING", "ABSENT_CONFIRMED"):
            self.state[track_id] = "RETURNED"
        else:
            self.state[track_id] = "PRESENT"
        self.s3_emitted[track_id] = False
        self.last_event_frame.pop(track_id, None)
        self.last_event_time.pop(track_id, None)
        if bbox is not None:
            self.last_known_bbox[track_id] = dict(bbox)
        if timestamp is not None:
            self.last_seen_time[track_id] = timestamp
        if self.state[track_id] == "RETURNED":
            self.state[track_id] = "PRESENT"

    def mark_missing(self, track_id: int, frame: int, timestamp: float = 0) -> BehaviorEvent | None:
        if track_id not in self.last_seen:
            return None
        absence = frame - self.last_seen[track_id]
        ticks = self.absence_ticks.get(track_id, 0) + 1
        self.absence_ticks[track_id] = ticks
        absence_seconds = None
        last_time = self.last_seen_time.get(track_id)
        if timestamp is not None and last_time is not None:
            absence_seconds = max(0.0, timestamp - last_time)
        cur_state = self.state.get(track_id, "PRESENT")
        if cur_state == "PRESENT" and absence >= 1:
            self.state[track_id] = "ABSENT_PENDING"
            cur_state = "ABSENT_PENDING"
        if self.s3_emitted.get(track_id, False):
            return None
        if self.config.tracking_lost_cooldown_seconds is not None and timestamp is not None:
            last_time_ev = self.last_event_time.get(track_id)
            if (
                last_time_ev is not None
                and (timestamp - last_time_ev) < self.config.tracking_lost_cooldown_seconds
            ):
                return None
        else:
            last = self.last_event_frame.get(track_id)
            if last is not None and (frame - last) < self.config.tracking_lost_cooldown:
                return None
        if self.config.tracking_lost_seconds is not None and absence_seconds is not None:
            in_window = absence_seconds >= self.config.tracking_lost_seconds and (
                self.config.leaving_absence_seconds is None
                or absence_seconds < self.config.leaving_absence_seconds
            )
        else:
            in_window = (
                absence >= self.config.tracking_lost_frames
                and absence < self.config.leaving_absence_frames
            )
        if in_window:
            self.last_event_frame[track_id] = frame
            if timestamp is not None:
                self.last_event_time[track_id] = timestamp
            self.state[track_id] = "ABSENT_PENDING"
            self.s3_emitted[track_id] = True
            last_detection_frame = self.last_known_frame.get(track_id, self.last_seen[track_id])
            last_detection_timestamp = self.last_seen_time.get(track_id, 0)
            last_detection_bbox = self.last_known_bbox.get(track_id)
            two_frame_evidence = TwoFrameEvidence(
                trigger_frame_number=frame,
                trigger_timestamp=timestamp,
                last_detection_frame_number=last_detection_frame,
                last_detection_timestamp=last_detection_timestamp,
                last_detection_bbox=last_detection_bbox,
                absence_processed_frames=ticks,
                absence_seconds=absence_seconds,
                absence_source_frames=list(range(last_detection_frame + 1, frame)),
                bbox_format="xyxy",
                processed_frame_size={"width": 640, "height": 360},
                source_frame_size={"width": 64, "height": 48},
            )
            return BehaviorEvent(
                event_id=str(uuid.uuid4()),
                job_id="",
                track_id=track_id,
                event_type="Tracking Lost",
                event_code="S3",
                event_label="Tracking Lost",
                event_category="system",
                start_frame=self.last_seen[track_id],
                end_frame=frame,
                start_time=self.last_seen_time.get(track_id, 0),
                end_time=timestamp,
                frame_number=frame,
                timestamp_seconds=timestamp,
                bbox=last_detection_bbox,
                observation_count=ticks,
                supporting_observations=0,
                missing_observations=ticks,
                absence_seconds=absence_seconds,
                track_generation=self.generations.get(track_id, 1),
                config_version=self.config.config_version,
                method_version="centroid-v1",
                explanation=f"Tracking Lost (diagnostic): absence {absence} source frames / {ticks} processed observations; insufficient evidence to infer seat departure",
                requires_review=False,
                two_frame_evidence=two_frame_evidence,
                last_detection_frame_number=last_detection_frame,
                last_detection_timestamp=last_detection_timestamp,
                last_detection_bbox=last_detection_bbox,
                trigger_frame_number=frame,
                trigger_timestamp=timestamp,
                absence_processed_frames=ticks,
            )
        return None

    def is_insufficient(self, obs: OrientationObservation) -> bool:
        return False


class InsufficientEvidenceRule:
    def check(self, obs: OrientationObservation) -> bool:
        return obs.orientation_state in ("uncertain", "unavailable") or obs.measurement_quality in (
            "low",
            "unavailable",
        )
