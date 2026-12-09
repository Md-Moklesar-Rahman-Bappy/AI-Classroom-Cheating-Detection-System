import math

from ..schemas.models import DetectionResult
from .models import DetectionEvent


def _centroid(bbox: dict) -> tuple[float, float]:
    return ((bbox["x_min"] + bbox["x_max"]) / 2, (bbox["y_min"] + bbox["y_max"]) / 2)


def _bbox_dict(bbox) -> dict:
    if hasattr(bbox, "model_dump"):
        return bbox.model_dump()
    if isinstance(bbox, dict):
        return dict(bbox)
    return dict(bbox)


def _iou(a: dict, b: dict) -> float:
    x1 = max(a["x_min"], b["x_min"])
    y1 = max(a["y_min"], b["y_min"])
    x2 = min(a["x_max"], b["x_max"])
    y2 = min(a["y_max"], b["y_max"])
    if x2 <= x1 or y2 <= y1:
        return 0.0
    inter = (x2 - x1) * (y2 - y1)
    area_a = (a["x_max"] - a["x_min"]) * (a["y_max"] - a["y_min"])
    area_b = (b["x_max"] - b["x_min"]) * (b["y_max"] - b["y_min"])
    union = area_a + area_b - inter
    return inter / union if union > 0 else 0.0


def associate_phone_to_nearest_track(
    phone: DetectionResult, tracks: list, max_distance: float = 300
) -> tuple[int | None, dict | None]:
    if not tracks:
        return None, None
    pb = phone.bbox
    px, py = (pb.x_min + pb.x_max) / 2, (pb.y_min + pb.y_max) / 2
    best_id = None
    best_bbox = None
    best_dist = float("inf")
    for tr in tracks:
        tb = tr.bbox.bbox
        tx, ty = (tb.x_min + tb.x_max) / 2, (tb.y_min + tb.y_max) / 2
        dist = math.hypot(px - tx, py - ty)
        if dist < best_dist and dist < max_distance:
            best_dist = dist
            best_id = tr.track_id
            best_bbox = _bbox_dict(tb)
    return best_id, best_bbox


class MobilePhoneEventRule:
    def __init__(
        self,
        cooldown_frames: int = 30,
        conf_threshold: float = 0.40,
        min_width: int = 30,
        min_height: int = 30,
        min_area: int = 1200,
        aspect_min: float = 0.35,
        aspect_max: float = 2.20,
        cooldown_seconds: float | None = None,
    ):
        if cooldown_frames < 0:
            raise ValueError("cooldown_frames must be >=0")
        self.cooldown = cooldown_frames
        self.conf_threshold = conf_threshold
        self.min_width = min_width
        self.min_height = min_height
        self.min_area = min_area
        self.aspect_min = aspect_min
        self.aspect_max = aspect_max
        self.cooldown_seconds = cooldown_seconds
        self._last_event_frame: int | None = None
        self._last_event_time: float | None = None
        self._seen_count: int = 0
        self._filtered_count: int = 0

    def _passes_filters(self, d: DetectionResult) -> bool:
        if d.confidence < self.conf_threshold:
            self._filtered_count += 1
            return False
        w = d.bbox.x_max - d.bbox.x_min
        h = d.bbox.y_max - d.bbox.y_min
        if w < self.min_width or h < self.min_height:
            self._filtered_count += 1
            return False
        if w * h < self.min_area:
            self._filtered_count += 1
            return False
        aspect = w / max(1.0, h)
        if aspect < self.aspect_min or aspect > self.aspect_max:
            self._filtered_count += 1
            return False
        return True

    def should_emit(
        self,
        frame_index: int,
        detections: list[DetectionResult],
        timestamp: float | None = None,
    ) -> list[DetectionResult]:
        phones = [d for d in detections if d.class_id == 67 and self._passes_filters(d)]
        if not phones:
            return []
        if self.cooldown_seconds is not None and timestamp is not None:
            if (
                self._last_event_time is not None
                and (timestamp - self._last_event_time) < self.cooldown_seconds
            ):
                return []
            return phones
        if (
            self._last_event_frame is not None
            and (frame_index - self._last_event_frame) < self.cooldown
        ):
            return []
        return phones

    def record_emission(self, frame_index: int, timestamp: float | None = None) -> None:
        self._last_event_frame = frame_index
        if timestamp is not None:
            self._last_event_time = timestamp
        self._seen_count += 1

    def suppression_stats(self) -> dict:
        return {
            "events_emitted": self._seen_count,
            "filtered": self._filtered_count,
            "cooldown": self.cooldown,
            "conf_threshold": self.conf_threshold,
            "min_area": self.min_area,
            "aspect_range": [self.aspect_min, self.aspect_max],
        }


class MultiplePersonsRule:
    """Informational scene observation, emitted once per multi-person episode.

    A new observation is emitted only at an episode start (person count rises
    to the threshold) or when the count changes after the cooldown. Continuous
    multi-person presence does not repeat D3 events.
    """

    def __init__(
        self,
        threshold: int = 2,
        iou_threshold: float = 0.3,
        cooldown_frames: int = 90,
        cooldown_seconds: float | None = None,
    ):
        self.threshold = threshold
        self.iou_threshold = iou_threshold
        self.cooldown = cooldown_frames
        self.cooldown_seconds = cooldown_seconds
        self._last_event_frame: int | None = None
        self._last_event_time: float | None = None
        self._episode_active = False
        self._last_count = 0

    def _in_cooldown(self, frame_index: int, timestamp: float | None = None) -> bool:
        if self.cooldown_seconds is not None and timestamp is not None:
            return (
                self._last_event_time is not None
                and (timestamp - self._last_event_time) < self.cooldown_seconds
            )
        return (
            self._last_event_frame is not None
            and (frame_index - self._last_event_frame) < self.cooldown
        )

    def should_emit(
        self,
        frame_index: int,
        detections: list[DetectionResult],
        tracks: list | None = None,
        timestamp: float | None = None,
    ) -> bool:
        persons = [d for d in detections if d.class_id == 0]
        count = len(persons)
        if count < self.threshold:
            self._episode_active = False
            self._last_count = count
            return False
        if not self._episode_active:
            self._episode_active = True
            self._last_count = count
            return not self._in_cooldown(frame_index, timestamp)
        if count != self._last_count and not self._in_cooldown(frame_index, timestamp):
            self._last_count = count
            return True
        return False

    def record_emission(self, frame_index: int, timestamp: float | None = None) -> None:
        self._last_event_frame = frame_index
        if timestamp is not None:
            self._last_event_time = timestamp


def create_events_for_detections(
    job_id: str,
    frame_index: int,
    timestamp: float,
    detections: list[DetectionResult],
    tracks: list | None = None,
) -> list[DetectionEvent]:
    events: list[DetectionEvent] = []
    for d in detections:
        if d.class_id != 67:
            continue
        track_id, track_bbox = None, None
        generation = 1
        if tracks is not None:
            track_id, track_bbox = associate_phone_to_nearest_track(d, tracks)
            for _tr in tracks:
                if getattr(_tr, "track_id", None) == track_id:
                    generation = int(getattr(_tr, "generation", 1) or 1)
                    break
        events.append(
            DetectionEvent.create_mobile_phone(
                job_id=job_id,
                frame_number=frame_index,
                timestamp_seconds=timestamp,
                class_id=d.class_id,
                class_name=d.class_name,
                confidence=d.confidence,
                bbox=_bbox_dict(d.bbox),
                track_id=track_id,
                associated_track_bbox=track_bbox,
                track_generation=generation,
            )
        )
    return events


def create_d3_events(
    job_id: str,
    frame_index: int,
    timestamp: float,
    detections: list[DetectionResult],
    tracks: list | None = None,
    seat_region: dict | None = None,
) -> list[DetectionEvent]:
    persons = [d for d in detections if d.class_id == 0]
    if len(persons) < 2:
        return []
    if seat_region:
        inside = []
        for p in persons:
            b = _bbox_dict(p.bbox)
            cx = (b["x_min"] + b["x_max"]) / 2
            cy = (b["y_min"] + b["y_max"]) / 2
            if (
                seat_region["x_min"] <= cx <= seat_region["x_max"]
                and seat_region["y_min"] <= cy <= seat_region["y_max"]
            ):
                inside.append(p)
        if len(inside) < 2:
            return []
        persons = inside
    person_bboxes = [_bbox_dict(p.bbox) for p in persons]
    primary = max(persons, key=lambda p: p.confidence)
    bbox = _bbox_dict(primary.bbox)
    track_ids = [t.track_id for t in (tracks or [])]
    avg_conf = sum(p.confidence for p in persons) / len(persons) if persons else 0.9
    return [
        DetectionEvent.create_multiple_persons(
            job_id,
            frame_index,
            timestamp,
            bbox,
            track_ids=track_ids,
            confidence=avg_conf,
            person_bboxes=person_bboxes,
            person_count=len(persons),
        )
    ]
