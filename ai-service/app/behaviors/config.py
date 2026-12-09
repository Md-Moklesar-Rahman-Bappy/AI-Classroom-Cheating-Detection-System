from dataclasses import dataclass


@dataclass
class BehaviorConfig:
    window_size: int = 15
    min_supporting: int = 8
    max_missing: int = 4
    min_duration_frames: int = 10
    cooldown_frames: int = 45
    leaving_absence_frames: int = 45
    seat_region: dict | None = None
    config_version: str = "v2.1-accuracy"
    multiple_persons_threshold: int = 2
    multiple_persons_iou_threshold: float = 0.3
    head_movement_switch_threshold: int = 4
    head_movement_window: int = 15
    tracking_lost_frames: int = 15
    tracking_lost_cooldown: int = 30
    seat_occupancy_min_observations: int = 10
    seat_departure_min_outside_observations: int = 1
    b4_requires_seat_roi: bool = True
    buffer_max_gap_frames: int = 120
    multiple_persons_cooldown_frames: int = 90
    # Optional real-time (seconds) equivalents of the frame thresholds above.
    # When set by production wiring (settings -> main.py) and the caller
    # supplies timestamps, time-based comparisons are used so equivalent
    # durations behave identically at any source FPS and any
    # process_every_n_frames. When None (direct/config-default use in unit
    # tests and legacy callers), the frame thresholds apply unchanged.
    cooldown_seconds: float | None = None
    leaving_absence_seconds: float | None = None
    tracking_lost_seconds: float | None = None
    tracking_lost_cooldown_seconds: float | None = None
    buffer_max_gap_seconds: float | None = None
    multiple_persons_cooldown_seconds: float | None = None
    # Minimum real-time span covered by *reliable supporting* observations
    # before B1/B2/B3 may fire. Prevents a burst of same-timestamp/rapid
    # frames (e.g. live mode without frame skipping) from satisfying the
    # frame-count duration instantly. None disables the check (unit tests,
    # legacy callers); production wiring sets it from settings.
    min_support_duration_seconds: float | None = None
