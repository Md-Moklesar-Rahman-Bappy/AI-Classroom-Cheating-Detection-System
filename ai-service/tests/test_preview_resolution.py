"""Configurable preview resolution: profiles, aspect, MJPEG, switching, isolation."""

import time
import types as _types
import uuid

import cv2
import numpy as np
import pytest

from app.api.live import (
    live_preview,
    live_preview_quality,
    mjpeg_frames,
    require_auth,
)
from app.config.settings import settings
from app.inputs.camera_config import CameraSourceConfig, SourceState
from app.live.preview import (
    PREVIEW_PROFILES,
    encode_preview_jpeg,
    letterbox_resize,
    map_bbox_to_preview,
    map_point_to_preview,
    normalize_preview_profile,
    resolve_preview_profile,
)
from app.live.session import (
    create_session,
    get_session,
    publish_preview_frame,
    set_preview_profile,
    start_session,
    stop_session,
)


def _frame(h=480, w=640, value=200):
    rng = np.random.default_rng(7)
    return (
        rng.integers(0, 255, (h, w, 3), dtype=np.uint8)
        if value is None
        else np.full((h, w, 3), value, dtype=np.uint8)
    )


def _decode(jpeg: bytes):
    img = cv2.imdecode(np.frombuffer(jpeg, dtype=np.uint8), cv2.IMREAD_COLOR)
    assert img is not None
    return img


def _jpeg_of_chunk(chunk: bytes) -> bytes:
    head, payload = chunk.split(b"\r\n\r\n", 1)
    length = int(
        [line for line in head.split(b"\r\n") if line.startswith(b"Content-Length")][0].split(b":")[
            1
        ]
    )
    return payload[:length]


def _monitoring(profile="low"):
    sess = create_session(
        CameraSourceConfig(source_type="test", identifier="test"), preview_profile=profile
    )
    sess.state = SourceState.monitoring
    return sess


def _req(headers=None):
    return _types.SimpleNamespace(
        headers=headers or {}, client=_types.SimpleNamespace(host="testclient")
    )


@pytest.mark.parametrize(
    "profile,w,h", [("low", 320, 180), ("medium", 480, 360), ("high", 640, 480)]
)
def test_profile_resolutions_exact(profile, w, h):
    p = PREVIEW_PROFILES[profile]
    assert (p.width, p.height) == (w, h)
    for src_h, src_w in [(480, 640), (720, 1280), (360, 640)]:
        out = letterbox_resize(_frame(src_h, src_w), profile)
        assert out.shape == (h, w, 3)
        jpeg, lat = encode_preview_jpeg(_frame(src_h, src_w), profile)
        assert _decode(jpeg).shape == (h, w, 3)
        assert lat >= 0


def test_default_profile_is_low():
    assert resolve_preview_profile(None).name == "low"
    assert resolve_preview_profile("bogus").name == "low"
    sess = create_session(CameraSourceConfig(source_type="test", identifier="test"))
    d = sess.diagnostics_snapshot()
    assert d["preview_profile"] == "low"
    assert d["selected_preview_resolution"] == "320x180"
    assert d["preview_width"] == 320 and d["preview_height"] == 180
    stop_session(sess.session_id)


def test_invalid_profile_rejected():
    with pytest.raises(ValueError):
        normalize_preview_profile("ultra")
    sess = _monitoring()
    try:
        with pytest.raises(ValueError):
            set_preview_profile(sess, "ultra")
        assert sess.preview_profile == "low"
    finally:
        stop_session(sess.session_id)


def test_aspect_preserved_4x3_into_16x9_pillarbox():
    out = letterbox_resize(np.full((480, 640, 3), 255, dtype=np.uint8), "low")
    # scale 0.375 -> 240x180 at x=40: sides black, centre white, no stretch.
    assert out[90, 10].max() == 0 and out[90, 310].max() == 0
    assert out[90, 160].min() > 240
    scale, ox, oy, sw, sh = __import__(
        "app.live.preview", fromlist=["letterbox_transform"]
    ).letterbox_transform(640, 480, "low")
    assert (sw, sh, ox, oy) == (240, 180, 40, 0)


def test_aspect_preserved_16x9_into_4x3_letterbox():
    out = letterbox_resize(np.full((720, 1280, 3), 255, dtype=np.uint8), "high")
    # scale 0.5 -> 640x360 at y=60: bars top/bottom.
    assert out[10, 320].max() == 0 and out[470, 320].max() == 0
    assert out[240, 320].min() > 240


def test_jpeg_encoding_markers_and_quality():
    jpeg, _ = encode_preview_jpeg(_frame(value=None), "high")
    assert jpeg[:2] == b"\xff\xd8" and jpeg[-2:] == b"\xff\xd9"
    assert (
        PREVIEW_PROFILES["low"].jpeg_quality
        < PREVIEW_PROFILES["medium"].jpeg_quality
        <= PREVIEW_PROFILES["high"].jpeg_quality
    )
    assert 70 <= PREVIEW_PROFILES["low"].jpeg_quality <= 90


def test_mjpeg_streaming_at_each_profile():
    sess = _monitoring()
    gen = mjpeg_frames(sess)
    try:
        for profile in ("low", "medium", "high"):
            set_preview_profile(sess, profile)
            p = PREVIEW_PROFILES[profile]
            jpeg, lat = encode_preview_jpeg(_frame(), profile)
            seq = publish_preview_frame(
                sess, jpeg, width=p.width, height=p.height, encode_latency_ms=lat
            )
            chunk = next(gen)
            img = _decode(_jpeg_of_chunk(chunk))
            assert (img.shape[1], img.shape[0]) == (p.width, p.height)
            assert sess.preview_frame_sequence == seq
            d = sess.diagnostics_snapshot()
            assert d["actual_preview_resolution"] == f"{p.width}x{p.height}"
            assert d["preview_encode_count"] >= 1 and d["preview_encode_latency_avg_ms"] is not None
    finally:
        gen.close()
        stop_session(sess.session_id)


def test_bbox_and_head_roi_mapping_alignment():
    # 640x480 capture -> low: scale .375 offset (40,0)
    assert map_point_to_preview(0, 0, 640, 480, "low") == (40.0, 0.0)
    assert map_point_to_preview(640, 480, 640, 480, "low") == (280.0, 180.0)
    mapped = map_bbox_to_preview(
        {"x_min": 64, "y_min": 48, "x_max": 320, "y_max": 240}, 640, 480, "low"
    )
    assert mapped == {"x_min": 64.0, "y_min": 18.0, "x_max": 160.0, "y_max": 90.0}
    # Same transform as a drawn box: white rect corner lands at mapped corner.
    frame = np.zeros((480, 640, 3), dtype=np.uint8)
    cv2.rectangle(frame, (64, 48), (320, 240), (255, 255, 255), -1)
    out = letterbox_resize(frame, "low")
    assert out[18, 64].min() > 240 and out[37, 77].min() > 240  # corner + interior
    assert out[8, 64].max() < 60  # above the box (in pillarbox-free area): black


def test_preview_authentication_and_authorization_surface(monkeypatch):
    monkeypatch.setattr(settings, "ai_service_token", "preview-secret")
    with pytest.raises(Exception) as exc:
        require_auth(_req({}))
    assert exc.value.status_code == 401
    assert require_auth(_req({"Authorization": "Bearer preview-secret"})) is True
    sess = _monitoring()
    try:
        from fastapi import HTTPException

        with pytest.raises(HTTPException) as exc:
            live_preview_quality(sess.session_id, _req({}), {"preview_profile": "ultra"})
        assert exc.value.status_code == 422
        with pytest.raises(HTTPException) as exc:
            live_preview_quality(str(uuid.uuid4()), _req({}), {"preview_profile": "high"})
        assert exc.value.status_code == 404
        out = live_preview_quality(
            sess.session_id,
            _req({"Authorization": "Bearer preview-secret"}),
            {"preview_profile": "high"},
        )
        assert out["preview_profile"] == "high" and out["preview_resolution"] == "640x480"
    finally:
        stop_session(sess.session_id)


def test_resolution_switching_mid_stream_keeps_client_and_sequence():
    sess = _monitoring("low")
    gen = mjpeg_frames(sess)
    try:
        jpeg, _ = encode_preview_jpeg(_frame(), "low")
        publish_preview_frame(sess, jpeg, width=320, height=180)
        assert _decode(_jpeg_of_chunk(next(gen))).shape[:2] == (180, 320)
        seq_before = sess.preview_frame_sequence
        set_preview_profile(sess, "medium")
        jpeg, _ = encode_preview_jpeg(_frame(), "medium")
        seq = publish_preview_frame(sess, jpeg, width=480, height=360)
        assert seq == seq_before + 1  # same stream, monotonic sequence
        assert _decode(_jpeg_of_chunk(next(gen))).shape[:2] == (360, 480)
        assert sess.active_preview_clients == 1  # never disconnected
    finally:
        gen.close()
        stop_session(sess.session_id)


def test_stop_cleanup_ends_stream_and_preview_unavailable():
    sess = _monitoring("medium")
    gen = mjpeg_frames(sess)
    try:
        jpeg, _ = encode_preview_jpeg(_frame(), "medium")
        publish_preview_frame(sess, jpeg, width=480, height=360)
        assert next(gen).startswith(b"--frame")
        stop_session(sess.session_id)
        with pytest.raises(StopIteration):
            next(gen)
        assert sess.state == SourceState.stopped
        assert sess.diagnostics_snapshot()["preview_delivery_status"] == "ended"
        assert sess.active_preview_clients == 0
        from fastapi import HTTPException

        with pytest.raises(HTTPException) as exc:
            live_preview(sess.session_id, _req({}))
        assert exc.value.status_code == 409
    finally:
        gen.close()
        stop_session(sess.session_id)


class _RecordingSource:
    camera_opened = False
    backend_name = "DSHOW"

    def __init__(self):
        self.open_count = 0

    def open(self):
        self.open_count += 1
        self.camera_opened = True

    def frames(self):
        from app.inputs.base import FramePacket

        idx = 0
        while self.camera_opened:
            yield FramePacket(
                frame=np.full((480, 640, 3), 60 + idx % 100, dtype=np.uint8),
                frame_index=idx,
                timestamp_seconds=idx / 15.0,
            )
            idx += 1
            time.sleep(0.01)

    def close(self):
        self.camera_opened = False


class _RecordingDetector:
    conf = 0.25
    iou = 0.45
    imgsz = 640

    def __init__(self):
        self.shapes = []

    def detect(self, frame):
        self.shapes.append(tuple(frame.shape))
        return []

    def is_loaded(self):
        return True


def test_ai_processing_isolation_and_no_extra_capture_on_switch():
    from unittest.mock import patch

    source = _RecordingSource()
    detector = _RecordingDetector()
    sess = create_session(
        CameraSourceConfig(source_type="webcam", identifier="0"), preview_profile="low"
    )
    with patch("app.live.session._get_input_source", return_value=source):
        start_session(sess.session_id, detector)
        try:
            deadline = time.time() + 30
            while time.time() < deadline and get_session(sess.session_id).frames_processed < 6:
                time.sleep(0.05)
            assert get_session(sess.session_id).frames_processed >= 6
            d = get_session(sess.session_id).diagnostics_snapshot()
            assert d["actual_preview_resolution"] == "320x180"
            assert (d["capture_width"], d["capture_height"]) == (640, 480)
            set_preview_profile(sess, "high")
            seq = sess.preview_frame_sequence
            deadline = time.time() + 30
            while (
                time.time() < deadline
                and get_session(sess.session_id).preview_frame_sequence <= seq
            ):
                time.sleep(0.05)
            d = get_session(sess.session_id).diagnostics_snapshot()
            assert d["preview_profile"] == "high"
            assert d["actual_preview_resolution"] == "640x480"
            assert _decode(get_session(sess.session_id).preview_latest_jpeg).shape == (480, 640, 3)
            # Detector always saw the untouched capture frame; thresholds intact;
            # switching opened no second capture.
            assert set(detector.shapes) == {(480, 640, 3)}
            assert (detector.conf, detector.iou, detector.imgsz) == (0.25, 0.45, 640)
            assert source.open_count == 1
        finally:
            stop_session(sess.session_id)
    assert sess.state == SourceState.stopped
    assert source.camera_opened is False
    # Restart monitoring (legitimate new capture) preserves the chosen profile.
    with patch("app.live.session._get_input_source", return_value=source):
        start_session(sess.session_id, detector)
        try:
            deadline = time.time() + 30
            while time.time() < deadline and get_session(sess.session_id).frames_processed < 3:
                time.sleep(0.05)
            d = get_session(sess.session_id).diagnostics_snapshot()
            assert d["preview_profile"] == "high"
            assert d["actual_preview_resolution"] == "640x480"
            assert source.open_count == 2
        finally:
            stop_session(sess.session_id)
