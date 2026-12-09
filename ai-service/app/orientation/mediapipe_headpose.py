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

from ..tracking.base import Track
from .base import OrientationEstimator
from .models import OrientationObservation

METHOD_VERSION = "mediapipe-headpose-v1"


def rotation_to_yaw_pitch_roll(matrix) -> tuple[float, float, float]:
    """Decompose a 4x4 facial transformation matrix to yaw/pitch/roll (deg)."""
    r = [[float(matrix[i][j]) for j in range(3)] for i in range(3)]
    yaw = math.degrees(math.atan2(r[2][0], r[0][0]))
    pitch = math.degrees(math.asin(max(-1.0, min(1.0, -r[2][1]))))
    roll = math.degrees(math.atan2(r[2][1], r[2][2]))
    return yaw, pitch, roll


class MediaPipeHeadPoseEstimator(OrientationEstimator):
    def __init__(
        self,
        model_path: str | None = None,
        yaw_threshold_deg: float = 25.0,
        pitch_down_threshold_deg: float = 20.0,
        min_face_width_px: float = 40.0,
        num_faces: int = 8,
        method_version: str = METHOD_VERSION,
    ):
        self.model_path = model_path or os.environ.get("MEDIAPIPE_FACE_MODEL_PATH", "")
        self.yaw_threshold = float(yaw_threshold_deg)
        self.pitch_down_threshold = float(pitch_down_threshold_deg)
        self.min_face_width_px = float(min_face_width_px)
        self.num_faces = int(num_faces)
        self.method_version = method_version
        self._landmarker = None
        self._init_error: str | None = None
        self.last_inference_ms: float | None = None
        self._frame_faces: list[dict] | None = None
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
        except Exception:
            return []
        self.last_inference_ms = (time.perf_counter() - start) * 1000.0
        faces = []
        matrices = getattr(result, "facial_transformation_matrixes", []) or []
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
        b = track.bbox.bbox
        pcx, pcy = (b.x_min + b.x_max) / 2, (b.y_min + b.y_max) / 2
        best, best_score = None, None
        for face in faces:
            fb = face["bbox"]
            fcx, fcy = (fb["x_min"] + fb["x_max"]) / 2, (fb["y_min"] + fb["y_max"]) / 2
            inside = b.x_min <= fcx <= b.x_max and b.y_min <= fcy <= b.y_max
            dist = math.hypot(fcx - pcx, fcy - pcy)
            score = (0 if inside else 1, dist)
            if best_score is None or score < best_score:
                best, best_score = face, score
        if best is None or best_score[0] != 0:
            return None
        return best

    def estimate(self, track: Track, timestamp: float) -> OrientationObservation:
        base = dict(
            track_id=track.track_id,
            timestamp=timestamp,
            method_version=self.method_version,
        )
        if not self.available:
            return OrientationObservation(
                orientation_state="unavailable",
                measurement_quality="unavailable",
                supporting_geometry={},
                visible_landmark_count=0,
                insufficient_reason=self._init_error or "unavailable",
                **base,
            )
        faces = self._frame_faces if self._frame_faces is not None else []
        face = self._match_face(track, faces)
        if face is None:
            return OrientationObservation(
                orientation_state="unavailable",
                measurement_quality="low",
                supporting_geometry={},
                visible_landmark_count=0,
                insufficient_reason="no_face_matched_to_track",
                **base,
            )
        fb = face["bbox"]
        face_w = fb["x_max"] - fb["x_min"]
        if face["yaw_deg"] is None or face_w < self.min_face_width_px:
            return OrientationObservation(
                orientation_state="uncertain",
                measurement_quality="low",
                supporting_geometry={"face_width_px": face_w, "yaw_deg": face["yaw_deg"]},
                visible_landmark_count=face["landmark_count"],
                insufficient_reason="face_too_small_or_no_pose_matrix",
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
            },
            visible_landmark_count=face["landmark_count"],
            insufficient_reason=None,
            **base,
        )

    def estimate_for_tracks(self, frame_bgr, tracks: list[Track], timestamp: float):
        self.set_frame(frame_bgr)
        return [self.estimate(tr, timestamp) for tr in tracks]
