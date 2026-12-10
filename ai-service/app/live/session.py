import queue
import re
import threading
import time
import uuid
from collections import deque
from dataclasses import dataclass, field

import cv2
import numpy as np

from ..behaviors.config import BehaviorConfig
from ..behaviors.engine import TemporalEventEngine
from ..config.settings import settings as svc_settings
from ..core.logging import get_logger
from ..detection.base import ObjectDetector
from ..inputs.camera_config import CameraSourceConfig, HealthState, SourceState
from ..orientation.factory import build_orientation_estimator
from ..rendering.renderer import BoundingBoxRenderer
from ..tracking.centroid_tracker import SimpleCentroidTracker

logger = get_logger(__name__)

_SAFE_ERROR_MESSAGES = {
    "camera_busy": "Camera could not be opened; it may be in use by another app or unavailable.",
    "camera_unavailable": "Camera device unavailable for the requested index.",
    "camera_invalid_index": "Invalid camera index.",
    "camera_no_frames": "Camera opened but no frames were received.",
    "camera_disconnected": "Camera disconnected.",
    "source_unavailable": "Source unavailable.",
    "source_disconnected": "Source disconnected.",
    "inference_error": "Inference failed for a frame.",
    "preview_encode_failed": "Preview encoding failed for a frame.",
    "source_error": "Live source error.",
}

_URL_CRED_RE = re.compile(r"://[^/@\s]+@")
_PATH_RE = re.compile(r"[A-Za-z]:\\[^\s\"']+|/[^\s\"']+/(?:storage|video_assets)[^\s\"']*")


def _redact(text: str) -> str:
    text = _URL_CRED_RE.sub("://[REDACTED]@", str(text))
    return _PATH_RE.sub("[REDACTED_PATH]", text)


def _safe_error_code(exc: Exception) -> str:
    code = getattr(exc, "code", None) or getattr(exc, "safe_code", None)
    if code:
        return str(code)
    msg = str(exc).lower()
    if "invalid camera index" in msg or "invalid webcam identifier" in msg:
        return "camera_invalid_index"
    if "no frames" in msg:
        return "camera_no_frames"
    if "webcam" in msg or "camera" in msg:
        return "camera_busy"
    if "stream" in msg or "not found" in msg or "no such file" in msg:
        return "source_unavailable"
    return "source_error"


def _windowed_fps(timestamps) -> float:
    ts = list(timestamps)
    if len(ts) < 2:
        return 0.0
    span = ts[-1] - ts[0]
    if span <= 0:
        return 0.0
    return (len(ts) - 1) / span


def derive_display_status(
    *,
    state: str,
    camera_opened: bool,
    capture_loop_running: bool,
    frames_captured: int,
    frames_processed: int,
    last_frame_age_seconds: float | None,
    last_processed_age_seconds: float | None,
    last_safe_error_code: str | None,
    inference_status: str,
    stale_threshold_seconds: float,
) -> str:
    if state == SourceState.stopped.value:
        return "monitoring_stopped"
    if last_safe_error_code == "camera_busy" and not camera_opened:
        return "camera_busy"
    if state == SourceState.failed.value:
        if last_safe_error_code == "camera_no_frames":
            return "preview_unavailable"
        return "camera_disconnected"
    fresh = last_frame_age_seconds is not None and last_frame_age_seconds <= stale_threshold_seconds
    processed_fresh = (
        frames_processed > 0
        and last_processed_age_seconds is not None
        and last_processed_age_seconds <= stale_threshold_seconds
    )
    if processed_fresh and inference_status != "error":
        return "ai_processing"
    if frames_captured > 0 and fresh:
        return "frames_receiving"
    if camera_opened and last_frame_age_seconds is not None and not fresh:
        return "preview_unavailable"
    if camera_opened:
        return "camera_active"
    if state in (
        SourceState.connecting.value,
        SourceState.connected.value,
        SourceState.monitoring.value,
        SourceState.reconnecting.value,
    ):
        return "camera_connecting"
    if state == SourceState.disconnected.value:
        return "camera_disconnected"
    return "session_created"


@dataclass
class LiveMetrics:
    fps: float = 0.0
    latency_ms: float = 0.0
    last_frame_time: float = 0.0
    frame_count: int = 0
    dropped_frames: int = 0
    reconnect_count: int = 0
    alert_latency_ms: float = 0.0
    frames_captured: int = 0
    frames_processed: int = 0


@dataclass
class LiveSession:
    session_id: str
    config: CameraSourceConfig
    state: SourceState = SourceState.unconfigured
    health: HealthState = HealthState.unknown
    last_frame_timestamp: float = 0.0
    metrics: LiveMetrics = field(default_factory=LiveMetrics)
    events: list = field(default_factory=list)
    preview_queue: queue.Queue = field(default_factory=lambda: queue.Queue(maxsize=2))
    stop_token: threading.Event = field(default_factory=threading.Event)
    thread: threading.Thread | None = None
    lock: threading.Lock = field(default_factory=threading.Lock)
    start_time: float | None = None
    stopped_at: float | None = None
    error: str | None = None
    camera_opened: bool = False
    capture_loop_running: bool = False
    frames_captured: int = 0
    frames_processed: int = 0
    preview_frames_emitted: int = 0
    inference_status: str = "not_started"
    last_safe_error_code: str | None = None
    camera_backend: str | None = None
    camera_index: int | None = None
    last_processed_timestamp: float = 0.0
    processed_timestamps: deque = field(default_factory=lambda: deque(maxlen=120))
    preview_timestamps: deque = field(default_factory=lambda: deque(maxlen=120))
    active_source: object = field(default=None, repr=False)

    def diagnostics_snapshot(self) -> dict:
        now = time.time()
        last_frame_age = (
            None if not self.last_frame_timestamp else max(0.0, now - self.last_frame_timestamp)
        )
        last_processed_age = (
            None
            if not self.last_processed_timestamp
            else max(0.0, now - self.last_processed_timestamp)
        )
        stale_threshold = (self.config.frame_timeout_ms / 1000.0) if self.config else 3.0
        display_status = derive_display_status(
            state=self.state.value,
            camera_opened=self.camera_opened,
            capture_loop_running=self.capture_loop_running,
            frames_captured=self.frames_captured,
            frames_processed=self.frames_processed,
            last_frame_age_seconds=last_frame_age,
            last_processed_age_seconds=last_processed_age,
            last_safe_error_code=self.last_safe_error_code,
            inference_status=self.inference_status,
            stale_threshold_seconds=stale_threshold,
        )
        processing_fps = float(self.metrics.fps) if self.frames_processed > 0 else 0.0
        return {
            "display_status": display_status,
            "camera_opened": bool(self.camera_opened),
            "capture_loop_running": bool(self.capture_loop_running),
            "capture_running": bool(self.capture_loop_running),
            "frames_captured": int(self.frames_captured),
            "frames_processed": int(self.frames_processed),
            "last_frame_timestamp": (
                float(self.last_frame_timestamp) if self.last_frame_timestamp else None
            ),
            "last_frame_age_seconds": last_frame_age,
            "last_processed_age_seconds": last_processed_age,
            "processing_fps": processing_fps,
            "preview_fps": (
                _windowed_fps(self.preview_timestamps) if self.preview_frames_emitted > 0 else 0.0
            ),
            "preview_frames_emitted": int(self.preview_frames_emitted),
            "inference_status": self.inference_status,
            "last_safe_error_code": self.last_safe_error_code,
            "safe_error_code": self.last_safe_error_code,
            "camera_backend": self.camera_backend,
            "camera_index": self.camera_index,
            "started_at": float(self.start_time) if self.start_time else None,
            "stopped_at": float(self.stopped_at) if getattr(self, "stopped_at", None) else None,
            "thread_running": bool(self.thread and self.thread.is_alive()),
        }


_sessions: dict[str, LiveSession] = {}
_sessions_lock = threading.Lock()
_single_source_limit = threading.Semaphore(1)


def _parse_webcam_index(identifier) -> int:
    raw = str(identifier).strip()
    try:
        idx = int(raw)
    except (TypeError, ValueError):
        from ..inputs.webcam import CameraOpenError

        raise CameraOpenError(
            "Invalid camera index: must be a non-negative integer", "camera_invalid_index"
        )
    if idx < 0:
        from ..inputs.webcam import CameraOpenError

        raise CameraOpenError(
            "Invalid camera index: must be a non-negative integer", "camera_invalid_index"
        )
    return idx


def _get_input_source(config: CameraSourceConfig):
    if config.source_type == "webcam":
        from ..inputs.webcam import WebcamInput

        return WebcamInput(device_index=_parse_webcam_index(config.identifier))
    elif config.source_type in ("rtsp", "http"):
        from ..inputs.rtsp import RtspStreamInput

        return RtspStreamInput(url=config.identifier, timeout_ms=config.timeout_ms)
    else:
        from ..inputs.test_input import TestVideoInput

        return TestVideoInput(config.identifier) if config.identifier else _synthetic_input()


def _synthetic_input():
    class SyntheticInput:
        def __init__(self):
            self.cap = None
            self._open = False
            self.camera_opened = False
            self.backend_name = None

        def open(self):
            self._open = True
            self.camera_opened = True

        def metadata(self):
            from ..inputs.base import VideoMetadata

            return VideoMetadata(
                width=640, height=360, fps=15, frame_count=-1, codec="raw", duration_seconds=0
            )

        def frames(self):
            idx = 0
            while self._open:
                frame = np.zeros((360, 640, 3), dtype=np.uint8)
                cv2.circle(frame, (320 + int(20 * np.sin(idx * 0.1)), 180), 20, (255, 255, 255), -1)
                from ..inputs.base import FramePacket

                yield FramePacket(frame=frame, frame_index=idx, timestamp_seconds=idx / 15.0)
                idx += 1
                time.sleep(0.066)

        def close(self):
            self._open = False
            self.camera_opened = False

    return SyntheticInput()


def _bounded_delay(attempt: int, base_ms: int, max_ms: int) -> float:
    delay = base_ms * (2 ** (attempt - 1))
    return min(delay, max_ms) / 1000.0


def _run_live(session: LiveSession, detector: ObjectDetector):
    tracker = SimpleCentroidTracker(
        max_distance=svc_settings.tracking_max_distance,
        max_missing=svc_settings.tracking_max_missing,
    )
    orientation = build_orientation_estimator(
        method_version=svc_settings.orientation_method_version,
        face_model_path=svc_settings.mediapipe_face_model_path or None,
        left_threshold=svc_settings.orientation_left_threshold,
        right_threshold=svc_settings.orientation_right_threshold,
        backward_aspect=svc_settings.orientation_backward_aspect,
        backward_max_bbox_height=svc_settings.orientation_backward_max_bbox_height,
    )
    behavior_config = BehaviorConfig(
        cooldown_seconds=svc_settings.behavior_cooldown_seconds,
        leaving_absence_seconds=svc_settings.leaving_absence_seconds,
        tracking_lost_seconds=svc_settings.tracking_lost_seconds,
        tracking_lost_cooldown_seconds=svc_settings.tracking_lost_cooldown_seconds,
        buffer_max_gap_seconds=svc_settings.buffer_max_gap_seconds,
        min_support_duration_seconds=svc_settings.behavior_min_support_duration_seconds,
    )
    engine = TemporalEventEngine(behavior_config)
    renderer = BoundingBoxRenderer()
    reconnect_attempt = 0
    stale_count = 0
    prev_capture_time: float | None = None

    acquired = False
    while not session.stop_token.is_set():
        if _single_source_limit.acquire(timeout=0.5):
            acquired = True
            break
    if not acquired:
        session.state = SourceState.stopped
        session.capture_loop_running = False
        return

    try:
        session.state = SourceState.connecting
        session.health = HealthState.unknown
        session.start_time = time.time()
        if session.config.source_type == "webcam":
            try:
                session.camera_index = _parse_webcam_index(session.config.identifier)
            except Exception:
                session.camera_index = None

        while not session.stop_token.is_set():
            source = None
            try:
                source = _get_input_source(session.config)
                session.active_source = source
                source.open()
                session.camera_opened = bool(getattr(source, "camera_opened", True))
                session.camera_backend = getattr(source, "backend_name", None)
                if session.config.source_type == "webcam" and session.camera_backend is None:
                    session.camera_backend = getattr(source, "backend_name", None)
                session.capture_loop_running = True
                session.state = SourceState.monitoring
                session.health = HealthState.unknown
                session.last_safe_error_code = None
                session.error = None
                reconnect_attempt = 0
                stale_count = 0
                prev_capture_time = None

                for packet in source.frames():
                    if session.stop_token.is_set():
                        break
                    frame = packet.frame
                    if frame is None or getattr(frame, "size", 0) == 0:
                        continue
                    now = time.time()
                    frame_timeout = session.config.frame_timeout_ms / 1000.0
                    if prev_capture_time is not None and now - prev_capture_time > frame_timeout:
                        stale_count += 1
                        session.health = HealthState.degraded
                        if stale_count >= session.config.max_stale_frames:
                            session.state = SourceState.reconnecting
                            session.last_safe_error_code = "source_disconnected"
                            session.error = _SAFE_ERROR_MESSAGES["source_disconnected"]
                            break
                    else:
                        stale_count = 0
                        session.health = HealthState.healthy
                    prev_capture_time = now
                    session.last_frame_timestamp = now
                    session.metrics.last_frame_time = now
                    session.frames_captured += 1
                    session.metrics.frames_captured = session.frames_captured
                    session.metrics.frame_count = session.frames_captured

                    session.inference_status = "running"
                    t0 = time.time()
                    try:
                        dets = detector.detect(packet.frame)
                    except Exception as e:
                        session.inference_status = "error"
                        session.last_safe_error_code = "inference_error"
                        session.error = _SAFE_ERROR_MESSAGES["inference_error"]
                        session.health = HealthState.degraded
                        logger.error(
                            "live detect failed session=%s error_type=%s",
                            session.session_id,
                            type(e).__name__,
                        )
                        continue
                    latency = (time.time() - t0) * 1000
                    session.metrics.latency_ms = latency

                    tracker._current_frame = packet.frame_index
                    tracker.update(dets)
                    tracks = tracker.get_active_tracks()
                    for deleted_tid in tracker.drain_deleted_track_ids():
                        orientation.forget_track(deleted_tid)
                        engine.reset_orientation_track(deleted_tid)
                    engine.cleanup_expired(packet.frame_index)
                    observations = []
                    if hasattr(orientation, "estimate_for_tracks"):
                        observations = orientation.estimate_for_tracks(
                            packet.frame, tracks, packet.timestamp_seconds
                        )
                    else:
                        if hasattr(orientation, "set_frame"):
                            orientation.set_frame(packet.frame)
                        for tr in tracks:
                            observations.append(orientation.estimate(tr, packet.timestamp_seconds))
                    _live_by_id = {tr.track_id: tr for tr in tracks}
                    for obs in observations:
                        tr = _live_by_id.get(obs.track_id)
                        if tr is None:
                            continue
                        try:
                            tb = tr.bbox.bbox
                            if isinstance(obs.supporting_geometry, dict):
                                obs.supporting_geometry["bbox"] = {
                                    "x_min": float(tb.x_min),
                                    "y_min": float(tb.y_min),
                                    "x_max": float(tb.x_max),
                                    "y_max": float(tb.y_max),
                                }
                                obs.supporting_geometry["frame_number"] = packet.frame_index
                        except Exception:
                            pass
                    for obs in observations:
                        engine.mark_seen(
                            obs.track_id,
                            packet.frame_index,
                            bbox=(
                                obs.supporting_geometry.get("bbox")
                                if isinstance(obs.supporting_geometry, dict)
                                else None
                            ),
                            timestamp=packet.timestamp_seconds,
                        )
                        evs = engine.process_observation(
                            obs, packet.frame_index, session.session_id
                        )
                        for ev in evs:
                            session.events.append(ev)
                            session.metrics.alert_latency_ms = (time.time() - t0) * 1000

                    missing = []
                    for tid in list(engine.leaving_rule.last_seen.keys()):
                        if tid not in {tr.track_id for tr in tracks}:
                            missing.append(tid)
                    if missing:
                        evs = engine.mark_missing_tracks(
                            missing,
                            packet.frame_index,
                            session.session_id,
                            timestamp=packet.timestamp_seconds,
                        )
                        session.events.extend(evs)

                    active_events = [e for e in session.events if e.end_frame == packet.frame_index]
                    annotated = renderer.render(
                        packet.frame,
                        dets,
                        tracks,
                        observations,
                        active_events,
                        track_statuses=engine.get_track_statuses({tr.track_id for tr in tracks}),
                    )

                    session.frames_processed += 1
                    session.metrics.frames_processed = session.frames_processed
                    session.last_processed_timestamp = now
                    session.processed_timestamps.append(now)
                    session.metrics.fps = _windowed_fps(session.processed_timestamps)
                    if session.last_safe_error_code == "inference_error":
                        session.last_safe_error_code = None
                        session.error = None
                    session.inference_status = "running"

                    try:
                        small = cv2.resize(annotated, (320, 180))
                        ok_enc, jpeg = cv2.imencode(".jpg", small)
                    except Exception as e:
                        ok_enc, jpeg = False, None
                        logger.error(
                            "live preview encode failed session=%s error_type=%s",
                            session.session_id,
                            type(e).__name__,
                        )
                    if not ok_enc or jpeg is None:
                        session.last_safe_error_code = "preview_encode_failed"
                        session.error = _SAFE_ERROR_MESSAGES["preview_encode_failed"]
                        continue
                    try:
                        session.preview_queue.put_nowait(jpeg.tobytes())
                    except queue.Full:
                        try:
                            session.preview_queue.get_nowait()
                        except queue.Empty:
                            pass
                        session.metrics.dropped_frames += 1
                        try:
                            session.preview_queue.put_nowait(jpeg.tobytes())
                        except queue.Full:
                            pass

                    if session.frames_processed % 30 == 0:
                        logger.info(
                            "live %s fps=%.1f captured=%s processed=%s",
                            session.session_id,
                            session.metrics.fps,
                            session.frames_captured,
                            session.frames_processed,
                        )

                session.capture_loop_running = False
                session.camera_opened = False
                if not session.stop_token.is_set() and session.state != SourceState.reconnecting:
                    if session.config.source_type in ("webcam", "rtsp", "http"):
                        code = (
                            "camera_no_frames"
                            if session.frames_captured == 0
                            else "source_disconnected"
                        )
                        session.last_safe_error_code = code
                        session.error = _SAFE_ERROR_MESSAGES.get(
                            code, _SAFE_ERROR_MESSAGES["source_disconnected"]
                        )
                        session.state = SourceState.reconnecting
                        session.health = HealthState.unhealthy
                    else:
                        session.state = SourceState.disconnected
                        session.health = HealthState.unhealthy
                        if "source_disconnected" != session.last_safe_error_code:
                            session.last_safe_error_code = (
                                session.last_safe_error_code or "source_disconnected"
                            )
                            session.error = _SAFE_ERROR_MESSAGES["source_disconnected"]

            except Exception as e:
                code = _safe_error_code(e)
                session.last_safe_error_code = code
                session.error = _SAFE_ERROR_MESSAGES.get(code, _SAFE_ERROR_MESSAGES["source_error"])
                session.health = HealthState.unhealthy
                session.state = SourceState.reconnecting
                session.capture_loop_running = False
                session.camera_opened = False
                if session.inference_status == "running":
                    session.inference_status = "error"
                logger.error(
                    "live source error session=%s code=%s error_type=%s detail=%s",
                    session.session_id,
                    code,
                    type(e).__name__,
                    _redact(str(e))[:200],
                )
            finally:
                session.capture_loop_running = False
                session.camera_opened = False
                if session.active_source is source:
                    session.active_source = None
                try:
                    if source is not None:
                        source.close()
                except Exception:
                    pass
            if session.stop_token.is_set():
                break
            if session.state == SourceState.reconnecting and not session.stop_token.is_set():
                reconnect_attempt += 1
                if reconnect_attempt > session.config.reconnect_max_attempts:
                    session.state = SourceState.failed
                    session.health = HealthState.unhealthy
                    break
                delay = _bounded_delay(
                    reconnect_attempt,
                    session.config.reconnect_base_delay_ms,
                    session.config.reconnect_max_delay_ms,
                )
                session.metrics.reconnect_count += 1
                logger.info(
                    "reconnecting %s attempt %s delay %ss code=%s",
                    session.session_id,
                    reconnect_attempt,
                    delay,
                    session.last_safe_error_code,
                )
                if session.stop_token.wait(delay):
                    break
            elif not session.stop_token.is_set():
                break

        if session.stop_token.is_set():
            session.state = SourceState.stopped
            if session.inference_status == "running":
                session.inference_status = "stopped"
        if session.state not in (SourceState.failed, SourceState.stopped):
            session.state = SourceState.stopped
    finally:
        session.capture_loop_running = False
        session.camera_opened = False
        session.active_source = None
        _single_source_limit.release()
        if session.stop_token.is_set():
            session.state = SourceState.stopped


def create_session(config: CameraSourceConfig) -> LiveSession:
    session_id = str(uuid.uuid4())
    session = LiveSession(session_id=session_id, config=config, state=SourceState.testing)
    if config.source_type == "webcam":
        try:
            session.camera_index = _parse_webcam_index(config.identifier)
        except Exception:
            session.camera_index = None
    with _sessions_lock:
        _sessions[session_id] = session
    return session


def get_session(session_id: str) -> LiveSession | None:
    with _sessions_lock:
        return _sessions.get(session_id)


def list_sessions() -> list[LiveSession]:
    with _sessions_lock:
        return list(_sessions.values())


def start_session(session_id: str, detector: ObjectDetector) -> LiveSession:
    session = get_session(session_id)
    if not session:
        raise KeyError(f"session {session_id} not found")
    with session.lock:
        if session.state in (
            SourceState.monitoring,
            SourceState.connected,
            SourceState.connecting,
            SourceState.reconnecting,
        ):
            raise ValueError("already monitoring")
        if session.thread and session.thread.is_alive():
            raise ValueError("already running")
        session.stop_token.clear()
        session.frames_captured = 0
        session.frames_processed = 0
        session.preview_frames_emitted = 0
        session.stopped_at = None
        session.last_frame_timestamp = 0.0
        session.last_processed_timestamp = 0.0
        session.processed_timestamps.clear()
        session.preview_timestamps.clear()
        session.camera_opened = False
        session.capture_loop_running = False
        session.camera_backend = None
        session.last_safe_error_code = None
        session.inference_status = "not_started"
        session.error = None
        session.metrics = LiveMetrics()
        session.state = SourceState.connecting
        session.thread = threading.Thread(target=_run_live, args=(session, detector), daemon=True)
        session.thread.start()
    return session


def stop_session(session_id: str) -> LiveSession:
    session = get_session(session_id)
    if not session:
        raise KeyError(f"session {session_id} not found")
    session.stop_token.set()
    if session.thread and session.thread.is_alive():
        session.thread.join(timeout=2)
    if session.thread and session.thread.is_alive():
        source = session.active_source
        if source is not None:
            try:
                source.close()
            except Exception:
                pass
        session.thread.join(timeout=3)
    session.state = SourceState.stopped
    session.stopped_at = time.time()
    session.health = HealthState.unknown
    session.camera_opened = False
    session.capture_loop_running = False
    if session.inference_status == "running":
        session.inference_status = "stopped"
    try:
        while not session.preview_queue.empty():
            session.preview_queue.get_nowait()
    except queue.Empty:
        pass
    return session


def delete_session(session_id: str) -> None:
    with _sessions_lock:
        sess = _sessions.get(session_id)
        if sess:
            sess.stop_token.set()
            if sess.thread and sess.thread.is_alive():
                sess.thread.join(timeout=2)
            if sess.thread and sess.thread.is_alive() and sess.active_source is not None:
                try:
                    sess.active_source.close()
                except Exception:
                    pass
                sess.thread.join(timeout=2)
            _sessions.pop(session_id, None)
