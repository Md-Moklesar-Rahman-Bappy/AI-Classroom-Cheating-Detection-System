import hashlib
import threading
import time
import uuid
from pathlib import Path

import cv2
import psutil

from ..behaviors.config import BehaviorConfig
from ..behaviors.engine import TemporalEventEngine
from ..core.logging import get_logger
from ..detection.base import ObjectDetector
from ..events.dedup import EventDeduplicator
from ..events.repository import EventRepository
from ..events.rules import (
    MobilePhoneEventRule,
    MultiplePersonsRule,
    create_d3_events,
    create_events_for_detections,
)
from ..evidence.manager import EvidenceManager
from ..inputs.recorded import RecordedVideoInput
from ..inputs.scheduler import FrameScheduler
from ..orientation.factory import build_orientation_estimator
from ..rendering.renderer import BoundingBoxRenderer
from ..tracking.centroid_tracker import SimpleCentroidTracker
from .models import AnalysisJob, JobStatus
from .repository import JobRepository

logger = get_logger(__name__)

ALLOWED_MIME = {"video/mp4", "video/avi", "video/quicktime", "video/x-msvideo", "video/x-matroska"}
ALLOWED_EXTS = {".mp4", ".avi", ".mov", ".mkv"}


def _safe_filename(original: str) -> str:
    suffix = Path(original).suffix.lower()
    if suffix not in ALLOWED_EXTS:
        suffix = ".mp4"
    return f"{uuid.uuid4().hex}{suffix}"


def _dict_iou(a: dict, b: dict) -> float:
    try:
        x1 = max(float(a["x_min"]), float(b["x_min"]))
        y1 = max(float(a["y_min"]), float(b["y_min"]))
        x2 = min(float(a["x_max"]), float(b["x_max"]))
        y2 = min(float(a["y_max"]), float(b["y_max"]))
        if x2 <= x1 or y2 <= y1:
            return 0.0
        inter = (x2 - x1) * (y2 - y1)
        area_a = (float(a["x_max"]) - float(a["x_min"])) * (float(a["y_max"]) - float(a["y_min"]))
        area_b = (float(b["x_max"]) - float(b["x_min"])) * (float(b["y_max"]) - float(b["y_min"]))
        union = area_a + area_b - inter
        return inter / union if union > 0 else 0.0
    except Exception:
        return 0.0


def _checksum_file(path: Path) -> str:
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(8192), b""):
            h.update(chunk)
    return h.hexdigest()


def recover_interrupted_jobs(repo: JobRepository, process_job) -> list[str]:
    """Restart recovery for persisted jobs (see durable-store design doc).

    Terminal jobs are left untouched. Jobs still ``queued``/``pending`` are
    re-enqueued. Jobs found ``processing``/``cancelling`` were interrupted by
    the previous process dying: they are reset to ``queued`` (counters
    cleared; the state machine has no processing->queued edge, so this
    recovery reset is applied directly and recorded via ``update``) and
    reprocessed from the start — processing is deterministic over the
    stored input file, and Laravel-side sync is idempotent by remote event
    id. Jobs whose input file no longer exists are marked ``failed`` with
    an explicit reason instead of being silently dropped.

    ``process_job`` runs each recovered job on its own daemon thread; the
    service's processing lock serializes actual detector work.
    """
    recovered: list[str] = []
    for job in list(repo.list_all()):
        if job.status in (JobStatus.completed, JobStatus.failed, JobStatus.cancelled):
            continue
        if not job.input_path or not Path(job.input_path).exists():
            try:
                job.transition(JobStatus.failed)
            except Exception:
                job.status = JobStatus.failed
                job.finished_at = time.time()
            job.failure_reason = (
                "Input video missing when the AI service restarted; "
                "job cannot be recovered. Re-submit the analysis."
            )
            repo.update(job)
            logger.error(f"recovery: job {job.job_id} input missing, marked failed")
            continue
        if job.status in (JobStatus.processing, JobStatus.cancelling):
            job.status = JobStatus.queued
            job.started_at = None
            job.finished_at = None
            job.frames_processed = 0
            job.frames_skipped = 0
            job.detection_invocations = 0
            job.event_count = 0
            job.progress_percent = 0.0
            job.failure_reason = None
            job.cancel_requested = False
        repo.update(job)
        thread = threading.Thread(
            target=process_job, args=(job.job_id,), daemon=True, name=f"recover-{job.job_id}"
        )
        thread.start()
        recovered.append(job.job_id)
        logger.info(f"recovery: re-enqueued job {job.job_id} (status was {job.status.value})")
    return recovered


class RecordedAnalysisService:
    def __init__(
        self,
        job_repo: JobRepository,
        event_repo: EventRepository,
        evidence_manager: EvidenceManager,
        detector: ObjectDetector,
        storage_dir: str | Path,
        output_dir: str | Path,
        max_upload_mb: int = 500,
        event_cooldown_frames: int = 30,
        event_cooldown_seconds: float | None = None,
        behavior_config: BehaviorConfig | None = None,
        tracking_max_distance: float = 80.0,
        tracking_max_missing: int = 10,
        orientation_left_threshold: float = -0.15,
        orientation_right_threshold: float = 0.15,
        orientation_backward_aspect: float = 1.8,
        orientation_backward_max_bbox_height: float = 140.0,
        orientation_method_version: str = "hybrid-v1",
        mediapipe_face_model_path: str | None = None,
        multiple_persons_threshold: int = 2,
        multiple_persons_iou_threshold: float = 0.3,
        head_movement_switch_threshold: int = 4,
        head_movement_window: int = 15,
        tracking_lost_frames: int = 10,
    ):
        self.job_repo = job_repo
        self.multiple_persons_threshold = multiple_persons_threshold
        self.multiple_persons_iou_threshold = multiple_persons_iou_threshold
        self.head_movement_switch_threshold = head_movement_switch_threshold
        self.head_movement_window = head_movement_window
        self.tracking_lost_frames = tracking_lost_frames
        self.event_repo = event_repo
        self.evidence_manager = evidence_manager
        self.detector = detector
        self.storage_dir = Path(storage_dir)
        self.output_dir = Path(output_dir)
        self.storage_dir.mkdir(parents=True, exist_ok=True)
        self.output_dir.mkdir(parents=True, exist_ok=True)
        self.max_upload_mb = max_upload_mb
        self.event_cooldown_frames = event_cooldown_frames
        self.event_cooldown_seconds = event_cooldown_seconds
        self.behavior_config = behavior_config or BehaviorConfig()
        self.tracking_max_distance = tracking_max_distance
        self.tracking_max_missing = tracking_max_missing
        self.orientation_left_threshold = orientation_left_threshold
        self.orientation_right_threshold = orientation_right_threshold
        self.orientation_backward_aspect = orientation_backward_aspect
        self.orientation_backward_max_bbox_height = orientation_backward_max_bbox_height
        self.orientation_method_version = orientation_method_version
        self.mediapipe_face_model_path = mediapipe_face_model_path
        self.behavior_events: dict[str, list] = {}
        self.evidence_records: dict[str, list] = {}
        self.deduplicator = EventDeduplicator(
            cooldown_frames=self.behavior_config.cooldown_frames or 45,
            default_cooldown_seconds=5.0,
        )
        self.suppressed_duplicates: dict[str, int] = {}
        # Serialize recorded processing: the single loaded detector is not
        # used concurrently, and background submissions queue on this lock
        # instead of competing (or being lost) when several arrive at once.
        self._processing_lock = threading.Lock()

    def process_job_safely(self, job_id: str) -> None:
        """Background-safe wrapper: process one job, never raise.

        ``process()`` already marks the job failed and logs before
        re-raising; background entry points (and startup recovery) use this
        wrapper so a failure cannot kill a worker thread silently without
        the job record reflecting it.
        """
        with self._processing_lock:
            try:
                self.process(job_id)
            except Exception as e:
                logger.error(f"background processing for job {job_id} ended with error: {e}")

    def _validate_upload(self, temp_path: Path, original_filename: str) -> None:
        ext = Path(original_filename).suffix.lower()
        if ext and ext not in ALLOWED_EXTS:
            raise ValueError(f"Unsupported file type: {ext}")
        size_mb = temp_path.stat().st_size / (1024 * 1024)
        if size_mb > self.max_upload_mb:
            raise ValueError(f"File too large: {size_mb:.1f}MB > {self.max_upload_mb}MB")
        if temp_path.stat().st_size == 0:
            raise ValueError("Empty file")
        cap = cv2.VideoCapture(str(temp_path))
        try:
            if not cap.isOpened():
                raise ValueError("Unreadable video content")
            w = int(cap.get(cv2.CAP_PROP_FRAME_WIDTH))
            h = int(cap.get(cv2.CAP_PROP_FRAME_HEIGHT))
            if w == 0 or h == 0:
                raise ValueError("Invalid video dimensions")
            ok, frame = cap.read()
            if not ok or frame is None:
                raise ValueError("No readable frames")
        finally:
            cap.release()

    def create_job(self, temp_path: str | Path, original_filename: str) -> AnalysisJob:
        temp_path = Path(temp_path)
        if ".." in original_filename or "/" in original_filename or "\\" in original_filename:
            raise ValueError("Invalid filename")
        self._validate_upload(temp_path, original_filename)
        safe_name = _safe_filename(original_filename)
        stored_path = self.storage_dir / safe_name
        stored_path.write_bytes(temp_path.read_bytes())
        job = AnalysisJob(
            input_path=str(stored_path),
            original_filename=Path(original_filename).name,
            status=JobStatus.pending,
        )
        job.transition(JobStatus.queued)
        self.job_repo.create(job)
        logger.info(f"Created job {job.job_id} for {original_filename}")
        return job

    def create_job_from_existing(self, existing_path: str | Path) -> AnalysisJob:
        p = Path(existing_path)
        if not p.exists():
            raise FileNotFoundError(f"Video not found: {p}")
        if ".." in str(p):
            raise ValueError("Path traversal detected")
        self._validate_upload(p, p.name)
        job = AnalysisJob(
            input_path=str(p.resolve()),
            original_filename=p.name,
            status=JobStatus.pending,
        )
        job.transition(JobStatus.queued)
        self.job_repo.create(job)
        return job

    def cancel(self, job_id: str) -> AnalysisJob:
        job = self.job_repo.get(job_id)
        if job is None:
            raise KeyError(f"Job not found: {job_id}")
        job.request_cancel()
        self.job_repo.update(job)
        return job

    def retry(self, job_id: str) -> AnalysisJob:
        job = self.job_repo.get(job_id)
        if job is None:
            raise KeyError(f"Job not found: {job_id}")
        if job.status not in (JobStatus.failed, JobStatus.cancelled):
            raise ValueError(f"Cannot retry job in status {job.status}")
        new_job = AnalysisJob(
            input_path=job.input_path,
            original_filename=job.original_filename,
            status=JobStatus.pending,
            correlation_id=getattr(job, "correlation_id", None),
            dashboard_job_id=getattr(job, "dashboard_job_id", None),
        )
        new_job.transition(JobStatus.queued)
        self.job_repo.create(new_job)
        return new_job

    def get_behavior_events(self, job_id: str) -> list:
        return self.behavior_events.get(job_id, [])

    def get_evidence_records(self, job_id: str) -> list:
        return self.evidence_records.get(job_id, [])

    def get_evidence_for_job(self, job_id: str) -> list:
        recs = self.evidence_records.get(job_id)
        if recs is not None:
            return recs
        try:
            return self.evidence_manager.list_records_for_job(job_id)
        except Exception:
            return []

    def process(
        self,
        job_id: str,
        process_every_n_frames: int = 3,
        target_width: int = 640,
        target_height: int = 360,
        evidence_enabled: bool = True,
    ) -> AnalysisJob:
        job = self.job_repo.get(job_id)
        if job is None:
            raise KeyError(f"Job not found: {job_id}")
        if job.status not in (JobStatus.queued, JobStatus.pending):
            raise ValueError(f"Job not ready for processing: {job.status}")
        job.transition(JobStatus.processing)
        self.job_repo.update(job)

        src = RecordedVideoInput(job.input_path)
        sched = FrameScheduler(process_every_n_frames, target_width, target_height)
        renderer = BoundingBoxRenderer()
        from ..config.settings import settings as svc_settings

        rule = MobilePhoneEventRule(
            cooldown_frames=self.event_cooldown_frames,
            conf_threshold=svc_settings.phone_conf_threshold,
            min_width=svc_settings.phone_min_width,
            min_height=svc_settings.phone_min_height,
            min_area=svc_settings.phone_min_area,
            aspect_min=svc_settings.phone_aspect_min,
            aspect_max=svc_settings.phone_aspect_max,
            cooldown_seconds=self.event_cooldown_seconds,
        )
        _d3_frames = getattr(self.behavior_config, "multiple_persons_cooldown_frames", 90)
        _d3_seconds = getattr(self.behavior_config, "multiple_persons_cooldown_seconds", None)
        d3_rule = MultiplePersonsRule(
            threshold=self.multiple_persons_threshold,
            iou_threshold=self.multiple_persons_iou_threshold,
            cooldown_frames=_d3_frames,
            cooldown_seconds=_d3_seconds,
        )
        tracker = SimpleCentroidTracker(
            max_distance=self.tracking_max_distance, max_missing=self.tracking_max_missing
        )
        orientation_estimator = build_orientation_estimator(
            method_version=self.orientation_method_version,
            face_model_path=self.mediapipe_face_model_path,
            left_threshold=self.orientation_left_threshold,
            right_threshold=self.orientation_right_threshold,
            backward_aspect=self.orientation_backward_aspect,
            backward_max_bbox_height=self.orientation_backward_max_bbox_height,
        )
        temporal_engine = TemporalEventEngine(self.behavior_config)
        writer = None
        t_start = time.time()
        peak_mem = 0
        error_count = 0
        total_frames = -1
        processed = 0
        skipped = 0
        invocations = 0
        latencies: list[float] = []
        evidence_records: list = []
        behavior_events_for_job: list = []
        track_count = 0
        orient_total = 0
        orient_detected_face = 0
        orient_detected_haar = 0
        orient_estimated = 0
        orient_reliable = 0
        orient_insufficient = 0

        try:
            if not self.detector.is_loaded():
                raise RuntimeError("Model not loaded")

            src.open()
            meta = src.metadata()
            job.source_fps = meta.fps
            job.frames_total = meta.frame_count
            total_frames = meta.frame_count

            output_filename = f"{Path(job.input_path).stem}_annotated.mp4"
            output_path = self.output_dir / output_filename
            if output_path.resolve() == Path(job.input_path).resolve():
                output_path = self.output_dir / f"{uuid.uuid4().hex}_annotated.mp4"
            fourcc = cv2.VideoWriter_fourcc(*"mp4v")
            writer = cv2.VideoWriter(
                str(output_path), fourcc, meta.fps or 10, (target_width, target_height)
            )
            if not writer.isOpened():
                raise RuntimeError("Cannot open output writer")

            all_track_ids: set[int] = set()
            frame_buffer: dict[int, any] = {}
            frame_buffer_limit = 60
            person_counts: list[int] = []
            d3_event_count = 0
            last_detector_failure_frame = -(10**9)
            prev_gray_small = None
            camera_moved = False
            for packet in src.frames():
                if job.cancel_requested:
                    job.transition(JobStatus.cancelling)
                    self.job_repo.update(job)
                    job.transition(JobStatus.cancelled)
                    self.job_repo.update(job)
                    break

                is_scheduled = sched.should_process(packet.frame_index)
                if not is_scheduled:
                    skipped += 1
                    continue

                frame_proc = sched.preprocess(packet.frame)
                try:
                    if len(frame_buffer) >= frame_buffer_limit:
                        oldest = min(frame_buffer.keys())
                        del frame_buffer[oldest]
                    frame_buffer[packet.frame_index] = frame_proc.copy()
                except Exception:
                    pass
                t0 = time.time()
                try:
                    dets = self.detector.detect(frame_proc)
                except Exception as e:
                    error_count += 1
                    last_detector_failure_frame = packet.frame_index
                    logger.error(f"detection failed frame {packet.frame_index}: {e}")
                    continue
                try:
                    gray_small = cv2.resize(cv2.cvtColor(frame_proc, cv2.COLOR_BGR2GRAY), (160, 90))
                    if prev_gray_small is not None:
                        camera_moved = bool(
                            cv2.mean(cv2.absdiff(gray_small, prev_gray_small))[0] > 25.0
                        )
                    prev_gray_small = gray_small
                except Exception:
                    camera_moved = False
                latency = (time.time() - t0) * 1000
                latencies.append(latency)
                invocations += 1
                processed += 1

                job.frames_processed = processed
                job.frames_skipped = skipped
                job.detection_invocations = invocations
                if total_frames > 0:
                    job.progress_percent = min(100.0, (packet.frame_index + 1) / total_frames * 100)
                else:
                    job.progress_percent = 0

                tracker._current_frame = packet.frame_index
                all_tracks = tracker.update(dets)
                tracks = tracker.get_active_tracks()
                for tr in all_tracks:
                    all_track_ids.add(tr.track_id)
                track_count = len(all_track_ids)
                person_counts.append(len([d for d in dets if d.class_id == 0]))
                for deleted_tid in tracker.drain_deleted_track_ids():
                    orientation_estimator.forget_track(deleted_tid)
                    temporal_engine.reset_orientation_track(deleted_tid)
                temporal_engine.cleanup_expired(packet.frame_index)

                observations = []
                track_bbox_map: dict[int, dict] = {}
                if hasattr(orientation_estimator, "estimate_for_tracks"):
                    # Exclusive one-face-per-track association per frame.
                    observations = orientation_estimator.estimate_for_tracks(
                        frame_proc, tracks, packet.timestamp_seconds
                    )
                else:
                    if hasattr(orientation_estimator, "set_frame"):
                        orientation_estimator.set_frame(frame_proc)
                    for tr in tracks:
                        observations.append(
                            orientation_estimator.estimate(tr, packet.timestamp_seconds)
                        )
                _track_by_id = {tr.track_id: tr for tr in tracks}
                for obs in observations:
                    orient_total += 1
                    src = getattr(obs, "head_roi_source", None)
                    if src == "detected_face":
                        orient_detected_face += 1
                    elif src == "detected_haar":
                        orient_detected_haar += 1
                    elif src == "estimated_geometric":
                        orient_estimated += 1
                    if obs.measurement_quality in (
                        "medium",
                        "high",
                    ) and obs.orientation_state not in (
                        "uncertain",
                        "unavailable",
                    ):
                        orient_reliable += 1
                    else:
                        orient_insufficient += 1
                    tr = _track_by_id.get(obs.track_id)
                    if tr is None:
                        continue
                    try:
                        tb = tr.bbox.bbox
                        bbox_dict = {
                            "x_min": float(tb.x_min),
                            "y_min": float(tb.y_min),
                            "x_max": float(tb.x_max),
                            "y_max": float(tb.y_max),
                        }
                        if isinstance(obs.supporting_geometry, dict):
                            obs.supporting_geometry["bbox"] = bbox_dict
                            obs.supporting_geometry["frame_number"] = packet.frame_index
                            obs.supporting_geometry["track_generation"] = int(
                                getattr(tr, "generation", 1) or 1
                            )
                        track_bbox_map[tr.track_id] = bbox_dict
                    except Exception:
                        pass

                current_tids = {tr.track_id for tr in tracks}
                for obs in observations:
                    bbox_for_track = track_bbox_map.get(obs.track_id)
                    temporal_engine.mark_seen(
                        obs.track_id,
                        packet.frame_index,
                        bbox=bbox_for_track,
                        timestamp=packet.timestamp_seconds,
                        generation=(
                            int((obs.supporting_geometry or {}).get("track_generation", 1) or 1)
                            if isinstance(obs.supporting_geometry, dict)
                            else 1
                        ),
                    )
                    evs = temporal_engine.process_observation(obs, packet.frame_index, job.job_id)
                    for ev in evs:
                        if ev.bbox is None and bbox_for_track is not None:
                            ev.bbox = dict(bbox_for_track)
                            ev.frame_number = packet.frame_index
                            ev.timestamp_seconds = packet.timestamp_seconds
                        src = str(job.id) if hasattr(job, "id") else job.job_id
                        if self.deduplicator.should_suppress(
                            job.job_id,
                            src,
                            ev.track_id,
                            ev.event_code,
                            packet.frame_index,
                            packet.timestamp_seconds,
                        ):
                            self.suppressed_duplicates[ev.event_code] = (
                                self.suppressed_duplicates.get(ev.event_code, 0) + 1
                            )
                            continue
                        self.deduplicator.record(
                            job.job_id,
                            src,
                            ev.track_id,
                            ev.event_code,
                            packet.frame_index,
                            packet.timestamp_seconds,
                        )
                        behavior_events_for_job.append(ev)
                        job.event_count += 1
                        if evidence_enabled:
                            ev_code = getattr(ev, "event_code", None)
                            if (
                                ev_code in ("S3", "B4")
                                and hasattr(ev, "two_frame_evidence")
                                and ev.two_frame_evidence is not None
                            ):
                                last_fn = getattr(
                                    ev.two_frame_evidence, "last_detection_frame_number", None
                                )
                                last_frame_cached = (
                                    frame_buffer.get(last_fn) if last_fn is not None else None
                                )
                                rec_trigger, rec_last = (
                                    self.evidence_manager.save_two_frame_evidence(
                                        frame_proc,
                                        last_frame_cached,
                                        job.job_id,
                                        ev,
                                        tracks=tracks,
                                        detections=dets,
                                    )
                                )
                                if rec_trigger:
                                    evidence_records.append(rec_trigger)
                                if rec_last:
                                    evidence_records.append(rec_last)
                            else:
                                rec = self.evidence_manager.save_snapshot(
                                    frame_proc,
                                    job.job_id,
                                    ev.event_id,
                                    packet.frame_index,
                                    packet.timestamp_seconds,
                                    event_obj=ev,
                                    tracks=tracks,
                                    detections=dets,
                                )
                                if rec:
                                    evidence_records.append(rec)

                missing_tids = []
                for tid in list(temporal_engine.leaving_rule.last_seen.keys()):
                    if tid not in current_tids:
                        missing_tids.append(tid)
                if missing_tids:
                    occluded_ids = set()
                    for tid in missing_tids:
                        last_bbox = temporal_engine.leaving_rule.last_known_bbox.get(tid)
                        if not last_bbox:
                            continue
                        for other_tid, other_bbox in track_bbox_map.items():
                            if other_tid != tid and _dict_iou(last_bbox, other_bbox) > 0.25:
                                occluded_ids.add(tid)
                                break
                    leaving_evs = temporal_engine.mark_missing_tracks(
                        missing_tids,
                        packet.frame_index,
                        job.job_id,
                        timestamp=packet.timestamp_seconds,
                        occluded_ids=occluded_ids,
                        camera_moved=camera_moved,
                        detector_failure=(
                            packet.frame_index - last_detector_failure_frame
                            <= process_every_n_frames * 2
                        ),
                    )
                    for ev in leaving_evs:
                        src = str(job.id) if hasattr(job, "id") else job.job_id
                        code = getattr(ev, "event_code", "S3")
                        if self.deduplicator.should_suppress(
                            job.job_id,
                            src,
                            ev.track_id,
                            code,
                            packet.frame_index,
                            packet.timestamp_seconds,
                        ):
                            self.suppressed_duplicates[code] = (
                                self.suppressed_duplicates.get(code, 0) + 1
                            )
                            continue
                        self.deduplicator.record(
                            job.job_id,
                            src,
                            ev.track_id,
                            code,
                            packet.frame_index,
                            packet.timestamp_seconds,
                        )
                        behavior_events_for_job.append(ev)
                        job.event_count += 1
                        if evidence_enabled:
                            ev_code = getattr(ev, "event_code", None)
                            if (
                                ev_code in ("S3", "B4")
                                and hasattr(ev, "two_frame_evidence")
                                and ev.two_frame_evidence is not None
                            ):
                                last_fn = getattr(
                                    ev.two_frame_evidence, "last_detection_frame_number", None
                                )
                                last_frame_cached = (
                                    frame_buffer.get(last_fn) if last_fn is not None else None
                                )
                                rec_trigger, rec_last = (
                                    self.evidence_manager.save_two_frame_evidence(
                                        frame_proc,
                                        last_frame_cached,
                                        job.job_id,
                                        ev,
                                        tracks=tracks,
                                        detections=dets,
                                    )
                                )
                                if rec_trigger:
                                    evidence_records.append(rec_trigger)
                                if rec_last:
                                    evidence_records.append(rec_last)
                            else:
                                rec = self.evidence_manager.save_snapshot(
                                    frame_proc,
                                    job.job_id,
                                    ev.event_id,
                                    packet.frame_index,
                                    packet.timestamp_seconds,
                                    event_obj=ev,
                                    tracks=tracks,
                                    detections=dets,
                                )
                                if rec:
                                    evidence_records.append(rec)

                phones = rule.should_emit(packet.frame_index, dets, packet.timestamp_seconds)
                if phones:
                    events = create_events_for_detections(
                        job.job_id,
                        packet.frame_index,
                        packet.timestamp_seconds,
                        phones,
                        tracks=tracks,
                    )
                    for ev in events:
                        self.event_repo.add(ev)
                        job.event_count += 1
                        if evidence_enabled:
                            rec = self.evidence_manager.save_snapshot(
                                frame_proc,
                                job.job_id,
                                ev.event_id,
                                packet.frame_index,
                                packet.timestamp_seconds,
                                event_obj=ev,
                                tracks=tracks,
                                detections=dets,
                            )
                            if rec:
                                evidence_records.append(rec)
                            else:
                                error_count += 1
                    rule.record_emission(packet.frame_index, packet.timestamp_seconds)

                if d3_rule.should_emit(packet.frame_index, dets, tracks, packet.timestamp_seconds):
                    d3_events = create_d3_events(
                        job.job_id,
                        packet.frame_index,
                        packet.timestamp_seconds,
                        dets,
                        tracks=tracks,
                        seat_region=self.behavior_config.seat_region,
                    )
                    for ev in d3_events:
                        self.event_repo.add(ev)
                        d3_event_count += 1
                        job.event_count += 1
                        if evidence_enabled:
                            rec = self.evidence_manager.save_snapshot(
                                frame_proc,
                                job.job_id,
                                ev.event_id,
                                packet.frame_index,
                                packet.timestamp_seconds,
                                event_obj=ev,
                                tracks=tracks,
                                detections=dets,
                            )
                            if rec:
                                evidence_records.append(rec)
                    if d3_events:
                        d3_rule.record_emission(packet.frame_index, packet.timestamp_seconds)

                behavior_for_frame = [
                    ev for ev in behavior_events_for_job if ev.end_frame == packet.frame_index
                ]
                annotated = renderer.render(
                    frame_proc,
                    dets,
                    tracks,
                    observations,
                    behavior_for_frame,
                    track_statuses=temporal_engine.get_track_statuses(current_tids),
                )
                writer.write(annotated)

                try:
                    peak_mem = max(peak_mem, psutil.Process().memory_info().rss // 1024 // 1024)
                except Exception:
                    pass

                if processed % 10 == 0:
                    self.job_repo.update(job)

            self.behavior_events[job_id] = behavior_events_for_job
            self.evidence_records[job_id] = evidence_records
            self.deduplicator.cleanup_job(job_id)

            if job.status not in (JobStatus.cancelled, JobStatus.cancelling):
                job.output_path = str(output_path) if writer else None
                job.output_metadata = {
                    "path": str(output_path) if writer else None,
                    "width": target_width,
                    "height": target_height,
                    "fps": meta.fps,
                    "processed_frames": processed,
                    "checksum": _checksum_file(output_path) if output_path.exists() else None,
                    "config_version": self.behavior_config.config_version,
                    "method_version": self.orientation_method_version,
                    "behavior_config": {
                        "window_size": self.behavior_config.window_size,
                        "min_supporting": self.behavior_config.min_supporting,
                        "max_missing": self.behavior_config.max_missing,
                        "min_duration_frames": self.behavior_config.min_duration_frames,
                        "cooldown_frames": self.behavior_config.cooldown_frames,
                        "leaving_absence_frames": self.behavior_config.leaving_absence_frames,
                        "multiple_persons_threshold": self.behavior_config.multiple_persons_threshold,
                        "head_movement_switch_threshold": self.behavior_config.head_movement_switch_threshold,
                        "head_movement_window": self.behavior_config.head_movement_window,
                        "tracking_lost_frames": self.behavior_config.tracking_lost_frames,
                        "seat_region": self.behavior_config.seat_region,
                        "seat_occupancy_min_observations": self.behavior_config.seat_occupancy_min_observations,
                        "seat_departure_min_outside_observations": self.behavior_config.seat_departure_min_outside_observations,
                        "b4_requires_seat_roi": self.behavior_config.b4_requires_seat_roi,
                        "buffer_max_gap_frames": self.behavior_config.buffer_max_gap_frames,
                        "multiple_persons_cooldown_frames": self.behavior_config.multiple_persons_cooldown_frames,
                        "min_support_duration_seconds": getattr(
                            self.behavior_config, "min_support_duration_seconds", None
                        ),
                    },
                }
                duration = max(0.001, time.time() - t_start)
                job.metrics = {
                    "source_frame_count": total_frames,
                    "processed_frame_count": processed,
                    "skipped_frame_count": skipped,
                    "detection_invocation_count": invocations,
                    "source_fps": meta.fps,
                    "processing_duration_seconds": duration,
                    "effective_processing_fps": processed / duration,
                    "avg_detection_latency_ms": sum(latencies) / len(latencies) if latencies else 0,
                    "peak_memory_mb": peak_mem,
                    "error_count": error_count,
                    "event_count": job.event_count,
                    "track_count": track_count,
                    "behavior_event_count": len(behavior_events_for_job),
                    "orientation_method": self.orientation_method_version,
                    "config_version": self.behavior_config.config_version,
                    "suppressed_duplicate_count": sum(self.suppressed_duplicates.values()),
                    "suppressed_by_type": dict(self.suppressed_duplicates),
                    "d3_episode_count": d3_event_count,
                    "person_count_max": max(person_counts) if person_counts else 0,
                    "person_count_mean": (
                        sum(person_counts) / len(person_counts) if person_counts else 0
                    ),
                    "person_count_samples": len(person_counts),
                    "track_switch_count": len(getattr(tracker, "reassociations", {})),
                    "deleted_track_count": len(getattr(tracker, "history", {})),
                    "head_roi_observation_count": orient_total,
                    "head_roi_detected_face_count": orient_detected_face,
                    "head_roi_detected_haar_count": orient_detected_haar,
                    "head_roi_estimated_count": orient_estimated,
                    "head_roi_detection_rate": (
                        (orient_detected_face + orient_detected_haar) / orient_total
                        if orient_total
                        else 0.0
                    ),
                    "valid_orientation_observation_count": orient_reliable,
                    "valid_orientation_rate": (
                        orient_reliable / orient_total if orient_total else 0.0
                    ),
                    "insufficient_evidence_observation_count": orient_insufficient,
                    "b1_count": sum(
                        1 for e in behavior_events_for_job if getattr(e, "event_code", "") == "B1"
                    ),
                    "b2_count": sum(
                        1 for e in behavior_events_for_job if getattr(e, "event_code", "") == "B2"
                    ),
                    "b3_count": sum(
                        1 for e in behavior_events_for_job if getattr(e, "event_code", "") == "B3"
                    ),
                    "mediapipe_model_available": bool(
                        getattr(orientation_estimator, "mediapipe_available", False)
                        or getattr(orientation_estimator, "available", False)
                    ),
                }
                job.progress_percent = 100.0
                job.transition(JobStatus.completed)
                self.job_repo.update(job)

        except Exception as e:
            job.failure_reason = str(e)
            job.error_count = error_count + 1
            try:
                job.transition(JobStatus.failed)
            except ValueError:
                job.status = JobStatus.failed
                job.finished_at = time.time()
            self.job_repo.update(job)
            logger.error(f"job {job_id} failed: {e}")
            if writer is not None:
                try:
                    writer.release()
                except Exception:
                    pass
                try:
                    if output_path and output_path.exists():
                        pass
                except Exception:
                    pass
            raise
        finally:
            try:
                src.close()
            except Exception:
                pass
            if writer is not None:
                try:
                    writer.release()
                except Exception:
                    pass

        return job
