"""Live monitoring hotfix tests: camera capture, health counters, MJPEG.

Covers spec items 1-9 and 13-14 (Laravel-side items live in the dashboard
suite): camera busy/unavailable/no-frames/success, health counters,
MJPEG delivery + authorization, monitoring display status, no percent
progress for live, stop/cleanup, transient-failure reconnection.
"""

import time
import uuid

import cv2
import numpy as np
import pytest

from app.api.live import PREVIEW_CONTENT_TYPE, mjpeg_frames
from app.inputs.camera_config import CameraSourceConfig
from app.inputs.webcam import CameraOpenError, WebcamInput
from app.live.session import (
    create_session,
    derive_display_status,
    get_session,
    stop_session,
)


class FakeCap:
    def __init__(self, opened=True, reads=None):
        # reads: list of (ok, frame); exhausted -> (False, None)
        self._opened = opened
        self._reads = list(reads or [])
        self.released = False

    def isOpened(self):
        return self._opened

    def read(self):
        if self._reads:
            return self._reads.pop(0)
        return False, None

    def release(self):
        self.released = True
        self._opened = False

    def get(self, prop):
        return 0

    def set(self, prop, value):
        return True


def _frame(value=128):
    return np.full((48, 64, 3), value, dtype=np.uint8)


def _webcam(caps, **kw):
    kw.setdefault("probe_attempts", 3)
    kw.setdefault("probe_sleep_seconds", 0.0)
    caps_iter = iter(caps)

    def factory(index, backend):
        cap = next(caps_iter)
        if isinstance(cap, Exception):
            raise cap
        return cap

    return WebcamInput(0, backends=[(cv2.CAP_DSHOW, "DSHOW")], capture_factory=factory, **kw)


# 1. Camera busy: no backend opens.
def test_camera_busy():
    cam = _webcam([FakeCap(opened=False)])
    with pytest.raises(CameraOpenError) as exc:
        cam.open()
    assert exc.value.code == "camera_busy"
    assert not cam.camera_opened


# 2. Camera unavailable: factory itself fails / invalid index.
def test_camera_unavailable_and_invalid_index():
    cam = _webcam([RuntimeError("device error")])
    with pytest.raises(CameraOpenError) as exc:
        cam.open()
    assert exc.value.code == "camera_unavailable"

    with pytest.raises(CameraOpenError) as exc2:
        WebcamInput(-1)
    assert exc2.value.code == "camera_invalid_index"

    with pytest.raises(ValueError):
        CameraSourceConfig(source_type="webcam", identifier="not-a-number").validate()


# 3. Camera opens without frames: opened but probe reads all fail.
def test_camera_opens_without_frames():
    cap = FakeCap(opened=True, reads=[(False, None)] * 3)
    cam = _webcam([cap])
    with pytest.raises(CameraOpenError) as exc:
        cam.open()
    assert exc.value.code == "camera_no_frames"
    assert cap.released
    assert not cam.camera_opened


# 4. Successful frame capture (+14 transient recovery).
def test_successful_frame_capture_and_transient_recovery():
    reads = (
        [(True, _frame(10))]
        + [(False, None)] * 2
        + [(True, _frame(20))]
        + [(False, None)] * 2
        + [(True, _frame(30)), (True, _frame(40))]
    )
    cap = FakeCap(opened=True, reads=reads)
    cam = _webcam([cap], max_consecutive_failures=5)
    cam.open()
    assert cam.camera_opened
    assert cam.backend_name == "DSHOW"
    gen = cam.frames()
    packets = [next(gen) for _ in range(4)]
    assert [p.frame_index for p in packets] == [0, 1, 2, 3]
    assert all(_is_frame(p.frame) for p in packets)
    assert packets[-1].timestamp_seconds >= packets[0].timestamp_seconds
    cam.close()
    assert cap.released
    assert not cam.camera_opened


def _is_frame(f):
    return isinstance(f, np.ndarray) and f.size > 0


# 5. Live health counters expose actual values only.
def test_live_health_counters():
    sess = create_session(CameraSourceConfig(source_type="webcam", identifier="0"))
    sess.camera_opened = True
    sess.capture_loop_running = True
    sess.frames_captured = 42
    sess.frames_processed = 40
    sess.metrics.fps = 9.5
    sess.last_frame_timestamp = time.time()
    sess.last_processed_timestamp = time.time()
    now = time.time()
    sess.preview_timestamps.extend([now - 0.2, now - 0.1, now])
    sess.preview_frames_emitted = 3
    sess.inference_status = "running"
    d = sess.diagnostics_snapshot()
    assert d["camera_opened"] is True
    assert d["capture_running"] is True
    assert d["capture_loop_running"] is True
    assert d["frames_captured"] == 42
    assert d["frames_processed"] == 40
    assert d["last_frame_timestamp"] is not None
    assert d["last_frame_age_seconds"] is not None and d["last_frame_age_seconds"] < 2
    assert d["processing_fps"] == 9.5
    assert d["preview_fps"] > 0
    assert d["inference_status"] == "running"
    assert d["safe_error_code"] is None
    stop_session(sess.session_id)


def test_live_health_zero_frames_not_fabricated():
    sess = create_session(CameraSourceConfig(source_type="webcam", identifier="0"))
    d = sess.diagnostics_snapshot()
    assert d["frames_captured"] == 0
    assert d["frames_processed"] == 0
    assert d["processing_fps"] == 0.0
    assert d["preview_fps"] == 0.0
    assert d["last_frame_timestamp"] is None
    stop_session(sess.session_id)


# 6. MJPEG: real JPEG parts only, no placeholder on empty queue.
def test_mjpeg_real_frames_only():
    sess = create_session(CameraSourceConfig(source_type="test", identifier="test"))
    ok, jpeg = cv2.imencode(".jpg", _frame(200))
    assert ok
    sess.preview_queue.put(jpeg.tobytes())
    gen = mjpeg_frames(sess)
    chunk = next(gen)
    assert chunk.startswith(b"--frame\r\n")
    assert b"Content-Type: image/jpeg" in chunk
    assert b"Content-Length:" in chunk
    assert jpeg.tobytes()[:2] == b"\xff\xd8"
    assert sess.preview_frames_emitted == 1
    # Empty queue + stop: generator ends, never emits placeholder JPEG.
    sess.stop_token.set()
    with pytest.raises(StopIteration):
        next(gen)
    stop_session(sess.session_id)


# 8. Monitoring display status derivation.
def _derive(**over):
    base = dict(
        state="monitoring",
        camera_opened=False,
        capture_loop_running=False,
        frames_captured=0,
        frames_processed=0,
        last_frame_age_seconds=None,
        last_processed_age_seconds=None,
        last_safe_error_code=None,
        inference_status="not_started",
        stale_threshold_seconds=3.0,
    )
    base.update(over)
    return derive_display_status(**base)


def test_monitoring_display_statuses():
    assert _derive(state="connecting") == "camera_connecting"
    assert _derive(camera_opened=True) == "camera_active"
    assert (
        _derive(camera_opened=True, frames_captured=5, last_frame_age_seconds=0.1)
        == "frames_receiving"
    )
    assert (
        _derive(
            camera_opened=True,
            frames_captured=5,
            frames_processed=5,
            last_frame_age_seconds=0.1,
            last_processed_age_seconds=0.1,
            inference_status="running",
        )
        == "ai_processing"
    )
    assert (
        _derive(camera_opened=True, frames_captured=5, last_frame_age_seconds=99.0)
        == "preview_unavailable"
    )
    assert _derive(last_safe_error_code="camera_busy") == "camera_busy"
    assert _derive(state="stopped") == "monitoring_stopped"
    assert _derive(state="failed", last_safe_error_code="camera_no_frames") == "preview_unavailable"
    assert _derive(state="failed") == "camera_disconnected"


# 7+9. Preview endpoint authorization/content-type, and no percent progress in health.
def test_preview_endpoint_requires_auth_and_streams_real_jpeg(monkeypatch):
    import asyncio
    import types as _types

    from fastapi import HTTPException

    from app.api.live import live_health, live_preview, require_auth
    from app.config.settings import settings
    from app.inputs.camera_config import SourceState

    monkeypatch.setattr(settings, "ai_service_token", "hotfix-secret-test-token")

    def _req(headers):
        return _types.SimpleNamespace(
            headers=headers, client=_types.SimpleNamespace(host="testclient")
        )

    # No/wrong token -> 401 even for a real session.
    for headers in ({}, {"Authorization": "Bearer wrong-token"}):
        with pytest.raises(HTTPException) as exc:
            require_auth(_req(headers))
        assert exc.value.status_code == 401
    assert require_auth(_req({"Authorization": "Bearer hotfix-secret-test-token"})) is True

    sess = create_session(CameraSourceConfig(source_type="test", identifier="test"))
    sess.state = SourceState.monitoring

    # Correct token, unknown session -> 404 (auth passed).
    with pytest.raises(HTTPException) as exc:
        live_preview(str(uuid.uuid4()), _req({}))
    assert exc.value.status_code == 404

    # Health carries no percent-complete for live streams.
    body = live_health(sess.session_id, _req({}))
    assert "progress_percent" not in body
    assert "progress_percent" not in body.get("metrics", {})
    assert "processing_fps" in body["diagnostics"]
    assert "preview_fps" in body["diagnostics"]
    assert body["diagnostics"]["capture_running"] is False

    # Real JPEG delivery through the endpoint response iterator.
    ok, jpeg = cv2.imencode(".jpg", _frame(90))
    assert ok
    sess.preview_queue.put(jpeg.tobytes())
    resp = live_preview(sess.session_id, _req({}))
    assert resp.media_type == PREVIEW_CONTENT_TYPE

    async def _first_chunk():
        return await asyncio.wait_for(resp.body_iterator.__anext__(), timeout=5)

    chunk = asyncio.run(_first_chunk())
    assert chunk.startswith(b"--frame\r\n")
    assert jpeg.tobytes()[:2] in chunk
    stop_session(sess.session_id)

    # Stopped session is not previewable.
    with pytest.raises(HTTPException) as exc2:
        live_preview(sess.session_id, _req({}))
    assert exc2.value.status_code == 409


# 13. Stop and cleanup releases the session fully.
def test_stop_and_cleanup():
    sess = create_session(CameraSourceConfig(source_type="test", identifier="test"))
    sess.state = __import__(
        "app.inputs.camera_config", fromlist=["SourceState"]
    ).SourceState.monitoring
    sess.camera_opened = True
    sess.capture_loop_running = True
    sess.preview_queue.put(b"stale")
    stopped = stop_session(sess.session_id)
    assert stopped.state.value == "stopped"
    assert stopped.camera_opened is False
    assert stopped.capture_loop_running is False
    assert stopped.stopped_at is not None
    assert stopped.preview_queue.empty()
    assert get_session(sess.session_id) is stopped


# 14. Reconnection state is surfaced while retrying (bounded upstream).
def test_reconnecting_display_status():
    assert _derive(state="reconnecting") == "camera_connecting"
    assert _derive(state="disconnected") == "camera_disconnected"


# 5 (session level). Capture loop stops: source EOF after real frames ends
# the session honestly instead of reporting healthy/monitoring forever.
def test_capture_loop_stops_on_source_eof():
    from unittest.mock import Mock, patch

    from app.inputs.base import FramePacket

    class ThreeFrameSource:
        camera_opened = False
        backend_name = "DSHOW"

        def open(self):
            self.camera_opened = True

        def frames(self):
            for i in range(3):
                yield FramePacket(frame=_frame(50 + i), frame_index=i, timestamp_seconds=i / 15.0)
                time.sleep(0.01)

        def close(self):
            self.camera_opened = False

    config = CameraSourceConfig(source_type="webcam", identifier="0", reconnect_max_attempts=0)
    sess = create_session(config)
    detector = Mock()
    detector.detect.return_value = []
    with patch("app.live.session._get_input_source", return_value=ThreeFrameSource()):
        from app.live.session import start_session

        start_session(sess.session_id, detector)
        deadline = time.time() + 60
        while time.time() < deadline:
            current = get_session(sess.session_id)
            if current.state.value == "failed":
                break
            time.sleep(0.1)
    current = get_session(sess.session_id)
    try:
        assert current.state.value == "failed"
        assert current.frames_captured == 3
        assert current.frames_processed == 3
        assert current.capture_loop_running is False
        assert current.camera_opened is False
        assert current.last_safe_error_code == "source_disconnected"
        assert current.diagnostics_snapshot()["display_status"] == "camera_disconnected"
    finally:
        stop_session(sess.session_id)


# 15. Preview delivery health: stalled delivery must not report a live preview FPS.
def test_preview_delivery_stalled_zeroes_preview_fps():
    from app.inputs.camera_config import SourceState

    sess = create_session(CameraSourceConfig(source_type="webcam", identifier="0"))
    try:
        sess.state = SourceState.monitoring
        sess.frames_captured = 389
        sess.frames_processed = 389
        sess.inference_status = "running"
        now = time.time()
        sess.preview_timestamps.extend([now - 32, now - 31.5, now - 31, now - 30.8])
        sess.preview_frames_emitted = 4
        d = sess.diagnostics_snapshot()
        assert d["preview_delivery_status"] == "stalled"
        assert d["preview_fps"] == 0.0
        assert d["last_preview_emit_age_seconds"] > 3.0

        sess.preview_timestamps.clear()
        sess.preview_timestamps.extend([now - 0.2, now - 0.1, now])
        d = sess.diagnostics_snapshot()
        assert d["preview_delivery_status"] == "active"
        assert d["preview_fps"] > 0
    finally:
        stop_session(sess.session_id)


def test_preview_delivery_never_emitted():
    from app.inputs.camera_config import SourceState

    sess = create_session(CameraSourceConfig(source_type="webcam", identifier="0"))
    try:
        sess.state = SourceState.monitoring
        sess.frames_processed = 50
        d = sess.diagnostics_snapshot()
        assert d["preview_delivery_status"] == "never_emitted"
        assert d["preview_fps"] == 0.0
    finally:
        stop_session(sess.session_id)


# 16. Detection observability: person/phone counters recorded during a live run.
def test_detection_counters_recorded_in_live_run():
    from unittest.mock import Mock, patch

    from app.inputs.base import FramePacket
    from app.live.session import start_session
    from app.schemas.models import BoundingBox, DetectionResult

    class EndlessSource:
        camera_opened = False
        backend_name = "DSHOW"

        def open(self):
            self.camera_opened = True

        def frames(self):
            idx = 0
            while self.camera_opened:
                yield FramePacket(
                    frame=np.full((72, 128, 3), 80, dtype=np.uint8),
                    frame_index=idx,
                    timestamp_seconds=idx / 15.0,
                )
                idx += 1
                time.sleep(0.01)

        def close(self):
            self.camera_opened = False

    dets = [
        DetectionResult(
            class_id=0,
            class_name="person",
            confidence=0.9,
            bbox=BoundingBox(x_min=10, y_min=10, x_max=60, y_max=70),
        ),
        DetectionResult(
            class_id=67,
            class_name="cell phone",
            confidence=0.8,
            bbox=BoundingBox(x_min=60, y_min=40, x_max=75, y_max=55),
        ),
    ]
    detector = Mock()
    detector.detect.return_value = dets
    sess = create_session(CameraSourceConfig(source_type="webcam", identifier="0"))
    with patch("app.live.session._get_input_source", return_value=EndlessSource()):
        start_session(sess.session_id, detector)
        try:
            deadline = time.time() + 30
            while time.time() < deadline:
                current = get_session(sess.session_id)
                if current.frames_processed >= 10:
                    break
                time.sleep(0.05)
        finally:
            stop_session(sess.session_id)
    current = get_session(sess.session_id)
    assert current.person_detections >= 10
    assert current.phone_detections >= 10
    assert current.frames_with_person >= 10
    assert current.frames_with_phone >= 10
    assert current.last_detection_at is not None
    assert current.track_ids_seen
    assert current.orientation_method
    d = current.diagnostics_snapshot()
    assert d["person_detections"] == current.person_detections
    assert d["phone_detections"] == current.phone_detections


# 17. Events endpoint returns every event (sync must not lose events beyond 20).
def test_events_endpoint_returns_all_events():
    import types as _types

    from app.api.live import live_events

    sess = create_session(CameraSourceConfig(source_type="test", identifier="test"))
    try:
        for i in range(25):
            sess.events.append(
                _types.SimpleNamespace(
                    event_id=f"e{i}",
                    track_id=1,
                    event_type="Looking Left",
                    start_frame=i,
                    end_frame=i + 1,
                    explanation="x",
                )
            )
        req = _types.SimpleNamespace(headers={}, client=_types.SimpleNamespace(host="testclient"))
        payload = live_events(sess.session_id, req)
        assert payload["total"] == 25
        assert len(payload["events"]) == 25
    finally:
        stop_session(sess.session_id)
