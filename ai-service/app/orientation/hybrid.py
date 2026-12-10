"""Hybrid head-pose estimator (hybrid-v1).

Resolution order per frame:
1. MediaPipe Face Landmarker (if its model file is provisioned): detected
   face bbox + yaw/pitch/roll -> discrete head-pose state.
2. OpenCV Haar cascades (frontal + profile; bundled with OpenCV, no model
   file to provision): detected head bbox only. A frontal cascade hit says
   the face is broadly camera-facing and a profile hit says it is broadly
   turned, but neither yields a defensible left/right/down angle, so the
   state stays ``uncertain`` at medium/low quality with the reason recorded.
3. Geometric head *estimate* (top of person box): explicitly unvalidated,
   low quality, ``uncertain`` state. Person-centroid movement from
   geometric-v1 is deliberately NOT reported as head orientation here:
   a seated person turning their head barely moves the person bbox.

Faces are associated to anonymous tracks exclusively (one face per track)
via :func:`associate_faces`. No facial recognition/identity is used.
Head pose is not eye gaze and says nothing about the target of attention.
"""

import os

from ..core.logging import get_logger
from ..tracking.base import Track
from .base import OrientationEstimator
from .head_roi import (
    HEAD_SOURCE_DETECTED_FACE,
    HEAD_SOURCE_DETECTED_HAAR,
    associate_faces,
    geometric_head_estimate,
)
from .mediapipe_headpose import MediaPipeHeadPoseEstimator
from .models import OrientationObservation

logger = get_logger(__name__)

METHOD_VERSION = "hybrid-v1"


def _person_dict(track: Track) -> dict:
    b = track.bbox.bbox
    return {
        "x_min": float(b.x_min),
        "y_min": float(b.y_min),
        "x_max": float(b.x_max),
        "y_max": float(b.y_max),
    }


class HaarHeadDetector:
    """Bundled-cascade head detector. Returns face dicts like MediaPipe."""

    def __init__(self, min_face_px: float = 24.0):
        self.min_face_px = float(min_face_px)
        self._frontal = None
        self._profile = None
        self.available = False
        try:
            import cv2

            base = cv2.data.haarcascades
            frontal_path = os.path.join(base, "haarcascade_frontalface_default.xml")
            profile_path = os.path.join(base, "haarcascade_profileface.xml")
            if os.path.isfile(frontal_path):
                self._frontal = cv2.CascadeClassifier(frontal_path)
            if os.path.isfile(profile_path):
                self._profile = cv2.CascadeClassifier(profile_path)
            self.available = self._frontal is not None or self._profile is not None
        except Exception as exc:  # pragma: no cover - environment dependent
            logger.warning(f"Haar head detector unavailable: {exc}")
            self.available = False

    def detect_faces(self, frame_bgr) -> list[dict]:
        if not self.available or frame_bgr is None:
            return []
        import cv2

        gray = cv2.cvtColor(frame_bgr, cv2.COLOR_BGR2GRAY)
        faces: list[dict] = []
        seen: list[dict] = []

        def _collect(rects, kind):
            for x, y, w, h in rects or []:
                if w < self.min_face_px or h < self.min_face_px:
                    continue
                fb = {
                    "x_min": float(x),
                    "y_min": float(y),
                    "x_max": float(x + w),
                    "y_max": float(y + h),
                }
                # Drop near-duplicate boxes (frontal+profile often agree).
                dup = False
                for prev in seen:
                    pb = prev["bbox"]
                    ix = max(0.0, min(fb["x_max"], pb["x_max"]) - max(fb["x_min"], pb["x_min"]))
                    iy = max(0.0, min(fb["y_max"], pb["y_max"]) - max(fb["y_min"], pb["y_min"]))
                    inter = ix * iy
                    union = (
                        w * h + (pb["x_max"] - pb["x_min"]) * (pb["y_max"] - pb["y_min"]) - inter
                    )
                    if union > 0 and inter / union > 0.4:
                        dup = True
                        break
                if dup:
                    continue
                face = {
                    "bbox": fb,
                    "landmark_count": 0,
                    "yaw_deg": None,
                    "pitch_deg": None,
                    "roll_deg": None,
                    "haar_kind": kind,
                }
                seen.append(face)
                faces.append(face)

        if self._frontal is not None and not self._frontal.empty():
            _collect(
                self._frontal.detectMultiScale(gray, scaleFactor=1.1, minNeighbors=5),
                "frontal",
            )
        if self._profile is not None and not self._profile.empty():
            _collect(
                self._profile.detectMultiScale(gray, scaleFactor=1.1, minNeighbors=5),
                "profile",
            )
            # Profile cascades are typically trained for one facing side;
            # the mirrored pass catches the other side. Direction left vs
            # right is NOT inferred from this (see module docstring).
            flipped = cv2.flip(gray, 1)
            fw = gray.shape[1]
            rects = self._profile.detectMultiScale(flipped, scaleFactor=1.1, minNeighbors=5)
            mirrored = [(fw - (x + w), y, w, h) for x, y, w, h in (rects or [])]
            _collect(mirrored, "profile_mirrored")
        return faces


class HybridHeadPoseEstimator(OrientationEstimator):
    def __init__(
        self,
        mediapipe_estimator: MediaPipeHeadPoseEstimator | None = None,
        haar_detector: HaarHeadDetector | None = None,
        face_provider=None,
        method_version: str = METHOD_VERSION,
    ):
        self.method_version = method_version
        self.mediapipe = mediapipe_estimator or MediaPipeHeadPoseEstimator(
            method_version="mediapipe-headpose-v1"
        )
        self.haar = haar_detector if haar_detector is not None else HaarHeadDetector()
        self.face_provider = face_provider
        self._frame_faces: list[dict] | None = None
        self._frame_source: str | None = None
        self.last_inference_ms: float | None = None

    @property
    def mediapipe_available(self) -> bool:
        return bool(self.mediapipe and self.mediapipe.available)

    def forget_track(self, track_id: int) -> None:
        return None

    def detect_faces(self, frame_bgr) -> list[dict]:
        if self.face_provider is not None:
            return list(self.face_provider(frame_bgr) or [])
        if self.mediapipe_available:
            return self.mediapipe.detect_faces(frame_bgr)
        return self.haar.detect_faces(frame_bgr)

    def set_frame(self, frame_bgr) -> None:
        if self.face_provider is not None:
            self._frame_faces = list(self.face_provider(frame_bgr) or [])
            self._frame_source = "provider"
        elif self.mediapipe_available:
            self._frame_faces = self.mediapipe.detect_faces(frame_bgr)
            self._frame_source = HEAD_SOURCE_DETECTED_FACE
            self.last_inference_ms = self.mediapipe.last_inference_ms
        else:
            self._frame_faces = self.haar.detect_faces(frame_bgr)
            self._frame_source = HEAD_SOURCE_DETECTED_HAAR

    def estimate(self, track: Track, timestamp: float) -> OrientationObservation:
        base = dict(
            track_id=track.track_id, timestamp=timestamp, method_version=self.method_version
        )
        person = _person_dict(track)
        generation = getattr(track, "generation", 1)
        faces = self._frame_faces if self._frame_faces is not None else []
        matched = associate_faces([track], faces)
        hit = matched.get(track.track_id)
        if hit is None:
            est = geometric_head_estimate(person)
            return OrientationObservation(
                orientation_state="uncertain",
                measurement_quality="low",
                supporting_geometry={
                    "head_roi_source": est.source,
                    "head_bbox": est.bbox,
                    "track_generation": generation,
                    "mediapipe_available": self.mediapipe_available,
                },
                visible_landmark_count=0,
                insufficient_reason=(
                    "no_head_detected_geometric_estimate_only"
                    if not self.mediapipe_available
                    else "no_face_matched_to_track"
                ),
                head_bbox=est.bbox,
                head_roi_source=est.source,
                head_roi_validated=False,
                **base,
            )
        face, score = hit
        fb = face["bbox"]
        if self._frame_source == HEAD_SOURCE_DETECTED_FACE and face.get("yaw_deg") is not None:
            return self.mediapipe._estimate_with_face(track, face, score, timestamp)  # noqa: SLF001
        # MediaPipe face without pose matrix, provider face with angles, or Haar.
        if face.get("yaw_deg") is not None and face.get("pitch_deg") is not None:
            pseudo = MediaPipeHeadPoseEstimator.__new__(MediaPipeHeadPoseEstimator)
            pseudo.yaw_threshold = self.mediapipe.yaw_threshold
            pseudo.pitch_down_threshold = self.mediapipe.pitch_down_threshold
            pseudo.min_face_width_px = 0.0
            pseudo.method_version = self.method_version
            pseudo.last_inference_ms = self.last_inference_ms
            obs = pseudo._estimate_with_face(track, face, score, timestamp)  # noqa: SLF001
            obs.method_version = self.method_version
            return obs
        kind = face.get("haar_kind") or "unknown"
        face_w = fb["x_max"] - fb["x_min"]
        quality = "medium" if face_w >= 48 else "low"
        # Correct source attribution: MediaPipe faces (even without pose)
        # are detected_face; Haar faces are detected_haar.
        roi_source = (
            HEAD_SOURCE_DETECTED_FACE
            if self._frame_source == HEAD_SOURCE_DETECTED_FACE
            else HEAD_SOURCE_DETECTED_HAAR
        )
        reason_suffix = (
            "roi_no_yaw_pitch"
            if roi_source == HEAD_SOURCE_DETECTED_FACE
            else f"haar_{kind}_roi_no_yaw_pitch"
        )
        return OrientationObservation(
            orientation_state="uncertain",
            measurement_quality=quality,
            supporting_geometry={
                "face_bbox": fb,
                "face_width_px": face_w,
                "head_roi_source": roi_source,
                "haar_kind": kind,
                "match_score": score,
                "mediapipe_available": self.mediapipe_available,
                "track_generation": generation,
            },
            visible_landmark_count=int(face.get("landmark_count") or 0),
            insufficient_reason=reason_suffix,
            head_bbox=dict(fb),
            head_roi_source=roi_source,
            head_roi_validated=True,
            **base,
        )

    def estimate_for_tracks(self, frame_bgr, tracks: list[Track], timestamp: float):
        self.set_frame(frame_bgr)
        if self._frame_source == HEAD_SOURCE_DETECTED_FACE and self.mediapipe_available:
            matched = associate_faces(tracks, self._frame_faces or [])
            out = []
            for tr in tracks:
                face, score = matched.get(tr.track_id, (None, None))
                if face is not None and face.get("yaw_deg") is not None:
                    obs = self.mediapipe._estimate_with_face(
                        tr, face, score, timestamp
                    )  # noqa: SLF001
                    obs.method_version = self.method_version
                    out.append(obs)
                else:
                    # Keep hybrid semantics (Haar/geometric fallback below).
                    self._frame_faces = self._frame_faces
                    out.append(self._estimate_one(tr, face, score, timestamp, matched))
            return out
        matched = associate_faces(tracks, self._frame_faces or [])
        return [
            self._estimate_one(tr, *matched.get(tr.track_id, (None, None)), timestamp, matched)
            for tr in tracks
        ]

    def _estimate_one(self, track, face, score, timestamp, matched) -> OrientationObservation:
        # Reuse estimate() but with the exclusive match already computed:
        # temporarily narrow faces to the single matched face for this track.
        saved = self._frame_faces
        try:
            self._frame_faces = [face] if face is not None else []
            return self.estimate(track, timestamp)
        finally:
            self._frame_faces = saved
