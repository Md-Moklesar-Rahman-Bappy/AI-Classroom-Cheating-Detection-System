"""Head ROI estimation, validation, and exclusive face-to-track association.

Three ROI sources, in descending trust order:

1. ``detected_face``  -- MediaPipe Face Landmarker face bbox (real detection).
2. ``detected_haar``  -- OpenCV frontal/profile cascade bbox (real detection,
   coarse: supplies a head box, not a yaw/pitch estimate).
3. ``estimated_geometric`` -- top-of-person-box estimate. This is an
   *assumption*, never a detection: it is always flagged ``validated=False``
   and low quality, is drawn dashed, and can never by itself support a
   left/right/down orientation claim.

Association is one-to-one: a face can be claimed by at most one anonymous
track, chosen greedily by score. No facial identity is used or stored.
"""

import math
from dataclasses import dataclass

HEAD_SOURCE_DETECTED_FACE = "detected_face"
HEAD_SOURCE_DETECTED_HAAR = "detected_haar"
HEAD_SOURCE_ESTIMATED = "estimated_geometric"
HEAD_SOURCE_NONE = "none"

RELIABLE_QUALITIES = ("medium", "high")


@dataclass
class HeadROI:
    bbox: dict | None  # {"x_min","y_min","x_max","y_max"} in frame pixels
    source: str = HEAD_SOURCE_NONE
    validated: bool = False
    quality: str = "unavailable"  # high|medium|low|unavailable
    match_score: float | None = None
    reason: str | None = None

    @property
    def detected(self) -> bool:
        return (
            self.source in (HEAD_SOURCE_DETECTED_FACE, HEAD_SOURCE_DETECTED_HAAR)
            and self.bbox is not None
        )


def _person_box(track) -> dict:
    b = track.bbox.bbox
    return {
        "x_min": float(b.x_min),
        "y_min": float(b.y_min),
        "x_max": float(b.x_max),
        "y_max": float(b.y_max),
    }


def face_person_score(face_bbox: dict, person: dict) -> float | None:
    """Score a face/person pairing, or None if the pairing is implausible.

    Validation rejects faces that are not plausibly the head of this person:
    centre far outside the (slightly expanded) person box, absurd size ratios,
    or a top edge far below the person's top edge (e.g. a face belonging to
    someone seated in front).
    """
    pw = person["x_max"] - person["x_min"]
    ph = person["y_max"] - person["y_min"]
    fw = face_bbox["x_max"] - face_bbox["x_min"]
    fh = face_bbox["y_max"] - face_bbox["y_min"]
    if pw <= 0 or ph <= 0 or fw <= 0 or fh <= 0:
        return None
    fcx = (face_bbox["x_min"] + face_bbox["x_max"]) / 2
    fcy = (face_bbox["y_min"] + face_bbox["y_max"]) / 2
    margin_x, margin_y = 0.15 * pw, 0.10 * ph
    if not (person["x_min"] - margin_x <= fcx <= person["x_max"] + margin_x):
        return None
    if not (person["y_min"] - margin_y <= fcy <= person["y_max"] + margin_y):
        return None
    # Size plausibility: a head is narrower than the torso box and shorter
    # than the full person box, but not microscopic.
    if fw / pw > 0.95 or fh / ph > 0.90:
        return None
    if fw < 12 or fh < 12:
        return None
    # Head sits at the top of the person box.
    if face_bbox["y_min"] > person["y_min"] + 0.50 * ph:
        return None
    if face_bbox["y_min"] < person["y_min"] - 0.25 * ph:
        return None
    # Overlap of the face with the person box (fraction of face area inside).
    ix1, iy1 = max(face_bbox["x_min"], person["x_min"]), max(face_bbox["y_min"], person["y_min"])
    ix2, iy2 = min(face_bbox["x_max"], person["x_max"]), min(face_bbox["y_max"], person["y_max"])
    inter = max(0.0, ix2 - ix1) * max(0.0, iy2 - iy1)
    overlap_frac = inter / (fw * fh) if fw * fh > 0 else 0.0
    if overlap_frac < 0.5:
        return None
    # Reference point: centre of the upper portion of the person box.
    rcx, rcy = (person["x_min"] + person["x_max"]) / 2, person["y_min"] + 0.22 * ph
    dist_norm = math.hypot((fcx - rcx) / max(pw, 1), (fcy - rcy) / max(ph, 1))
    centre_score = max(0.0, 1.0 - dist_norm)
    return 0.6 * overlap_frac + 0.4 * centre_score


def associate_faces(tracks, faces: list[dict]) -> dict[int, tuple[dict, float]]:
    """One-to-one greedy face->track assignment by descending score.

    ``faces`` items carry a ``bbox`` dict. Returns {track_id: (face, score)}.
    Exclusive: each face is matched to at most one track even when person
    boxes overlap.
    """
    candidates: list[tuple[float, int, int]] = []
    persons = {tr.track_id: _person_box(tr) for tr in tracks}
    for fi, face in enumerate(faces):
        fb = face.get("bbox") if isinstance(face, dict) else None
        if not fb:
            continue
        for tid, person in persons.items():
            score = face_person_score(fb, person)
            if score is not None:
                candidates.append((score, tid, fi))
    candidates.sort(reverse=True)
    matched_tracks: dict[int, tuple[dict, float]] = {}
    used_faces: set[int] = set()
    for score, tid, fi in candidates:
        if tid in matched_tracks or fi in used_faces:
            continue
        matched_tracks[tid] = (faces[fi], score)
        used_faces.add(fi)
    return matched_tracks


def geometric_head_estimate(
    person: dict,
    face_bbox: dict | None = None,
    face_match_score: float | None = None,
) -> HeadROI:
    """Top-of-box head *estimate* (not a detection).

    If a ``face_bbox`` is provided (from a real detection with unknown pose),
    the estimate is refined to that region while still marked unvalidated.
    The source remains ``estimated_geometric`` because no yaw/pitch angles
    are available; the face bbox only improves spatial placement.
    """
    pw = person["x_max"] - person["x_min"]
    ph = person["y_max"] - person["y_min"]
    if pw <= 0 or ph <= 0:
        return HeadROI(bbox=None, source=HEAD_SOURCE_NONE, reason="invalid_person_bbox")

    # Quality based on person box size: larger persons yield more reliable
    # geometric estimates. Thresholds match GeometricOrientationEstimator.
    if pw < 40 or ph < 80:
        quality = "low"
    elif pw < 80 or ph < 160:
        quality = "medium"
    else:
        quality = "high"

    # If a face bbox is provided from a real detection (e.g., Haar cascade
    # or MediaPipe without pose matrix), use it to refine the head ROI.
    if face_bbox is not None:
        fb = face_bbox
        bbox = {
            "x_min": float(fb["x_min"]),
            "y_min": float(fb["y_min"]),
            "x_max": float(fb["x_max"]),
            "y_max": float(fb["y_max"]),
        }
        reason = (
            "refined_from_detected_face_no_pose"
            if face_match_score is not None
            else "top_of_person_box_estimate_not_detected"
        )
        return HeadROI(
            bbox=bbox,
            source=HEAD_SOURCE_ESTIMATED,
            validated=False,
            quality=quality,
            match_score=face_match_score,
            reason=reason,
        )

    # Fallback: top-of-person-box estimate.
    cx = (person["x_min"] + person["x_max"]) / 2
    hw = 0.30 * pw  # half-width: head box is 60% of person width
    bbox = {
        "x_min": max(person["x_min"], cx - hw),
        "y_min": float(person["y_min"]),
        "x_max": min(person["x_max"], cx + hw),
        "y_max": float(person["y_min"] + 0.30 * ph),
    }
    if bbox["x_max"] <= bbox["x_min"] or bbox["y_max"] <= bbox["y_min"]:
        return HeadROI(bbox=None, source=HEAD_SOURCE_NONE, reason="degenerate_estimate")
    return HeadROI(
        bbox=bbox,
        source=HEAD_SOURCE_ESTIMATED,
        validated=False,
        quality=quality,
        reason="top_of_person_box_estimate_not_detected",
    )
