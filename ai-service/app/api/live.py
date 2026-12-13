import queue
import threading
import time
import uuid

from fastapi import APIRouter, Depends, HTTPException, Request
from fastapi.responses import Response, StreamingResponse

from ..config.settings import settings
from ..inputs.camera_config import CameraSourceConfig, SourceState
from ..live.session import (
    create_session,
    get_session,
    latest_preview_frame,
    list_sessions,
    preview_client_connected,
    preview_client_disconnected,
    start_session,
    stop_session,
)

router = APIRouter()
_detector = None
_audit_log = []

PREVIEW_CONTENT_TYPE = "multipart/x-mixed-replace; boundary=frame"
_PREVIEW_WAIT_SECONDS = 0.25


def set_detector(detector):
    global _detector
    _detector = detector


def require_auth(request: Request):
    token = request.headers.get("Authorization")
    expected = settings.ai_service_token
    if not expected or expected == "dev-token-change-me":
        if settings.environment == "production":
            raise HTTPException(status_code=503, detail="AI service token is not configured")
        return True
    if token != f"Bearer {expected}":
        raise HTTPException(status_code=401, detail="Unauthorized")
    return True


def _audit(action: str, session_id: str, request: Request):
    _audit_log.append(
        {
            "action": action,
            "session_id": session_id,
            "ip": request.client.host if request.client else "unknown",
            "time": time.time(),
            "correlation_id": request.headers.get("X-Correlation-Id", str(uuid.uuid4())),
        }
    )


def _ensure_preview_state(sess):
    if not hasattr(sess, "preview_condition"):
        sess.preview_condition = threading.Condition()
    if not hasattr(sess, "preview_frame_sequence"):
        sess.preview_frame_sequence = 0
    if not hasattr(sess, "preview_frames_generated"):
        sess.preview_frames_generated = 0
    if not hasattr(sess, "preview_latest_jpeg"):
        sess.preview_latest_jpeg = None
    if not hasattr(sess, "last_preview_frame_timestamp"):
        sess.last_preview_frame_timestamp = 0.0
    if not hasattr(sess, "active_preview_clients"):
        sess.active_preview_clients = 0
    if not hasattr(sess, "preview_disconnect_count"):
        sess.preview_disconnect_count = 0
    if not hasattr(sess, "last_preview_disconnect_reason"):
        sess.last_preview_disconnect_reason = None


def mjpeg_frames(sess):
    _ensure_preview_state(sess)
    preview_client_connected(sess)
    reason = "generator_closed"
    try:
        with sess.preview_condition:
            last_seen = (
                sess.preview_frame_sequence - 1
                if sess.preview_latest_jpeg is not None and sess.preview_frame_sequence > 0
                else sess.preview_frame_sequence
            )
        while True:
            jpeg = None
            with sess.preview_condition:
                while True:
                    if sess.stop_token.is_set() or sess.state in (
                        SourceState.stopped,
                        SourceState.failed,
                    ):
                        reason = "stream_stopped"
                        return
                    try:
                        legacy = sess.preview_queue.get_nowait()
                    except queue.Empty:
                        legacy = None
                    if legacy:
                        sess.preview_latest_jpeg = legacy
                        sess.preview_frame_sequence += 1
                        sess.preview_frames_generated += 1
                        sess.last_preview_frame_timestamp = time.time()
                        sess.preview_condition.notify_all()
                    if (
                        sess.preview_frame_sequence > last_seen
                        and sess.preview_latest_jpeg is not None
                    ):
                        jpeg = sess.preview_latest_jpeg
                        last_seen = sess.preview_frame_sequence
                        break
                    sess.preview_condition.wait(timeout=_PREVIEW_WAIT_SECONDS)
            sess.preview_frames_emitted = getattr(sess, "preview_frames_emitted", 0) + 1
            preview_ts = getattr(sess, "preview_timestamps", None)
            if preview_ts is not None:
                try:
                    preview_ts.append(time.time())
                except Exception:
                    pass
            yield (
                b"--frame\r\n"
                b"Content-Type: image/jpeg\r\n"
                b"Content-Length: " + str(len(jpeg)).encode() + b"\r\n\r\n" + jpeg + b"\r\n"
            )
    except GeneratorExit:
        reason = "client_disconnect"
        raise
    finally:
        preview_client_disconnected(sess, reason)


@router.post("/live/start")
def live_start(request: Request, payload: dict, auth=Depends(require_auth)):
    if _detector is None or not _detector.is_loaded():
        raise HTTPException(status_code=503, detail="Model not loaded")
    source_type = payload.get("source_type", "webcam")
    identifier = payload.get("identifier", "0")
    if identifier is None or (isinstance(identifier, str) and not identifier.strip()):
        raise HTTPException(status_code=422, detail="identifier required")
    if source_type not in ("webcam", "rtsp", "http", "test", "test_source", "test_stream"):
        raise HTTPException(status_code=422, detail="unsupported source_type")
    identifier = str(identifier)
    if len(identifier) > 500:
        raise HTTPException(status_code=422, detail="identifier too long")
    config = CameraSourceConfig(source_type=source_type, identifier=identifier)
    try:
        config.validate()
    except ValueError as e:
        raise HTTPException(status_code=422, detail=str(e))
    sessions = list_sessions()
    active = [
        s
        for s in sessions
        if s.state
        in (
            SourceState.monitoring,
            SourceState.connected,
            SourceState.connecting,
            SourceState.reconnecting,
        )
        and s.thread
        and s.thread.is_alive()
    ]
    if len(active) >= 1:
        raise HTTPException(status_code=409, detail="single-source limit: already monitoring")
    session = create_session(config)
    try:
        start_session(session.session_id, _detector)
    except ValueError as e:
        raise HTTPException(status_code=409, detail=str(e))
    _audit("live_start", session.session_id, request)
    return {
        "session_id": session.session_id,
        "status": session.state.value,
        "source_type": source_type,
        "diagnostics": session.diagnostics_snapshot(),
    }


@router.post("/live/{session_id}/stop")
def live_stop(session_id: str, request: Request, auth=Depends(require_auth)):
    try:
        uuid.UUID(session_id)
    except ValueError:
        raise HTTPException(status_code=422, detail="invalid session_id")
    sess = get_session(session_id)
    if not sess:
        raise HTTPException(status_code=404, detail="session not found")
    if sess.state == SourceState.stopped:
        _audit("live_stop_idempotent", session_id, request)
        return {"session_id": session_id, "status": sess.state.value}
    stop_session(session_id)
    _audit("live_stop", session_id, request)
    return {"session_id": session_id, "status": SourceState.stopped.value}


@router.get("/live/{session_id}/health")
def live_health(session_id: str, request: Request, auth=Depends(require_auth)):
    try:
        uuid.UUID(session_id)
    except ValueError:
        raise HTTPException(status_code=422, detail="invalid session_id")
    sess = get_session(session_id)
    if not sess:
        raise HTTPException(status_code=404, detail="session not found")
    diagnostics = sess.diagnostics_snapshot()
    return {
        "session_id": session_id,
        "state": sess.state.value,
        "health": sess.health.value,
        "last_frame_time": sess.last_frame_timestamp,
        "metrics": {
            "fps": sess.metrics.fps,
            "processing_fps": diagnostics.get("processing_fps", 0.0),
            "preview_fps": diagnostics.get("preview_fps", 0.0),
            "latency_ms": sess.metrics.latency_ms,
            "alert_latency_ms": sess.metrics.alert_latency_ms,
            "frame_count": sess.metrics.frame_count,
            "frames_captured": sess.frames_captured,
            "frames_processed": sess.frames_processed,
            "dropped_frames": sess.metrics.dropped_frames,
            "reconnect_count": sess.metrics.reconnect_count,
            "person_detections": diagnostics.get("person_detections", 0),
            "phone_detections": diagnostics.get("phone_detections", 0),
            "frames_with_person": diagnostics.get("frames_with_person", 0),
            "frames_with_phone": diagnostics.get("frames_with_phone", 0),
            "preview_delivery_status": diagnostics.get("preview_delivery_status"),
        },
        "diagnostics": diagnostics,
        "error": sess.error,
        "last_safe_error_code": sess.last_safe_error_code,
    }


@router.get("/live/{session_id}/events")
def live_events(session_id: str, request: Request, auth=Depends(require_auth)):
    try:
        uuid.UUID(session_id)
    except ValueError:
        raise HTTPException(status_code=422, detail="invalid session_id")
    sess = get_session(session_id)
    if not sess:
        raise HTTPException(status_code=404, detail="session not found")
    return {
        "session_id": session_id,
        "total": len(sess.events),
        "events": [
            {
                "event_id": getattr(e, "event_id", str(uuid.uuid4())),
                "track_id": getattr(e, "track_id", 0),
                "event_type": getattr(e, "event_type", "unknown"),
                "start_frame": getattr(e, "start_frame", 0),
                "end_frame": getattr(e, "end_frame", 0),
                "explanation": getattr(e, "explanation", ""),
            }
            for e in sess.events
        ],
    }


@router.get("/live/{session_id}/preview")
def live_preview(session_id: str, request: Request, auth=Depends(require_auth)):
    try:
        uuid.UUID(session_id)
    except ValueError:
        raise HTTPException(status_code=422, detail="invalid session_id")
    sess = get_session(session_id)
    if not sess:
        raise HTTPException(status_code=404, detail="session not found")
    if sess.state not in (
        SourceState.monitoring,
        SourceState.connected,
        SourceState.connecting,
        SourceState.degraded,
        SourceState.reconnecting,
    ):
        raise HTTPException(status_code=409, detail="not monitoring")

    return StreamingResponse(
        mjpeg_frames(sess),
        media_type=PREVIEW_CONTENT_TYPE,
        headers={"Cache-Control": "no-cache, no-store", "X-Accel-Buffering": "no"},
    )


@router.get("/live/{session_id}/frame")
def live_preview_frame(session_id: str, request: Request, auth=Depends(require_auth)):
    try:
        uuid.UUID(session_id)
    except ValueError:
        raise HTTPException(status_code=422, detail="invalid session_id")
    sess = get_session(session_id)
    if not sess:
        raise HTTPException(status_code=404, detail="session not found")
    if sess.state not in (
        SourceState.monitoring,
        SourceState.connected,
        SourceState.connecting,
        SourceState.degraded,
        SourceState.reconnecting,
    ):
        raise HTTPException(status_code=409, detail="not monitoring")
    _ensure_preview_state(sess)
    sequence, jpeg = latest_preview_frame(sess)
    if jpeg is None:
        raise HTTPException(status_code=409, detail="no frame available")
    return Response(
        jpeg,
        media_type="image/jpeg",
        headers={
            "Cache-Control": "no-cache, no-store",
            "X-Accel-Buffering": "no",
            "X-Preview-Sequence": str(sequence),
        },
    )
