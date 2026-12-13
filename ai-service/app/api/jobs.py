import tempfile
import uuid
from pathlib import Path

from fastapi import (
    APIRouter,
    BackgroundTasks,
    Depends,
    File,
    Form,
    HTTPException,
    Request,
    UploadFile,
)

from ..config.settings import settings
from ..core.logging import get_logger
from ..jobs.models import JobStatus

logger = get_logger(__name__)
router = APIRouter()

_service = None


def get_service():
    if _service is None:
        raise HTTPException(status_code=503, detail="Service not ready")
    return _service


def set_service(svc) -> None:
    global _service
    _service = svc


def _require_token(token: str | None = None):
    configured = settings.ai_service_token
    if not configured or configured == "dev-token-change-me":
        # Dev sentinel disables enforcement locally, but fail closed in
        # production: never serve job APIs with a default/missing token.
        if settings.environment == "production":
            raise HTTPException(status_code=503, detail="AI service token is not configured")
        return
    if token != f"Bearer {configured}":
        raise HTTPException(status_code=401, detail="Authentication required")


def require_token(request: Request):
    _require_token(request.headers.get("Authorization"))


def _dispatch_processing(service, job_id: str, background_tasks: BackgroundTasks) -> None:
    """Run recorded processing according to ``job_processing_mode``.

    ``async`` (default): the response is sent as soon as the job is
    persisted and the remote id is known; processing continues in a
    background task (serialized by the service processing lock) and Laravel
    observes progress through the existing poll endpoints. ``sync`` keeps
    the legacy process-inside-the-request behaviour as a rollback switch.
    """
    if str(settings.job_processing_mode).lower() == "sync":
        service.process_job_safely(job_id)
    else:
        background_tasks.add_task(service.process_job_safely, job_id)


def _find_existing_job(service, dashboard_job_id: str | None, correlation_id: str | None):
    """Find a previously accepted job by its stable idempotency keys.

    The repository is keyed by remote job_id, so looking a dashboard id up
    with get() can never match; scan by correlation/dashboard ids instead.
    """
    repo = service.job_repo
    if dashboard_job_id:
        try:
            existing = repo.get_by_dashboard_job_id(str(dashboard_job_id))
        except Exception:
            existing = None
        if existing is not None:
            return existing
    if correlation_id:
        try:
            return repo.get_by_correlation_id(correlation_id)
        except Exception:
            return None
    return None


@router.post("/jobs/recorded")
async def create_recorded_job(
    request: Request,
    background_tasks: BackgroundTasks,
    file: UploadFile = File(...),
    original_filename: str = Form(None),
    mime_type: str = Form(None),
    file_size: str = Form(None),
    file_checksum: str = Form(None),
    model_version: str = Form(None),
    config: str = Form(None),
    correlation_id: str = Form(None),
    dashboard_job_id: str = Form(None),
    service=Depends(get_service),
    auth=Depends(require_token),
):
    # Correlation ID from header or form
    corr = request.headers.get("X-Correlation-Id") or correlation_id or str(uuid.uuid4())
    # Safe filename handling: use original_filename if provided, else file.filename, never trust path
    original = original_filename or file.filename or "upload.mp4"
    # No path traversal: strip directory, check for .., /, \
    original = Path(original).name
    if ".." in original or "/" in original or "\\" in original:
        raise HTTPException(status_code=422, detail="Invalid filename")
    suffix = Path(original).suffix.lower()
    if suffix and suffix not in {".mp4", ".avi", ".mov", ".mkv"}:
        raise HTTPException(status_code=422, detail="Unsupported file type")
    # MIME validation if provided
    if mime_type and mime_type not in {
        "video/mp4",
        "video/avi",
        "video/quicktime",
        "video/x-msvideo",
        "video/x-matroska",
        "application/octet-stream",
    }:
        # Allow but log; strict check on file content via VideoCapture later
        pass
    # Idempotency: a retry of the same local submission (same dashboard job
    # id or same stable correlation id) returns the already-accepted remote
    # job instead of creating a duplicate. A failed/cancelled remote job is
    # not reused, so a genuinely new attempt can create a fresh one.
    existing = _find_existing_job(service, dashboard_job_id, corr)
    if existing and existing.status.value not in ("failed", "cancelled"):
        return {
            "job_id": existing.job_id,
            "remote_job_id": existing.job_id,
            "status": existing.status.value,
            "progress_percent": existing.progress_percent,
            "failure_reason": existing.failure_reason,
            # Report the correlation actually stored for this job, not the
            # request's: a retry may carry a fresh correlation id while the
            # stored mapping (the one reconciliation lookups resolve) is the
            # original. Echoing the request value would ack a mapping that
            # by-correlation cannot resolve.
            "correlation_id": existing.correlation_id or corr,
        }
    tmp = None
    try:
        tmp_dir = Path(tempfile.gettempdir()) / "ai_input"
        tmp_dir.mkdir(parents=True, exist_ok=True)
        with tempfile.NamedTemporaryFile(delete=False, suffix=suffix or ".mp4", dir=tmp_dir) as t:
            tmp = Path(t.name)
            content = await file.read()
            max_bytes = service.max_upload_mb * 1024 * 1024
            if len(content) > max_bytes:
                raise HTTPException(status_code=422, detail="File too large")
            if len(content) == 0:
                raise HTTPException(status_code=422, detail="Empty file")
            if file_size and str(len(content)) != str(file_size):
                raise HTTPException(status_code=422, detail="File size mismatch")
            if file_checksum:
                import hashlib

                calc = hashlib.sha256(content).hexdigest()
                if calc.lower() != file_checksum.lower():
                    raise HTTPException(status_code=422, detail="File checksum mismatch")
            # MIME sniff: check via VideoCapture readability, not just extension
            t.write(content)
        # Validate video readability via VideoCapture (not just extension)
        try:
            cap = __import__("cv2").VideoCapture(str(tmp))
            if not cap.isOpened():
                raise ValueError("Unreadable video")
            ok, _ = cap.read()
            cap.release()
            if not ok:
                raise ValueError("No readable frames")
        except HTTPException:
            raise
        except Exception as e:
            raise HTTPException(status_code=422, detail=f"Invalid video content: {e}")
        job = service.create_job(tmp, original)
        # Store correlation and dashboard mapping BEFORE processing so any
        # concurrent/duplicate submission or reconciliation lookup can find
        # this job while it is still running.
        job.correlation_id = corr
        if dashboard_job_id:
            job.dashboard_job_id = str(dashboard_job_id)
        # Persist the idempotency keys before acknowledging so the remote
        # job is findable by correlation id even if this process restarts
        # before or during processing (durable store; no-op cost in-memory).
        service.job_repo.update(job)
        _dispatch_processing(service, job.job_id, background_tasks)
        job = service.job_repo.get(job.job_id)
        return {
            "job_id": job.job_id,
            "remote_job_id": job.job_id,
            "status": job.status.value,
            "progress_percent": job.progress_percent,
            "failure_reason": job.failure_reason,
            "correlation_id": corr,
            "config": config,
        }
    except HTTPException:
        raise
    except ValueError as e:
        raise HTTPException(status_code=422, detail=str(e))
    except Exception as e:
        logger.error(f"create job failed: {e}")
        raise HTTPException(status_code=500, detail="Internal error")
    finally:
        if tmp and tmp.exists():
            try:
                tmp.unlink()
            except Exception:
                pass


@router.get("/jobs/by-correlation/{correlation_id}")
def get_job_by_correlation(
    correlation_id: str, service=Depends(get_service), auth=Depends(require_token)
):
    """Reconciliation lookup: recover the remote job id for a dashboard
    correlation id whose submission acknowledgement was lost. 404 here
    definitively means no remote job was accepted for that correlation.
    """
    job = _find_existing_job(service, None, correlation_id)
    if job is None:
        raise HTTPException(status_code=404, detail="Job not found")
    return {
        "job_id": job.job_id,
        "remote_job_id": job.job_id,
        "status": job.status.value,
        "progress_percent": job.progress_percent,
        "failure_reason": job.failure_reason,
        "correlation_id": getattr(job, "correlation_id", None) or correlation_id,
        "dashboard_job_id": getattr(job, "dashboard_job_id", None),
    }


@router.get("/jobs/{job_id}")
def get_job(job_id: str, service=Depends(get_service), auth=Depends(require_token)):
    try:
        uuid.UUID(job_id)
    except ValueError:
        raise HTTPException(status_code=422, detail="Invalid job_id")
    job = service.job_repo.get(job_id)
    if job is None:
        raise HTTPException(status_code=404, detail="Job not found")
    return {
        "job_id": job.job_id,
        "status": job.status.value,
        "progress_percent": job.progress_percent,
        "frames_processed": job.frames_processed,
        "frames_total": job.frames_total,
        "failure_reason": job.failure_reason,
        "started_at": job.started_at,
        "finished_at": job.finished_at,
        "output_path": job.output_path,
        "output_metadata": job.output_metadata,
    }


@router.post("/jobs/{job_id}/cancel")
def cancel_job(job_id: str, service=Depends(get_service), auth=Depends(require_token)):
    job = service.job_repo.get(job_id)
    if job is None:
        raise HTTPException(status_code=404, detail="Job not found")
    if job.status in (JobStatus.completed, JobStatus.failed, JobStatus.cancelled):
        return {"job_id": job.job_id, "status": job.status.value}
    try:
        job = service.cancel(job_id)
        return {"job_id": job.job_id, "status": job.status.value}
    except ValueError as e:
        raise HTTPException(status_code=409, detail=str(e))


@router.post("/jobs/{job_id}/retry")
def retry_job(
    job_id: str,
    background_tasks: BackgroundTasks,
    service=Depends(get_service),
    auth=Depends(require_token),
):
    job = service.job_repo.get(job_id)
    if job is None:
        raise HTTPException(status_code=404, detail="Job not found")
    try:
        new_job = service.retry(job_id)
        _dispatch_processing(service, new_job.job_id, background_tasks)
        new_job = service.job_repo.get(new_job.job_id)
        return {"job_id": new_job.job_id, "status": new_job.status.value}
    except ValueError as e:
        raise HTTPException(status_code=409, detail=str(e))


@router.get("/jobs/{job_id}/events")
def get_events(job_id: str, service=Depends(get_service), auth=Depends(require_token)):
    job = service.job_repo.get(job_id)
    if job is None:
        raise HTTPException(status_code=404, detail="Job not found")
    phone_events = service.event_repo.list_by_job(job_id)
    behavior_events = (
        service.get_behavior_events(job_id) if hasattr(service, "get_behavior_events") else []
    )

    def _cat(code: str) -> str:
        if code.startswith("D"):
            return "detection"
        if code.startswith("B"):
            return "behavior"
        return "system"

    data = [
        {
            "event_id": e.event_id,
            "job_id": e.job_id,
            "event_type": e.event_type,
            "event_code": getattr(e, "event_code", "D2"),
            "event_name": getattr(e, "event_type", "Mobile Phone Detected"),
            "event_label": getattr(e, "event_type", "Mobile Phone Detected"),
            "event_category": getattr(e, "event_category", _cat(getattr(e, "event_code", "D2"))),
            "frame_number": e.frame_number,
            "timestamp_seconds": e.timestamp_seconds,
            "timestamp": e.timestamp_seconds,
            "class_id": e.class_id,
            "class_name": e.class_name,
            "confidence": e.confidence,
            "bbox": e.bbox,
            "track_id": getattr(e, "track_id", None),
            "associated_track_bbox": getattr(e, "associated_track_bbox", None),
            "phone_bbox": getattr(e, "phone_bbox", None),
            "requires_review": e.requires_review,
            "person_count": getattr(e, "person_count", 1),
            "person_bboxes": getattr(e, "person_bboxes", None),
            "seat_validation": getattr(e, "seat_validation", None),
            "experimental": getattr(e, "experimental", False),
            "track_generation": getattr(e, "track_generation", 1),
        }
        for e in phone_events
    ]
    for b in behavior_events:
        two_frame = getattr(b, "two_frame_evidence", None)
        data.append(
            {
                "event_id": b.event_id,
                "job_id": b.job_id,
                "event_type": b.event_type,
                "event_code": getattr(b, "event_code", "B1"),
                "event_name": getattr(b, "event_label", b.event_type),
                "event_label": getattr(b, "event_label", b.event_type),
                "event_category": getattr(
                    b, "event_category", _cat(getattr(b, "event_code", "B1"))
                ),
                "track_id": b.track_id,
                "frame_number": getattr(b, "frame_number", b.end_frame),
                "timestamp_seconds": getattr(b, "timestamp_seconds", b.end_time),
                "timestamp": getattr(b, "timestamp_seconds", b.end_time),
                "bbox": getattr(b, "bbox", None),
                "start_frame": b.start_frame,
                "end_frame": b.end_frame,
                "start_time": b.start_time,
                "end_time": b.end_time,
                "observation_count": b.observation_count,
                "config_version": b.config_version,
                "method_version": b.method_version,
                "explanation": b.explanation,
                "requires_review": b.requires_review,
                "supporting_observations": getattr(b, "supporting_observations", None),
                "missing_observations": getattr(b, "missing_observations", None),
                "seat_validation": getattr(b, "seat_validation", None),
                "experimental": getattr(b, "experimental", False),
                "track_generation": getattr(b, "track_generation", 1),
                "absence_seconds": getattr(b, "absence_seconds", None),
                "person_count": getattr(b, "person_count", 1),
                "person_bboxes": getattr(b, "person_bboxes", None),
                "two_frame_evidence": (
                    {
                        "trigger_frame_number": (
                            getattr(two_frame, "trigger_frame_number", None) if two_frame else None
                        ),
                        "trigger_timestamp": (
                            getattr(two_frame, "trigger_timestamp", None) if two_frame else None
                        ),
                        "last_detection_frame_number": (
                            getattr(two_frame, "last_detection_frame_number", None)
                            if two_frame
                            else None
                        ),
                        "last_detection_timestamp": (
                            getattr(two_frame, "last_detection_timestamp", None)
                            if two_frame
                            else None
                        ),
                        "last_detection_bbox": (
                            getattr(two_frame, "last_detection_bbox", None) if two_frame else None
                        ),
                        "absence_processed_frames": (
                            getattr(two_frame, "absence_processed_frames", None)
                            if two_frame
                            else None
                        ),
                        "absence_seconds": (
                            getattr(two_frame, "absence_seconds", None) if two_frame else None
                        ),
                        "absence_source_frames": (
                            getattr(two_frame, "absence_source_frames", None) if two_frame else None
                        ),
                        "bbox_format": (
                            getattr(two_frame, "bbox_format", "xyxy") if two_frame else "xyxy"
                        ),
                        "processed_frame_size": (
                            getattr(two_frame, "processed_frame_size", None) if two_frame else None
                        ),
                        "source_frame_size": (
                            getattr(two_frame, "source_frame_size", None) if two_frame else None
                        ),
                    }
                    if two_frame
                    else None
                ),
                "last_detection_frame_number": getattr(b, "last_detection_frame_number", None),
                "last_detection_timestamp": getattr(b, "last_detection_timestamp", None),
                "last_detection_bbox": getattr(b, "last_detection_bbox", None),
                "trigger_frame_number": getattr(b, "trigger_frame_number", None),
                "trigger_timestamp": getattr(b, "trigger_timestamp", None),
                "absence_processed_frames": getattr(b, "absence_processed_frames", None),
            }
        )
    return {"job_id": job_id, "total": len(data), "data": data}


@router.get("/jobs/{job_id}/evidence")
def get_evidence(job_id: str, service=Depends(get_service), auth=Depends(require_token)):
    job = service.job_repo.get(job_id)
    if job is None:
        raise HTTPException(status_code=404, detail="Job not found")
    records = (
        service.get_evidence_for_job(job_id) if hasattr(service, "get_evidence_for_job") else []
    )
    data = []
    for r in records:
        try:
            data.append(
                {
                    "evidence_id": r.evidence_id,
                    "event_id": r.event_id,
                    "job_id": r.job_id,
                    "frame_number": r.frame_number,
                    "timestamp_seconds": r.timestamp_seconds,
                    "track_id": r.track_id,
                    "event_code": r.event_code,
                    "event_label": r.event_label,
                    "bbox": r.bbox,
                    "bbox_format": getattr(r, "bbox_format", "xyxy"),
                    "original_frame_size": getattr(r, "original_frame_size", None),
                    "rendered_frame_size": getattr(r, "rendered_frame_size", None),
                    "last_valid_detection_frame": getattr(r, "last_valid_detection_frame", None),
                    "absence_frames": getattr(r, "absence_frames", None),
                    "trigger_frame_number": getattr(r, "trigger_frame_number", None),
                    "trigger_timestamp": getattr(r, "trigger_timestamp", None),
                    "last_detection_frame_number": getattr(r, "last_detection_frame_number", None),
                    "last_detection_timestamp": getattr(r, "last_detection_timestamp", None),
                    "last_detection_bbox": getattr(r, "last_detection_bbox", None),
                    "checksum_sha256": r.file_checksum,
                    "storage_path": r.storage_path,
                    "file_name": (
                        __import__("pathlib").Path(r.storage_path).name if r.storage_path else None
                    ),
                    "render_mode": (
                        "trigger" if r.frame_number == r.trigger_frame_number else "last_detected"
                    ),
                }
            )
        except Exception:
            continue
    return {"job_id": job_id, "total": len(data), "data": data}


@router.get("/jobs/{job_id}/metrics")
def get_metrics(job_id: str, service=Depends(get_service), auth=Depends(require_token)):
    job = service.job_repo.get(job_id)
    if job is None:
        raise HTTPException(status_code=404, detail="Job not found")
    return {"job_id": job_id, "metrics": job.metrics, "status": job.status.value}
