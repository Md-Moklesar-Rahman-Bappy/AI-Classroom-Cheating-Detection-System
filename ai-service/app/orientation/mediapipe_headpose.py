"""MediaPipe Face Landmarker head-pose estimator (mediapipe-headpose-v1).

Opt-in alternative to geometric-v1. Head direction is *not* eye gaze and is
never evidence of intent. When the model file or the Tasks API is unavailable,
or no face can be matched to a track, the estimator returns
``unavailable``/``uncertain`` observations instead of forcing a label.
``backward`` is never emitted: a front-facing face landmarker cannot
defensibly distinguish turning fully backward.
"""

import math
import os
import time
from pathlib import Path

from ..core.logging import get_logger
from ..tracking.base import Track
from .base import OrientationEstimator
from .head_roi import HEAD_SOURCE_DETECTED_FACE, associate_faces, geometric_head_estimate
from .models import OrientationObservation

logger = get_logger(__name__)

METHOD_VERSION = "mediapipe-headpose-v1"


def rotation_to_yaw_pitch_roll(matrix) -> tuple[float, float, float]:
    """Decompose a 4x4 facial transformation matrix to yaw/pitch/roll (deg).

    Convention: intrinsic ZYX (yaw about Y, then pitch about X, then roll
    about Z), i.e. ``R = Rz(roll) @ Ry(yaw) @ Rx(pitch)`` with column
    vectors. Under this convention ``R[2][0] = -sin(yaw)``,
    ``R[2][1] = cos(yaw)sin(pitch)`` and ``R[1][0]/R[0][0]`` give roll.
    The previous decomposition mixed axes (pitch and roll both read
    ``R[2][1]``), which corrupts pitch/roll away from identity.
    """
    r = [[float(matrix[i][j]) for j in range(3)] for i in range(3)]
    yaw = math.degrees(math.atan2(-r[2][0], r[2][2]))
    pitch = math.degrees(math.asin(max(-1.0, min(1.0, r[2][1]))))
    roll = math.degrees(math.atan2(r[1][0], r[0][0]))
    return yaw, pitch, roll


def resolve_face_model_path(model_path: str | None = None) -> str:
    """Resolve the Face Landmarker model: explicit > env > bundled locations.

    Previously only the env var was honoured and the recorded/live services
    never passed a path, so dropping ``models/face_landmarker.task`` next to
    the service had no effect and the estimator stayed unavailable.
    """
    if model_path:
        return model_path
    env = os.environ.get("MEDIAPIPE_FACE_MODEL_PATH", "")
    if env:
        return env
    here = Path(__file__).resolve()
    candidates = [
        here.parents[2] / "models" / "face_landmarker.task",
        here.parents[1] / "models" / "face_landmarker.task",
        Path(os.path.expandvars(r"%TEMP%")) / "face_landmarker.task",
    ]
    for cand in candidates:
        if cand.is_file():
            return str(cand)
    return ""


class MediaPipeHeadPoseEstimator(OrientationEstimator):
    def __init__(
        self,
        model_path: str | None = None,
        yaw_threshold_deg: float = 25.0,
        pitch_down_threshold_deg: float = 20.0,
        min_face_width_px: float = 24.0,
        num_faces: int = 8,
        method_version: str = METHOD_VERSION,
    ):
        self.model_path = resolve_face_model_path(model_path)
        self.yaw_threshold = float(yaw_threshold_deg)
        self.pitch_down_threshold = float(pitch_down_threshold_deg)
        self.min_face_width_px = float(min_face_width_px)
        self.num_faces = int(num_faces)
        self.method_version = method_version
        self._landmarker = None
        self._init_error: str | None = None
        self.last_inference_ms: float | None = None
        self._frame_faces: list[dict] | None = None
        self._detect_error_logged = False
        self._init()

    def _init(self) -> None:
        if not self.model_path or not os.path.isfile(self.model_path):
            self._init_error = "model_missing"
            return
        try:
            import mediapipe as mp
            from mediapipe.tasks.python import vision
            from mediapipe.tasks.python.core.base_options import BaseOptions

            options = vision.FaceLandmarkerOptions(
                base_options=BaseOptions(model_asset_path=self.model_path),
                running_mode=vision.RunningMode.IMAGE,
                num_faces=self.num_faces,
                output_facial_transformation_matrixes=True,
            )
            self._landmarker = vision.FaceLandmarker.create_from_options(options)
            self._mp = mp
        except Exception as exc:  # pragma: no cover - environment dependent
            self._init_error = f"init_failed:{type(exc).__name__}"
            self._landmarker = None

    @property
    def available(self) -> bool:
        return self._landmarker is not None

    def forget_track(self, track_id: int) -> None:
        return None

    def detect_faces(self, frame_bgr) -> list[dict]:
        if self._landmarker is None or frame_bgr is None:
            return []
        import cv2

        rgb = cv2.cvtColor(frame_bgr, cv2.COLOR_BGR2RGB)
        h, w = frame_bgr.shape[:2]
        start = time.perf_counter()
        try:
            result = self._landmarker.detect(
                self._mp.Image(image_format=self._mp.ImageFormat.SRGB, data=rgb)
            )
        except Exception as exc:
            # Never silently swallow a Tasks-API breakage as "no faces":
            # log once so a version/API regression is visible in service logs.
            if not self._detect_error_logged:
                logger.warning(f"MediaPipe FaceLandmarker detect failed: {exc!r}")
                self._detect_error_logged = True
            return []
        self.last_inference_ms = (time.perf_counter() - start) * 1000.0
        faces = []
        # mediapipe <=1.0.x spells the result attribute "..._matrixes"; newer
        # builds may use "..._matrices". Accept both, prefer the installed one.
        matrices = (
            getattr(result, "facial_transformation_matrixes", None)
            or getattr(result, "facial_transformation_matrices", None)
            or []
        )
        for idx, landmarks in enumerate(getattr(result, "face_landmarks", []) or []):
            if not landmarks:
                continue
            xs = [lm.x * w for lm in landmarks]
            ys = [lm.y * h for lm in landmarks]
            yaw = pitch = roll = None
            if idx < len(matrices):
                yaw, pitch, roll = rotation_to_yaw_pitch_roll(matrices[idx])
            faces.append(
                {
                    "bbox": {
                        "x_min": min(xs),
                        "y_min": min(ys),
                        "x_max": max(xs),
                        "y_max": max(ys),
                    },
                    "landmark_count": len(landmarks),
                    "yaw_deg": yaw,
                    "pitch_deg": pitch,
                    "roll_deg": roll,
                }
            )
        return faces

    def set_frame(self, frame_bgr) -> None:
        self._frame_faces = self.detect_faces(frame_bgr)

    def _match_face(self, track: Track, faces: list[dict]) -> dict | None:
        # Legacy single-track path: exclusive association is only guaranteed
        # when callers use estimate_for_tracks()/the hybrid estimator.
        matched = associate_faces([track], faces)
        hit = matched.get(track.track_id)
        return hit[0] if hit else None

    def _estimate_with_face(
        self, track: Track, face: dict | None, score: float | None, timestamp: float
    ) -> OrientationObservation:
        base = dict(
            track_id=track.track_id, timestamp=timestamp, method_version=self.method_version
        )
        person = {
            "x_min": float(track.bbox.bbox.x_min),
            "y_min": float(track.bbox.bbox.y_min),
            "x_max": float(track.bbox.bbox.x_max),
            "y_max": float(track.bbox.bbox.y_max),
        }
        est = geometric_head_estimate(person)
        if face is None:
            return OrientationObservation(
                orientation_state="unavailable",
                measurement_quality="low",
                supporting_geometry={
                    "head_roi_source": est.source,
                    "head_bbox": est.bbox,
                    "track_generation": getattr(track, "generation", 1),
                },
                visible_landmark_count=0,
                insufficient_reason="no_face_matched_to_track",
                head_bbox=est.bbox,
                head_roi_source=est.source,
                head_roi_validated=False,
                **base,
            )
        fb = face["bbox"]
        face_w = fb["x_max"] - fb["x_min"]
        if face["yaw_deg"] is None or face_w < self.min_face_width_px:
            return OrientationObservation(
                orientation_state="uncertain",
                measurement_quality="low",
                supporting_geometry={
                    "face_width_px": face_w,
                    "yaw_deg": face["yaw_deg"],
                    "face_bbox": fb,
                    "head_roi_source": HEAD_SOURCE_DETECTED_FACE,
                    "match_score": score,
                    "track_generation": getattr(track, "generation", 1),
                },
                visible_landmark_count=face["landmark_count"],
                insufficient_reason="face_too_small_or_no_pose_matrix",
                head_bbox=dict(fb),
                head_roi_source=HEAD_SOURCE_DETECTED_FACE,
                head_roi_validated=True,
                yaw_deg=face["yaw_deg"],
                pitch_deg=face["pitch_deg"],
                roll_deg=face["roll_deg"],
                **base,
            )
        yaw, pitch, roll = face["yaw_deg"], face["pitch_deg"], face["roll_deg"]
        if yaw <= -self.yaw_threshold:
            state = "left"
        elif yaw >= self.yaw_threshold:
            state = "right"
        elif pitch <= -self.pitch_down_threshold:
            state = "down"
        else:
            state = "forward"
        quality = "high" if face_w >= 80 else "medium"
        return OrientationObservation(
            orientation_state=state,
            measurement_quality=quality,
            supporting_geometry={
                "yaw_deg": yaw,
                "pitch_deg": pitch,
                "roll_deg": roll,
                "face_bbox": fb,
                "face_width_px": face_w,
                "inference_ms": self.last_inference_ms,
                "head_roi_source": HEAD_SOURCE_DETECTED_FACE,
                "match_score": score,
                "track_generation": getattr(track, "generation", 1),
            },
            visible_landmark_count=face["landmark_count"],
            insufficient_reason=None,
            head_bbox=dict(fb),
            head_roi_source=HEAD_SOURCE_DETECTED_FACE,
            head_roi_validated=True,
            yaw_deg=yaw,
            pitch_deg=pitch,
            roll_deg=roll,
            **base,
        )

    def estimate(self, track: Track, timestamp: float) -> OrientationObservation:
        base = dict(
            track_id=track.track_id,
            timestamp=timestamp,
            method_version=self.method_version,
        )
        if not self.available:
            person = {
                "x_min": float(track.bbox.bbox.x_min),
                "y_min": float(track.bbox.bbox.y_min),
                "x_max": float(track.bbox.bbox.x_max),
                "y_max": float(track.bbox.bbox.y_max),
            }
            est = geometric_head_estimate(person)
            return OrientationObservation(
                orientation_state="unavailable",
                measurement_quality="unavailable",
                supporting_geometry={
                    "head_roi_source": est.source,
                    "head_bbox": est.bbox,
                    "track_generation": getattr(track, "generation", 1),
                },
                visible_landmark_count=0,
                insufficient_reason=self._init_error or "unavailable",
                head_bbox=est.bbox,
                head_roi_source=est.source,
                head_roi_validated=False,
                **base,
            )
        faces = self._frame_faces if self._frame_faces is not None else []
        face = self._match_face(track, faces)
        return self._estimate_with_face(track, face, None, timestamp)

    def estimate_for_tracks(self, frame_bgr, tracks: list[Track], timestamp: float):
        self.set_frame(frame_bgr)
        if not self.available:
            return [self.estimate(tr, timestamp) for tr in tracks]
        matched = associate_faces(tracks, self._frame_faces or [])
        out = []
        for tr in tracks:
            hit = matched.get(tr.track_id)
            face, score = hit if hit else (None, None)
            out.append(self._estimate_with_face(tr, face, score, timestamp))
        return out
