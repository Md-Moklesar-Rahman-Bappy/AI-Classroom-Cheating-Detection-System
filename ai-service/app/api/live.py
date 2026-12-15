import queue
import threading
import time
import uuid
from pathlib import Path

from fastapi import APIRouter, Depends, HTTPException, Request
from fastapi.responses import FileResponse, Response, StreamingResponse

from ..config.settings import settings
from ..inputs.camera_config import CameraSourceConfig, SourceState
from ..live.preview import normalize_preview_profile, resolve_preview_profile
from ..live.session import (
    apply_preview_profile,
    create_session,
    get_session,
    latest_preview_frame,
    list_sessions,
    preview_client_connected,
    preview_client_disconnected,
    set_preview_profile,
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
    if not hasattr(sess, "preview_profile"):
        apply_preview_profile(sess, resolve_preview_profile(getattr(sess, "preview_profile", None)))
    if not hasattr(sess, "actual_preview_width"):
        sess.actual_preview_width = None
    if not hasattr(sess, "actual_preview_height"):
        sess.actual_preview_height = None
    if not hasattr(sess, "preview_encode_latency_ms"):
        sess.preview_encode_latency_ms = None
    if not hasattr(sess, "preview_encode_latency_avg_ms"):
        sess.preview_encode_latency_avg_ms = None
    if not hasattr(sess, "preview_encode_count"):
        sess.preview_encode_count = 0
    if not hasattr(sess, "capture_width"):
        sess.capture_width = None
    if not hasattr(sess, "capture_height"):
        sess.capture_height = None


def _preview_headers(sess) -> dict:
    _ensure_preview_state(sess)
    d = sess.diagnostics_snapshot()
    headers = {
        "X-Preview-Profile": str(d.get("preview_profile") or "low"),
        "X-Preview-Width": str(d.get("preview_width") or 320),
        "X-Preview-Height": str(d.get("preview_height") or 180),
        "X-Preview-Jpeg-Quality": str(d.get("preview_jpeg_quality") or 80),
    }
    if d.get("actual_preview_width") and d.get("actual_preview_height"):
        headers["X-Actual-Preview-Width"] = str(d["actual_preview_width"])
        headers["X-Actual-Preview-Height"] = str(d["actual_preview_height"])
    return headers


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
    preview_raw = payload.get("preview_profile", payload.get("preview_quality", "low"))
    try:
        preview_profile = normalize_preview_profile("low" if preview_raw is None else preview_raw)
    except ValueError as e:
        raise HTTPException(status_code=422, detail=str(e))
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
    session = create_session(config, preview_profile=preview_profile.name)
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


@router.post("/live/{session_id}/preview-quality")
def live_preview_quality(
    session_id: str, request: Request, payload: dict, auth=Depends(require_auth)
):
    try:
        uuid.UUID(session_id)
    except ValueError:
        raise HTTPException(status_code=422, detail="invalid session_id")
    sess = get_session(session_id)
    if not sess:
        raise HTTPException(status_code=404, detail="session not found")
    raw = None
    if isinstance(payload, dict):
        raw = payload.get("preview_profile", payload.get("preview_quality", payload.get("profile")))
    try:
        profile = normalize_preview_profile(raw)
    except ValueError as e:
        raise HTTPException(status_code=422, detail=str(e))
    # Switches only the preview derivation; capture/detector untouched and
    # connected MJPEG clients keep receiving (next frame at the new size).
    applied = set_preview_profile(sess, profile)
    _audit("live_preview_quality", session_id, request)
    return {
        "session_id": session_id,
        "preview_profile": applied["name"],
        "preview_width": applied["width"],
        "preview_height": applied["height"],
        "preview_resolution": applied["resolution"],
        "selected_preview_resolution": applied["resolution"],
        "actual_preview_width": getattr(sess, "actual_preview_width", None),
        "actual_preview_height": getattr(sess, "actual_preview_height", None),
        "preview_jpeg_quality": applied["jpeg_quality"],
        "diagnostics": sess.diagnostics_snapshot(),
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
            "preview_profile": diagnostics.get("preview_profile"),
            "preview_width": diagnostics.get("preview_width"),
            "preview_height": diagnostics.get("preview_height"),
            "actual_preview_width": diagnostics.get("actual_preview_width"),
            "actual_preview_height": diagnostics.get("actual_preview_height"),
            "preview_encode_latency_avg_ms": diagnostics.get("preview_encode_latency_avg_ms"),
        },
        "diagnostics": diagnostics,
        "error": sess.error,
        "last_safe_error_code": sess.last_safe_error_code,
    }


def _live_event_payload(sess, e):
    ev_id = getattr(e, "event_id", None) or str(uuid.uuid4())
    start = getattr(e, "start_frame", None)
    if start is None:
        start = getattr(e, "frame_number", 0)
    end = getattr(e, "end_frame", None)
    if end is None:
        end = start
    evidence_file = getattr(sess, "evidence_by_event", {}).get(ev_id)
    return {
        "event_id": ev_id,
        "track_id": getattr(e, "track_id", 0) or 0,
        "event_type": getattr(e, "event_type", "unknown"),
        "event_code": getattr(e, "event_code", ""),
        "start_frame": start,
        "end_frame": end,
        "explanation": getattr(e, "explanation", "") or getattr(e, "event_type", ""),
        "timestamp_seconds": getattr(e, "timestamp_seconds", None),
        "bbox": getattr(e, "bbox", None),
        "has_evidence": bool(evidence_file),
        "evidence_file": evidence_file,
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
        "events": [_live_event_payload(sess, e) for e in sess.events],
    }


@router.get("/live/{session_id}/evidence/{filename}")
def live_evidence_file(
    session_id: str, filename: str, request: Request, auth=Depends(require_auth)
):
    try:
        uuid.UUID(session_id)
    except ValueError:
        raise HTTPException(status_code=422, detail="invalid session_id")
    sess = get_session(session_id)
    if not sess:
        raise HTTPException(status_code=404, detail="session not found")
    known = set(getattr(sess, "evidence_by_event", {}).values())
    safe_name = Path(filename).name
    if safe_name != filename or safe_name not in known:
        raise HTTPException(status_code=404, detail="evidence not found")
    base = (Path(settings.evidence_dir) / session_id).resolve()
    target = (base / safe_name).resolve()
    if target.parent != base or not target.is_file():
        raise HTTPException(status_code=404, detail="evidence not found")
    _audit("live_evidence_accessed", session_id, request)
    return FileResponse(
        target,
        media_type="image/jpeg",
        headers={
            "Cache-Control": "no-cache, no-store",
            "X-Content-Type-Options": "nosniff",
        },
    )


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

    headers = {"Cache-Control": "no-cache, no-store", "X-Accel-Buffering": "no"}
    headers.update(_preview_headers(sess))
    return StreamingResponse(
        mjpeg_frames(sess),
        media_type=PREVIEW_CONTENT_TYPE,
        headers=headers,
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
    headers = {
        "Cache-Control": "no-cache, no-store",
        "X-Accel-Buffering": "no",
        "X-Preview-Sequence": str(sequence),
    }
    headers.update(_preview_headers(sess))
    # Actual encoded size for this frame (profile canvas after letterbox).
    p = resolve_preview_profile(getattr(sess, "preview_profile", "low"))
    headers["X-Actual-Preview-Width"] = str(p.width)
    headers["X-Actual-Preview-Height"] = str(p.height)
    return Response(jpeg, media_type="image/jpeg", headers=headers)
