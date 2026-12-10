"""MediaPipe head-pose runtime-validation regressions.

Covers model provisioning pins (official GCS source + checksums), model
path resolution precedence, Face Landmarker result parsing under the
installed mediapipe 1.0.x Tasks API (including the
``facial_transformation_matrixes`` spelling), non-silent detect failures,
probe support for the per-track geometric-v1 API, and preservation of
unavailable/uncertain states when no model is provisioned. Real-model
tests skip when the gitignored weights are absent (CI without provisioning).
"""

import math
from types import SimpleNamespace

import numpy as np
import pytest

from app.orientation.factory import build_orientation_estimator
from app.orientation.geometric import GeometricOrientationEstimator
from app.orientation.hybrid import HybridHeadPoseEstimator
from app.orientation.mediapipe_headpose import (
    MediaPipeHeadPoseEstimator,
    resolve_face_model_path,
)
from app.schemas.models import BoundingBox, DetectionResult
from app.tracking.centroid_tracker import SimpleCentroidTracker
from scripts.head_pose_runtime_probe import observations_for
from scripts.provision_mediapipe_model import (
    ALLOWED_DOWNLOAD_HOST,
    DEFAULT_DEST,
    EXPECTED_MD5,
    EXPECTED_SHA256,
    EXPECTED_SIZE,
    MODEL_URL,
    download_model,
    verify_model_file,
)


def _track():
    tracker = SimpleCentroidTracker()
    tracker._current_frame = 0
    det = DetectionResult(
        class_id=0,
        class_name="person",
        confidence=0.9,
        bbox=BoundingBox(x_min=100, y_min=100, x_max=220, y_max=260),
    )
    return tracker.update([det])[0]


def _blank(h=360, w=640):
    return np.zeros((h, w, 3), dtype=np.uint8)


def _yaw_matrix(deg):
    a = math.radians(deg)
    c, s = math.cos(a), math.sin(a)
    return [[c, 0, s, 0], [0, 1, 0, 0], [-s, 0, c, 0], [0, 0, 0, 1]]


class _StubLandmarker:
    def __init__(self, result):
        self._result = result

    def detect(self, image):
        return self._result


def _estimator_with_stub(result):
    est = MediaPipeHeadPoseEstimator(model_path="/nonexistent/face_landmarker.task")
    est._landmarker = _StubLandmarker(result)
    est._mp = SimpleNamespace(
        Image=lambda image_format=None, data=None: data,
        ImageFormat=SimpleNamespace(SRGB="SRGB"),
    )
    return est


def _lm(x, y):
    return SimpleNamespace(x=x, y=y)


# Provisioning pins ----------------------------------------------------------


def test_provisioning_pins_point_at_official_gcs_model():
    assert MODEL_URL.startswith("https://")
    assert MODEL_URL.split("/")[2] == ALLOWED_DOWNLOAD_HOST == "storage.googleapis.com"
    assert "/mediapipe-models/face_landmarker/face_landmarker/float16/1/" in MODEL_URL
    assert EXPECTED_SIZE == 3758596
    assert len(EXPECTED_MD5) == 32
    assert len(EXPECTED_SHA256) == 64
    int(EXPECTED_MD5, 16)
    int(EXPECTED_SHA256, 16)


def test_verify_model_file_missing_and_corrupt(tmp_path):
    missing = verify_model_file(tmp_path / "face_landmarker.task")
    assert missing["exists"] is False
    assert missing["verified"] is False

    corrupt = tmp_path / "face_landmarker.task"
    corrupt.write_bytes(b"not the official model")
    result = verify_model_file(corrupt)
    assert result["exists"] is True
    assert result["verified"] is False
    assert result["sha256"] != EXPECTED_SHA256


def test_download_rejects_non_official_or_insecure_urls(tmp_path):
    with pytest.raises(ValueError, match="HTTPS"):
        download_model(
            "http://storage.googleapis.com/mediapipe-models/face_landmarker.task", tmp_path
        )
    with pytest.raises(ValueError, match="non-official"):
        download_model("https://example.invalid/face_landmarker.task", tmp_path)


@pytest.mark.skipif(not DEFAULT_DEST.is_file(), reason="MediaPipe model not provisioned")
def test_provisioned_model_matches_pinned_checksums():
    result = verify_model_file(DEFAULT_DEST)
    assert result["verified"] is True
    assert result["size"] == EXPECTED_SIZE


# Model path resolution ------------------------------------------------------


def test_model_path_env_and_explicit_precedence(monkeypatch):
    monkeypatch.setenv("MEDIAPIPE_FACE_MODEL_PATH", "/env/face_landmarker.task")
    assert resolve_face_model_path() == "/env/face_landmarker.task"
    assert resolve_face_model_path("/explicit/model.task") == "/explicit/model.task"

    monkeypatch.delenv("MEDIAPIPE_FACE_MODEL_PATH", raising=False)
    bundled = resolve_face_model_path()
    # No env and (usually) no bundled file: resolves empty, never a wrong path.
    assert bundled in ("", str(DEFAULT_DEST))


# Face Landmarker result parsing (mediapipe 1.0.x Tasks API) -----------------


def test_detect_faces_parses_matrixes_spelling():
    landmarks = [_lm(0.2, 0.2), _lm(0.5, 0.6), _lm(0.8, 0.3)]
    result = SimpleNamespace(
        face_landmarks=[landmarks],
        facial_transformation_matrixes=[_yaw_matrix(-45.0)],
    )
    faces = _estimator_with_stub(result).detect_faces(_blank())
    assert len(faces) == 1
    face = faces[0]
    assert face["landmark_count"] == 3
    assert face["bbox"]["x_min"] == pytest.approx(0.2 * 640)
    assert face["bbox"]["y_max"] == pytest.approx(0.6 * 360)
    assert face["yaw_deg"] == pytest.approx(-45.0, abs=1e-6)


def test_detect_faces_parses_matrices_spelling_fallback():
    landmarks = [_lm(0.25, 0.25), _lm(0.75, 0.75)]
    result = SimpleNamespace(
        face_landmarks=[landmarks],
        facial_transformation_matrices=[_yaw_matrix(30.0)],
    )
    faces = _estimator_with_stub(result).detect_faces(_blank())
    assert len(faces) == 1
    assert faces[0]["yaw_deg"] == pytest.approx(30.0, abs=1e-6)


def test_detect_failure_returns_empty_and_logs_once():
    class _Boom:
        def detect(self, image):
            raise RuntimeError("tasks api changed")

    est = MediaPipeHeadPoseEstimator(model_path="/nonexistent/face_landmarker.task")
    est._landmarker = _Boom()
    est._mp = SimpleNamespace(
        Image=lambda image_format=None, data=None: data,
        ImageFormat=SimpleNamespace(SRGB="SRGB"),
    )
    assert est.detect_faces(_blank()) == []
    assert est._detect_error_logged is True
    assert est.detect_faces(_blank()) == []


# Probe supports both estimator APIs ------------------------------------------


def test_probe_observations_for_geometric_per_track_api():
    obs = observations_for(GeometricOrientationEstimator(), _blank(), [_track()], 0.0)
    assert len(obs) == 1
    assert obs[0].method_version == "geometric-v1"
    assert obs[0].orientation_state == "uncertain"  # first observation: no delta yet


def test_probe_observations_for_hybrid_frame_api():
    mp = MediaPipeHeadPoseEstimator(model_path="/nonexistent/face_landmarker.task")
    hybrid = HybridHeadPoseEstimator(
        mediapipe_estimator=mp,
        face_provider=lambda frame: [
            {
                "bbox": {"x_min": 130, "y_min": 105, "x_max": 190, "y_max": 175},
                "landmark_count": 478,
                "yaw_deg": -45.0,
                "pitch_deg": 0.0,
                "roll_deg": 0.0,
            }
        ],
    )
    obs = observations_for(hybrid, _blank(), [_track()], 0.0)
    assert obs[0].method_version == "hybrid-v1"
    assert obs[0].orientation_state == "left"
    assert obs[0].head_roi_source == "detected_face"


# Uncertain/unavailable preservation without a model --------------------------


def test_missing_model_preserves_unavailable_state():
    est = MediaPipeHeadPoseEstimator(model_path="/nonexistent/face_landmarker.task")
    assert est.available is False
    obs = est.estimate(_track(), 0.0)
    assert obs.orientation_state == "unavailable"
    assert obs.measurement_quality == "unavailable"
    assert obs.insufficient_reason == "model_missing"
    assert obs.head_roi_validated is False


def test_factory_mediapipe_without_model_stays_unavailable():
    est = build_orientation_estimator(
        "mediapipe-headpose-v1", face_model_path="/nonexistent/face_landmarker.task"
    )
    obs = est.estimate_for_tracks(_blank(), [_track()], 0.0)
    assert obs[0].orientation_state == "unavailable"
    assert obs[0].insufficient_reason == "model_missing"


# Real runtime smoke (only when weights are provisioned) ----------------------


@pytest.mark.skipif(not DEFAULT_DEST.is_file(), reason="MediaPipe model not provisioned")
def test_real_model_loads_and_detects_nothing_on_blank_frame():
    est = MediaPipeHeadPoseEstimator(model_path=str(DEFAULT_DEST))
    assert est.available is True
    assert est._init_error is None
    assert est.detect_faces(_blank()) == []
    assert est.last_inference_ms is not None
