from pydantic import Field
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    app_name: str = "AI Classroom Cheating Detection - AI Service"
    app_version: str = "0.4.0"
    environment: str = Field(default="development", description="development|production")
    debug: bool = False
    log_level: str = "INFO"

    model_path: str = "yolo11n.pt"
    model_conf_threshold: float = 0.25
    model_iou_threshold: float = 0.45
    model_image_size: int = 640
    allowed_classes: list[int] = [0, 67]

    input_width: int = 640
    input_height: int = 360
    process_every_n_frames: int = 3
    # Live MJPEG preview only (never capture/inference): low|medium|high.
    live_preview_default_profile: str = "low"

    evidence_dir: str = "evidence"
    output_dir: str = "outputs"
    storage_dir: str = "storage"
    # Durable recorded-job store (SQLite, stdlib only): remote job ids,
    # correlation/dashboard ids and statuses survive an AI-service restart.
    # Set JOB_STORE_PATH="" to fall back to the in-memory repository
    # (development/tests only; state is then lost on restart).
    job_store_path: str = "storage/jobs.db"
    # "async" (default): POST /jobs/recorded persists the job, returns its
    # remote id immediately and processes it in a background task; Laravel
    # polls GET /jobs/{id} as it already does. "sync" restores the legacy
    # process-inside-the-request behaviour (rollback switch).
    job_processing_mode: str = "async"
    # On startup, re-enqueue persisted queued/pending jobs and reset jobs
    # interrupted mid-processing back to queued for reprocessing.
    job_recovery_on_startup: bool = True
    max_upload_mb: int = 500
    event_cooldown_frames: int = 30
    enable_evidence: bool = True

    phone_conf_threshold: float = 0.40
    phone_min_width: int = 30
    phone_min_height: int = 30
    phone_min_area: int = 1200
    phone_aspect_min: float = 0.35
    phone_aspect_max: float = 2.20

    tracking_max_distance: float = 90.0
    tracking_max_missing: int = 15

    orientation_left_threshold: float = -0.15
    orientation_right_threshold: float = 0.15
    orientation_backward_aspect: float = 1.8
    # Default is now hybrid-v1: MediaPipe Face Landmarker head pose when its
    # model file is provisioned (env MEDIAPIPE_FACE_MODEL_PATH or
    # models/face_landmarker.task), else Haar head ROI, else an explicitly
    # estimated (unvalidated) ROI with uncertain state. geometric-v1 measured
    # whole-person centroid drift, not head orientation.
    orientation_method_version: str = "hybrid-v1"
    mediapipe_face_model_path: str = ""

    behavior_window_size: int = 15
    behavior_min_supporting: int = 8
    behavior_max_missing: int = 4
    behavior_min_duration: int = 10
    behavior_cooldown_frames: int = 45
    behavior_leaving_absence: int = 45
    behavior_config_version: str = "v2.1-accuracy"

    multiple_persons_threshold: int = 2
    multiple_persons_iou_threshold: float = 0.3
    head_movement_switch_threshold: int = 4
    head_movement_window: int = 15
    tracking_lost_frames: int = 15
    tracking_lost_cooldown: int = 30
    multiple_persons_cooldown_frames: int = 90
    seat_occupancy_min_observations: int = 10
    seat_departure_min_outside_observations: int = 1
    b4_requires_seat_roi: bool = True
    buffer_max_gap_frames: int = 120
    orientation_backward_max_bbox_height: float = 140.0
    # Optional explicitly configured seat ROI in processed-frame coordinates.
    # Null by default: without an ROI, B4 (Possible Seat Departure) is never
    # emitted and tracking loss stays diagnostic S3 only.
    seat_region_x_min: float | None = None
    seat_region_y_min: float | None = None
    seat_region_x_max: float | None = None
    seat_region_y_max: float | None = None

    # Real-time equivalents of the frame thresholds, derived at a 30 fps
    # source reference (45 source frames = 1.5s). Production wiring passes
    # these to the temporal rules so durations are FPS/skip invariant.
    behavior_cooldown_seconds: float = 1.5
    leaving_absence_seconds: float = 1.5
    tracking_lost_seconds: float = 0.5
    tracking_lost_cooldown_seconds: float = 1.0
    buffer_max_gap_seconds: float = 4.0
    multiple_persons_cooldown_seconds: float = 3.0
    event_cooldown_seconds: float = 1.0
    # Reliable supporting observations for B1/B2/B3 must span at least this
    # real-time duration (timestamps, not frame counts).
    behavior_min_support_duration_seconds: float = 0.8

    def seat_region(self) -> dict | None:
        vals = (
            self.seat_region_x_min,
            self.seat_region_y_min,
            self.seat_region_x_max,
            self.seat_region_y_max,
        )
        if any(v is None for v in vals):
            return None
        return {
            "x_min": float(vals[0]),
            "y_min": float(vals[1]),
            "x_max": float(vals[2]),
            "y_max": float(vals[3]),
        }

    allowed_video_mimes: list[str] = [
        "video/mp4",
        "video/avi",
        "video/quicktime",
        "video/x-msvideo",
        "video/x-matroska",
    ]
    allowed_video_exts: list[str] = [".mp4", ".avi", ".mov", ".mkv"]

    ai_service_token: str = Field(
        default="dev-token-change-me",
        description="Service token, must be overridden in .env",
    )

    model_config = SettingsConfigDict(
        env_file=".env",
        env_file_encoding="utf-8",
        extra="ignore",
    )

    def is_development(self) -> bool:
        return self.environment == "development"


settings = Settings()
