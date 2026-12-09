"""Single construction point for orientation estimators.

Used by both recorded analysis and live sessions so the two modes cannot
drift (live previously hardcoded geometric-v1 while recorded honoured the
configured method). Method selection:
- ``hybrid-v1`` (default): MediaPipe if provisioned, else Haar ROI, else
  geometric-estimate ROI with uncertain state.
- ``mediapipe*``: MediaPipe only (unavailable observations when no model).
- anything else (``geometric-v1``): legacy person-centroid estimator.
"""

from .geometric import GeometricOrientationEstimator
from .hybrid import HybridHeadPoseEstimator
from .mediapipe_headpose import MediaPipeHeadPoseEstimator


def build_orientation_estimator(
    method_version: str = "hybrid-v1",
    face_model_path: str | None = None,
    left_threshold: float = -0.15,
    right_threshold: float = 0.15,
    backward_aspect: float = 1.8,
    backward_max_bbox_height: float = 140.0,
):
    method = str(method_version or "hybrid-v1")
    if method.startswith("hybrid"):
        mp = MediaPipeHeadPoseEstimator(
            model_path=face_model_path or None, method_version="mediapipe-headpose-v1"
        )
        return HybridHeadPoseEstimator(mediapipe_estimator=mp, method_version=method)
    if method.startswith("mediapipe"):
        return MediaPipeHeadPoseEstimator(model_path=face_model_path or None, method_version=method)
    return GeometricOrientationEstimator(
        left_threshold=left_threshold,
        right_threshold=right_threshold,
        backward_aspect=backward_aspect,
        backward_max_bbox_height=backward_max_bbox_height,
        method_version=method,
    )
