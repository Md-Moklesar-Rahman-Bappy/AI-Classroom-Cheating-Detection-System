from dataclasses import dataclass
from typing import Literal

OrientationState = Literal[
    "forward", "left", "right", "down", "backward", "uncertain", "unavailable"
]


@dataclass
class OrientationObservation:
    track_id: int
    timestamp: float
    orientation_state: OrientationState
    measurement_quality: str
    supporting_geometry: dict
    visible_landmark_count: int | None
    insufficient_reason: str | None
    method_version: str
    # Head-orientation hotfix: observable head region + pose angles when a
    # real detection supports them. ``head_bbox`` with
    # ``head_roi_source="estimated_geometric"`` is an unvalidated estimate,
    # never a detected head. Angles are head pose, not eye gaze.
    head_bbox: dict | None = None
    head_roi_source: str | None = None
    head_roi_validated: bool = False
    yaw_deg: float | None = None
    pitch_deg: float | None = None
    roll_deg: float | None = None
