import cv2
import numpy as np

from ..behaviors.models import BehaviorEvent
from ..orientation.models import OrientationObservation
from ..schemas.models import DetectionResult
from .boxes import (
    ACCUMULATING_COLOR,
    INCIDENT_COLOR,
    PERSON_COLOR,
    PHONE_COLOR,
    TRACKING_LOST_COLOR,
    UNCERTAIN_COLOR,
    adaptive_style,
    draw_dashed_rectangle,
    draw_head_roi,
    draw_label_chip,
)

EVIDENCE_COLORS = {
    "D1": PERSON_COLOR,
    "D2": PHONE_COLOR,
    "D3": (0, 255, 255),
    "B1": INCIDENT_COLOR,
    "B2": INCIDENT_COLOR,
    "B3": INCIDENT_COLOR,
    "B4": INCIDENT_COLOR,
    "B5": INCIDENT_COLOR,
    "S1": PERSON_COLOR,
    "S2": UNCERTAIN_COLOR,
    "S3": TRACKING_LOST_COLOR,
}

EVIDENCE_LABELS = {
    "D1": "D1 Person Detected",
    "D2": "D2 Mobile Phone Detected",
    "D3": "D3 Multiple Persons Detected",
    "B1": "B1 Looking Left",
    "B2": "B2 Looking Right",
    "B3": "B3 Looking Backward",
    "B4": "B4 Possible Seat Departure",
    "B5": "B5 Excessive Head Movement",
    "S1": "S1 Normal",
    "S2": "S2 Insufficient Evidence",
    "S3": "S3 Tracking Lost",
}

COLORS = {0: PERSON_COLOR, 67: PHONE_COLOR}
STATE_COLORS = {
    "forward": PERSON_COLOR,
    "left": ACCUMULATING_COLOR,
    "right": ACCUMULATING_COLOR,
    "backward": ACCUMULATING_COLOR,
    "uncertain": UNCERTAIN_COLOR,
    "unavailable": TRACKING_LOST_COLOR,
}
EVENT_COLOR = INCIDENT_COLOR
PHONE_COLOR_LEGACY = (255, 0, 0)
INSUFFICIENT_COLOR = UNCERTAIN_COLOR
OTHER_STUDENT_COLOR = (160, 160, 160)


class BoundingBoxRenderer:
    def render(
        self,
        frame: np.ndarray,
        detections: list[DetectionResult],
        tracks: list | None = None,
        observations: list[OrientationObservation] | None = None,
        behavior_events: list[BehaviorEvent] | None = None,
        evidence_mode: bool = False,
        evidence_event=None,
        track_statuses: dict | None = None,
    ) -> np.ndarray:
        if evidence_mode and evidence_event is not None:
            from ..evidence.annotator import EvidenceAnnotator

            annotator = EvidenceAnnotator()
            return annotator.annotate(frame, evidence_event, tracks=tracks, detections=detections)
        out = frame.copy()
        h, w = out.shape[:2]
        _, box_thickness, _, _ = adaptive_style(out.shape, base_scale=0.5, base_thickness=2)
        box_thickness = max(2, box_thickness)
        active_event_tids = set()
        event_by_tid = {}
        if behavior_events:
            for ev in behavior_events:
                active_event_tids.add(ev.track_id)
                event_by_tid[ev.track_id] = ev

        obs_by_tid = {}
        if observations:
            for o in observations:
                obs_by_tid[o.track_id] = o

        occupied_labels: list[tuple[int, int, int, int]] = []

        phone_dets = [d for d in detections if d.class_id == 67]
        if not tracks:
            for det in detections:
                b = det.bbox
                color = PHONE_COLOR if det.class_id == 67 else PERSON_COLOR
                x1, y1, x2, y2 = int(b.x_min), int(b.y_min), int(b.x_max), int(b.y_max)
                x1, y1 = max(0, x1), max(0, y1)
                x2, y2 = min(w - 1, x2), min(h - 1, y2)
                if x2 <= x1 or y2 <= y1:
                    continue
                cv2.rectangle(out, (x1, y1), (x2, y2), color, box_thickness)
                label = f"{det.class_name} {det.confidence:.2f}"
                chip_y = y1 - 24 if y1 - 24 >= 0 else y1 + 2
                rect = draw_label_chip(
                    out, x1, chip_y, label, color, occupied=occupied_labels
                )
                occupied_labels.append(rect)
        else:
            for det in phone_dets:
                b = det.bbox
                x1, y1, x2, y2 = int(b.x_min), int(b.y_min), int(b.x_max), int(b.y_max)
                x1, y1 = max(0, x1), max(0, y1)
                x2, y2 = min(w - 1, x2), min(h - 1, y2)
                if x2 <= x1 or y2 <= y1:
                    continue
                cv2.rectangle(out, (x1, y1), (x2, y2), PHONE_COLOR, box_thickness)
                chip_y = y1 - 24 if y1 - 24 >= 0 else y1 + 2
                rect = draw_label_chip(
                    out, x1, chip_y, f"phone {det.confidence:.2f}", PHONE_COLOR, occupied=occupied_labels
                )
                occupied_labels.append(rect)

        if tracks:
            for tr in tracks:
                if getattr(tr, "missing", 0) > 0:
                    continue
                b = tr.bbox.bbox
                tid = tr.track_id
                obs = obs_by_tid.get(tid)
                ev = event_by_tid.get(tid)
                x1, y1, x2, y2 = int(b.x_min), int(b.y_min), int(b.x_max), int(b.y_max)
                x1, y1 = max(0, x1), max(0, y1)
                x2, y2 = min(w - 1, x2), min(h - 1, y2)
                if x2 <= x1 or y2 <= y1:
                    continue

                status = (track_statuses or {}).get(tid) or {}
                sup_by_state = status.get("supporting_by_state") or {}
                quality = getattr(obs, "measurement_quality", None) if obs else None
                if ev is not None and getattr(ev, "event_code", "") == "S3":
                    draw_dashed_rectangle(out, x1, y1, x2, y2, TRACKING_LOST_COLOR, box_thickness)
                    color = TRACKING_LOST_COLOR
                    label = f"ID:{tid} Tracking Lost (diagnostic)"
                elif ev is not None:
                    code = getattr(ev, "event_code", "B1")
                    color = EVIDENCE_COLORS.get(code, INCIDENT_COLOR)
                    cv2.rectangle(out, (x1, y1), (x2, y2), color, box_thickness)
                    sup = getattr(ev, "supporting_observations", None)
                    if sup is None:
                        sup = sup_by_state.get(getattr(ev, "trigger_orientation_state", ""), "")
                    label = f"ID:{tid} {code} {getattr(ev, 'event_label', '')} sup:{sup}".strip()
                elif obs and obs.orientation_state in ("uncertain", "unavailable"):
                    # Insufficient evidence: gray, quality shown, never
                    # rendered as accumulating/confirmed behaviour.
                    color = UNCERTAIN_COLOR
                    cv2.rectangle(out, (x1, y1), (x2, y2), color, box_thickness)
                    label = f"ID:{tid} {obs.orientation_state} q:{quality}"
                elif obs and obs.orientation_state in ("left", "right", "backward"):
                    color = ACCUMULATING_COLOR
                    cv2.rectangle(out, (x1, y1), (x2, y2), color, box_thickness)
                    sup = sup_by_state.get(obs.orientation_state, 0)
                    label = f"ID:{tid} {obs.orientation_state} q:{quality} sup:{sup}"
                else:
                    color = PERSON_COLOR
                    cv2.rectangle(out, (x1, y1), (x2, y2), color, box_thickness)
                    state = obs.orientation_state if obs else "forward"
                    label = f"ID:{tid} {state} q:{quality}" if quality else f"ID:{tid} {state}"

                if obs is not None:
                    head_bbox = getattr(obs, "head_bbox", None)
                    head_source = getattr(obs, "head_roi_source", None)
                    if not head_bbox and isinstance(obs.supporting_geometry, dict):
                        head_bbox = obs.supporting_geometry.get(
                            "head_bbox"
                        ) or obs.supporting_geometry.get("face_bbox")
                        head_source = head_source or obs.supporting_geometry.get("head_roi_source")
                    if head_bbox:
                        draw_head_roi(out, head_bbox, head_source, box_thickness)

                chip_y = y1 - 24 if y1 - 24 >= 0 else y1 + 2
                rect = draw_label_chip(
                    out, x1, chip_y, label, color, occupied=occupied_labels
                )
                occupied_labels.append(rect)
        return out

    def render_evidence(
        self,
        frame: np.ndarray,
        event,
        tracks: list | None = None,
        detections: list | None = None,
    ) -> np.ndarray:
        from ..evidence.annotator import EvidenceAnnotator

        annotator = EvidenceAnnotator()
        return annotator.annotate(frame, event, tracks=tracks, detections=detections)
