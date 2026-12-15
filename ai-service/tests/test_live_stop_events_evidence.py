"""Live stop/events/evidence hotfix tests.

Covers the FastAPI side of the live-monitoring master hotfix:
- phone (D2) events generated during a real ``_run_live`` loop with a fake
  detector/input, with evidence saved for the emitted event;
- ``/live/{id}/events`` mapping of ``DetectionEvent.frame_number`` to
  ``start_frame``/``end_frame`` (previously collapsed to 0);
- ``/live/{id}/evidence/{filename}`` serving only known evidence files for
  the session, rejecting unknown/traversal filenames with 404.
"""

import shutil
import time
import types as _types
import uuid
from pathlib import Path
from unittest.mock import Mock, patch

import cv2
import numpy as np
import pytest
from fastapi import HTTPException

from app.api.live import live_events, live_evidence_file
from app.config.settings import settings
from app.events.models import DetectionEvent
from app.inputs.base import FramePacket
from app.inputs.camera_config import CameraSourceConfig
from app.live.session import (
    _sessions,
    _sessions_lock,
    create_session,
    get_session,
    start_session,
    stop_session,
)
from app.schemas.models import BoundingBox, DetectionResult


def _req():
    return _types.SimpleNamespace(headers={}, client=_types.SimpleNamespace(host="testclient"))


def _frame(value=128, shape=(72, 128, 3)):
    return np.full(shape, value, dtype=np.uint8)


def _write_jpeg(path):
    ok, encoded = cv2.imencode(".jpg", _frame(200))
    assert ok
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(encoded.tobytes())


def _pop_session(sess):
    with _sessions_lock:
        _sessions.pop(sess.session_id, None)


def test_live_phone_event_payload_maps_frame_number(monkeypatch, tmp_path):
    monkeypatch.setattr(settings, "evidence_dir", str(tmp_path))
    sess = create_session(CameraSourceConfig(source_type="test", identifier="test"))
    try:
        ev = DetectionEvent.create_mobile_phone(
            job_id=sess.session_id,
            frame_number=42,
            timestamp_seconds=3.5,
            class_id=67,
            class_name="cell phone",
            confidence=0.8,
            bbox={"x_min": 60, "y_min": 40, "x_max": 105, "y_max": 85},
            track_id=4,
        )
        filename = f"job_{sess.session_id}_frame_000042_track_t4_D2_{uuid.uuid4()}.jpg"
        _write_jpeg(tmp_path / sess.session_id / filename)
        sess.events.append(ev)
        sess.evidence_by_event[ev.event_id] = filename

        payload = live_events(sess.session_id, _req())
        assert payload["total"] == 1
        item = payload["events"][0]
        assert item["event_id"] == ev.event_id
        assert item["event_code"] == "D2"
        assert item["event_type"] == "Mobile Phone Detected"
        assert item["start_frame"] == 42
        assert item["end_frame"] == 42
        assert item["track_id"] == 4
        assert item["timestamp_seconds"] == 3.5
        assert item["has_evidence"] is True
        assert item["evidence_file"] == filename

        resp = live_evidence_file(sess.session_id, filename, _req())
        assert resp.media_type == "image/jpeg"
        assert resp.status_code == 200
        assert Path(resp.path).resolve() == (tmp_path / sess.session_id / filename).resolve()
    finally:
        stop_session(sess.session_id)
        _pop_session(sess)


def test_live_evidence_endpoint_rejects_unknown_and_traversal(monkeypatch, tmp_path):
    monkeypatch.setattr(settings, "evidence_dir", str(tmp_path))
    sess = create_session(CameraSourceConfig(source_type="test", identifier="test"))
    try:
        sess.evidence_by_event["ev-1"] = "known.jpg"
        for bad in ("unknown.jpg", "../known.jpg", "..\\known.jpg", "known.jpg/extra"):
            with pytest.raises(HTTPException) as exc:
                live_evidence_file(sess.session_id, bad, _req())
            assert exc.value.status_code == 404
    finally:
        stop_session(sess.session_id)
        _pop_session(sess)


class _EndlessSource:
    camera_opened = False
    backend_name = "DSHOW"

    def open(self):
        self.camera_opened = True

    def frames(self):
        idx = 0
        while self.camera_opened:
            yield FramePacket(
                frame=_frame(80),
                frame_index=idx,
                timestamp_seconds=idx / 15.0,
            )
            idx += 1
            time.sleep(0.01)

    def close(self):
        self.camera_opened = False


def test_live_run_emits_phone_event_with_evidence(monkeypatch, tmp_path):
    monkeypatch.setattr(settings, "evidence_dir", str(tmp_path))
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
            bbox=BoundingBox(x_min=60, y_min=40, x_max=105, y_max=85),
        ),
    ]
    detector = Mock()
    detector.detect.return_value = dets
    sess = create_session(CameraSourceConfig(source_type="webcam", identifier="0"))
    try:
        with patch("app.live.session._get_input_source", return_value=_EndlessSource()):
            start_session(sess.session_id, detector)
            deadline = time.time() + 30
            current = sess
            while time.time() < deadline:
                current = get_session(sess.session_id)
                if current.frames_processed >= 5 and any(
                    getattr(e, "event_code", None) == "D2" for e in current.events
                ):
                    break
                time.sleep(0.05)
    finally:
        stop_session(sess.session_id)

    current = get_session(sess.session_id)
    phone_events = [e for e in current.events if getattr(e, "event_code", None) == "D2"]
    assert phone_events, "live run must emit a D2 phone event for a qualifying phone"
    ev = phone_events[0]
    assert ev.event_type == "Mobile Phone Detected"
    assert ev.frame_number >= 0
    evidence_file = current.evidence_by_event.get(ev.event_id)
    assert evidence_file, "live phone event must have saved evidence"
    saved = tmp_path / sess.session_id / evidence_file
    assert saved.is_file()
    assert saved.stat().st_size > 0
    shutil.rmtree(tmp_path / sess.session_id, ignore_errors=True)
    _pop_session(sess)
