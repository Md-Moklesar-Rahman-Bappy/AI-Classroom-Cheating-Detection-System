"""MJPEG preview stability: broadcast sequences, clients, recovery, auth."""

import time
import types as _types
import uuid

import cv2
import numpy as np
import pytest

from app.api.live import live_preview_frame, mjpeg_frames
from app.inputs.camera_config import CameraSourceConfig, SourceState
from app.live.session import (
    create_session,
    get_session,
    publish_preview_frame,
    stop_session,
)


def _jpeg(value=120):
    ok, jpeg = cv2.imencode(".jpg", np.full((36, 64, 3), value, dtype=np.uint8))
    assert ok
    return jpeg.tobytes()


def _monitoring_session():
    sess = create_session(CameraSourceConfig(source_type="test", identifier="test"))
    sess.state = SourceState.monitoring
    return sess


def _req(headers=None):
    return _types.SimpleNamespace(
        headers=headers or {}, client=_types.SimpleNamespace(host="testclient")
    )


def test_continuous_delivery_more_than_four_frames_with_increasing_sequence():
    sess = _monitoring_session()
    gen = mjpeg_frames(sess)
    try:
        for i in range(12):
            seq = publish_preview_frame(sess, _jpeg(40 + i))
            chunk = next(gen)
            assert chunk.startswith(b"--frame\r\n")
            assert b"Content-Length:" in chunk
            assert sess.preview_frame_sequence == seq == i + 1
        assert sess.preview_frames_emitted == 12
        assert sess.preview_frames_generated == 12
        d = sess.diagnostics_snapshot()
        assert d["preview_frame_sequence"] == 12
        assert d["preview_frames_generated"] == 12
        assert d["last_preview_frame_timestamp"] is not None
        assert d["active_preview_clients"] == 1
    finally:
        gen.close()
        stop_session(sess.session_id)


def test_multiple_clients_each_receive_same_sequence():
    sess = _monitoring_session()
    gen_a = mjpeg_frames(sess)
    gen_b = mjpeg_frames(sess)
    try:
        for i in range(6):
            publish_preview_frame(sess, _jpeg(80 + i))
            assert next(gen_a).startswith(b"--frame\r\n")
            assert next(gen_b).startswith(b"--frame\r\n")
            if i == 0:
                assert sess.active_preview_clients == 2
        assert sess.preview_frames_emitted == 12
        assert sess.preview_frames_generated == 6
    finally:
        gen_a.close()
        gen_b.close()
        stop_session(sess.session_id)
    assert sess.active_preview_clients == 0


def test_slow_client_skips_to_latest_frame():
    sess = _monitoring_session()
    gen = mjpeg_frames(sess)
    try:
        for i in range(5):
            publish_preview_frame(sess, _jpeg(90 + i))
        chunk = next(gen)
        assert chunk.startswith(b"--frame\r\n")
        assert sess.preview_frame_sequence == 5
        assert sess.preview_frames_emitted == 1
    finally:
        gen.close()
        stop_session(sess.session_id)


def test_client_disconnect_and_reconnect():
    sess = _monitoring_session()
    gen = mjpeg_frames(sess)
    publish_preview_frame(sess, _jpeg(100))
    assert next(gen).startswith(b"--frame\r\n")
    assert sess.active_preview_clients == 1
    gen.close()
    assert sess.active_preview_clients == 0
    assert sess.preview_disconnect_count == 1
    assert sess.last_preview_disconnect_reason == "client_disconnect"

    gen2 = mjpeg_frames(sess)
    try:
        publish_preview_frame(sess, _jpeg(110))
        assert next(gen2).startswith(b"--frame\r\n")
        assert sess.active_preview_clients == 1
    finally:
        gen2.close()
        stop_session(sess.session_id)


def test_legacy_queue_frames_still_delivered():
    sess = _monitoring_session()
    ok, jpeg = cv2.imencode(".jpg", np.full((36, 64, 3), 70, dtype=np.uint8))
    assert ok
    sess.preview_queue.put(jpeg.tobytes())
    gen = mjpeg_frames(sess)
    try:
        chunk = next(gen)
        assert chunk.startswith(b"--frame\r\n")
        assert jpeg.tobytes()[:2] in chunk
        assert sess.preview_frames_generated == 1
    finally:
        gen.close()
        stop_session(sess.session_id)


def test_stop_terminates_generator_and_records_reason():
    sess = _monitoring_session()
    gen = mjpeg_frames(sess)
    publish_preview_frame(sess, _jpeg(60))
    assert next(gen).startswith(b"--frame\r\n")
    stop_session(sess.session_id)
    with pytest.raises(StopIteration):
        next(gen)
    assert sess.active_preview_clients == 0
    assert sess.last_preview_disconnect_reason == "stream_stopped"


def test_latest_frame_endpoint_auth_and_availability(monkeypatch):
    from fastapi import HTTPException

    from app.config.settings import settings

    from app.api.live import require_auth

    monkeypatch.setattr(settings, "ai_service_token", "frame-secret-token")
    sess = _monitoring_session()
    try:
        with pytest.raises(HTTPException) as exc:
            require_auth(_req({}))
        assert exc.value.status_code == 401
        assert require_auth(_req({"Authorization": "Bearer frame-secret-token"})) is True

        with pytest.raises(HTTPException) as exc:
            live_preview_frame(
                sess.session_id, _req({"Authorization": "Bearer frame-secret-token"})
            )
        assert exc.value.status_code == 409

        jpeg = _jpeg(33)
        publish_preview_frame(sess, jpeg)
        resp = live_preview_frame(
            sess.session_id, _req({"Authorization": "Bearer frame-secret-token"})
        )
        assert resp.media_type == "image/jpeg"
        assert resp.body == jpeg
        assert resp.headers["x-preview-sequence"] == "1"

        with pytest.raises(HTTPException) as exc:
            live_preview_frame(
                str(uuid.uuid4()), _req({"Authorization": "Bearer frame-secret-token"})
            )
        assert exc.value.status_code == 404
    finally:
        stop_session(sess.session_id)


def test_ai_pipeline_generates_preview_frames_without_any_client():
    from unittest.mock import Mock, patch

    from app.inputs.base import FramePacket
    from app.live.session import start_session

    class EndlessSource:
        camera_opened = False
        backend_name = "DSHOW"

        def open(self):
            self.camera_opened = True

        def frames(self):
            idx = 0
            while self.camera_opened:
                frame = np.full((72, 128, 3), 50 + (idx % 100), dtype=np.uint8)
                yield FramePacket(frame=frame, frame_index=idx, timestamp_seconds=idx / 15.0)
                idx += 1
                time.sleep(0.01)

        def close(self):
            self.camera_opened = False

    config = CameraSourceConfig(source_type="webcam", identifier="0")
    sess = create_session(config)
    detector = Mock()
    detector.detect.return_value = []
    source = EndlessSource()
    with patch("app.live.session._get_input_source", return_value=source):
        start_session(sess.session_id, detector)
        try:
            deadline = time.time() + 30
            while time.time() < deadline:
                current = get_session(sess.session_id)
                if current.frames_processed >= 8 and current.preview_frames_generated >= 8:
                    break
                time.sleep(0.05)
            current = get_session(sess.session_id)
            assert current.frames_captured >= 8
            assert current.frames_processed >= 8
            assert current.preview_frames_generated >= 8
            assert current.preview_frames_emitted == 0
            assert current.active_preview_clients == 0
            gen = mjpeg_frames(current)
            try:
                assert next(gen).startswith(b"--frame\r\n")
            finally:
                gen.close()
        finally:
            stop_session(sess.session_id)
    assert sess.preview_frames_emitted >= 1
