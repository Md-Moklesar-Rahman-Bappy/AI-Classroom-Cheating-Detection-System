from ..tracking.base import Track
from .base import OrientationEstimator
from .head_roi import geometric_head_estimate
from .models import OrientationObservation


class GeometricOrientationEstimator(OrientationEstimator):
    def __init__(
        self,
        left_threshold: float = -0.15,
        right_threshold: float = 0.15,
        backward_aspect: float = 1.8,
        method_version: str = "geometric-v1",
        backward_max_bbox_height: float = 140.0,
    ):
        self.left_threshold = left_threshold
        self.right_threshold = right_threshold
        self.backward_aspect = backward_aspect
        self.method_version = method_version
        self.backward_max_bbox_height = backward_max_bbox_height
        self._prev_centers: dict[int, tuple[float, float]] = {}

    def forget_track(self, track_id: int) -> None:
        self._prev_centers.pop(track_id, None)

    def estimate(self, track: Track, timestamp: float) -> OrientationObservation:
        bbox = track.bbox.bbox
        w = bbox.x_max - bbox.x_min
        h = bbox.y_max - bbox.y_min
        if w <= 0 or h <= 0:
            return OrientationObservation(
                track_id=track.track_id,
                timestamp=timestamp,
                orientation_state="unavailable",
                measurement_quality="unavailable",
                supporting_geometry={
                    "w": w,
                    "h": h,
                    "track_generation": getattr(track, "generation", 1),
                },
                visible_landmark_count=None,
                insufficient_reason="invalid_bbox",
                method_version=self.method_version,
            )
        person = {
            "x_min": float(bbox.x_min),
            "y_min": float(bbox.y_min),
            "x_max": float(bbox.x_max),
            "y_max": float(bbox.y_max),
        }
        _est = geometric_head_estimate(person)
        cx = (bbox.x_min + bbox.x_max) / 2
        cy = (bbox.y_min + bbox.y_max) / 2
        prev = self._prev_centers.get(track.track_id)
        self._prev_centers[track.track_id] = (cx, cy)

        # Use the ROI quality estimated from person box size for measurement.
        # geometric_head_estimate now assigns medium/high when the person
        # box is large enough; small boxes remain low.
        quality = _est.quality

        if prev is None:
            return OrientationObservation(
                track_id=track.track_id,
                timestamp=timestamp,
                orientation_state="uncertain",
                measurement_quality=quality,
                supporting_geometry={
                    "cx": cx,
                    "cy": cy,
                    "w": w,
                    "h": h,
                    "delta": 0,
                    "track_generation": getattr(track, "generation", 1),
                },
                visible_landmark_count=0,
                insufficient_reason="first_observation",
                method_version=self.method_version,
                head_bbox=_est.bbox,
                head_roi_source=_est.source,
                head_roi_validated=False,
            )

        prev_cx, _ = prev
        delta_norm = (cx - prev_cx) / max(w, 1)
        aspect = h / max(w, 1)

        reason = None
        tall_aspect = aspect > self.backward_aspect and h <= self.backward_max_bbox_height
        # A tall/narrow box alone is not evidence of looking backward: a
        # stable seated person produces exactly that shape. Require actual
        # centroid movement and non-low measurement quality; otherwise the
        # observation is uncertain rather than a forced backward label.
        if tall_aspect and quality != "low" and abs(delta_norm) >= abs(self.left_threshold):
            state = "backward"
        elif tall_aspect and abs(delta_norm) < abs(self.left_threshold):
            state = "uncertain"
            reason = "tall_bbox_aspect_only"
        elif delta_norm < self.left_threshold:
            state = "left"
        elif delta_norm > self.right_threshold:
            state = "right"
        else:
            state = "forward"

        if state == "uncertain" and reason is None:
            reason = "stable_forward"

        return OrientationObservation(
            track_id=track.track_id,
            timestamp=timestamp,
            orientation_state=state,
            measurement_quality=quality,
            supporting_geometry={
                "cx": cx,
                "cy": cy,
                "w": w,
                "h": h,
                "delta": delta_norm,
                "aspect": aspect,
                "track_generation": getattr(track, "generation", 1),
            },
            visible_landmark_count=0,
            insufficient_reason=reason,
            method_version=self.method_version,
            head_bbox=_est.bbox,
            head_roi_source=_est.source,
            head_roi_validated=False,
        )
