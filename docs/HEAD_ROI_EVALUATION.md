# Head ROI Evaluation

## Overview

Head Region of Interest (ROI) estimation locates the head within a person bounding box for subsequent head pose estimation. Three methods are evaluated: MediaPipe Face Landmarker, OpenCV Haar cascades, and geometric estimation.

**Critical principle**: The top portion of a person bounding box is NOT assumed to be an accurate head box without validation. Quality assessment and source attribution distinguish detections from estimates.

## Method 1: MediaPipe Face Landmarker (mediapipe-headpose-v1)

### Description
Google MediaPipe Face Landmarker task detects facial landmarks (468 points) and provides a 4x4 facial transformation matrix. The matrix is decomposed into yaw/pitch/roll angles (degrees).

### Head ROI Output
- **Source**: `detected_face`
- **Validated**: `True`
- **Bbox**: Min/max of landmark coordinates
- **Quality**: High if face width >= 80px, medium otherwise (>=24px)
- **Pose**: Yaw, pitch, roll from transformation matrix

### Rotation Decomposition
Convention: Intrinsic ZYX (yaw about Y, pitch about X, roll about Z)
```
R = Rz(roll) @ Ry(yaw) @ Rx(pitch)
yaw = atan2(-R[2][0], R[2][2])
pitch = asin(R[2][1])
roll = atan2(R[1][0], R[0][0])
```

This corrects a previous bug where pitch and roll both read R[2][1].

### Strengths
- **Real detection**: Landmark-based bbox, not heuristic
- **Pose angles**: Quantitative yaw/pitch/roll for left/right/down classification
- **Resolution invariant**: Works at various face sizes (24px+ after hotfix)
- **Multiple faces**: Detects up to 8 faces per frame (configurable)

### Limitations
- **Model provisioning**: Requires `face_landmarker.task` file (~3-4 MB)
  - Search paths: `MEDIAPIPE_FACE_MODEL_PATH` env, `models/face_landmarker.task`, `%TEMP%`
  - Without model: estimator unavailable, falls back to Haar/geometric
- **Profile views**: Landmarker trained primarily on frontal faces; extreme profile (>60° yaw) may fail
- **Backward**: Cannot detect facing away (no face visible)
- **Occlusion**: Masked/covered faces not detected
- **Lighting**: Poor illumination reduces landmark accuracy

### Association
Faces associated to person tracks via `face_person_score()`:
- Center within expanded person box (15% margin X, 10% margin Y)
- Size plausibility: face width <95% person width, height <90% person height
- Top edge within upper 50% of person box (head sits at top)
- Overlap fraction >=0.5 (face area inside person box)
- Score: 0.6*overlap + 0.4*center_proximity

Exclusive one-to-one assignment (greedy by score). No facial identity used.

## Method 2: OpenCV Haar Cascades (detected_haar)

### Description
Bundled OpenCV classifiers:
- Frontal face (`haarcascade_frontalface_default.xml`)
- Profile face (`haarcascade_profileface.xml`) + mirrored pass for opposite side

### Head ROI Output
- **Source**: `detected_haar`
- **Validated**: `True`
- **Bbox**: Cascade detection rectangle
- **Quality**: Medium if width >=48px, low otherwise
- **Pose**: None (no yaw/pitch/roll)

### Strengths
- **Zero provisioning**: Cascades bundled with OpenCV
- **Real detection**: Classifier-based, not heuristic
- **Profile support**: Dedicated profile cascade catches turned heads
- **Fast**: Classical ML, low CPU overhead

### Limitations
- **No pose angles**: Cannot distinguish left vs right vs down
  - Frontal hit: broadly camera-facing, but exact yaw unknown
  - Profile hit: broadly turned, but direction (left/right) NOT inferred
  - System returns `orientation_state="uncertain"` for all Haar detections
- **Coarse bbox**: Cascade boxes less tight than landmark-based
- **False positives**: May trigger on background textures
- **Small faces**: Minimum 24px; accuracy degrades below 48px

### Classification Behavior
```python
# Hybrid estimator Haar path
quality = "medium" if face_w >= 48 else "low"
return OrientationObservation(
    orientation_state="uncertain",  # Always uncertain without angles
    measurement_quality=quality,
    head_roi_source="detected_haar",
    head_roi_validated=True,
    insufficient_reason=f"haar_{kind}_roi_no_yaw_pitch",
    ...
)
```

**Result**: Haar provides visible head ROI (solid blue) but never supports B1/B2/B3 events alone. Temporal rules require directional states.

## Method 3: Geometric Estimation (estimated_geometric)

### Description
Heuristic placement based on person bbox geometry:
- X: Centered horizontally, 60% of person width
- Y: Top of person box, extending to 30% of person height

### Head ROI Output
- **Source**: `estimated_geometric`
- **Validated**: `False` (always)
- **Bbox**: Computed rectangle (see formula below)
- **Quality**: After hotfix, based on person size:
  - Low: width <40px or height <80px
  - Medium: width <80px or height <160px
  - High: width >=80px and height >=160px
- **Pose**: None

### Formula
```python
pw = person["x_max"] - person["x_min"]
ph = person["y_max"] - person["y_min"]
cx = (person["x_min"] + person["x_max"]) / 2
hw = 0.30 * pw  # half-width
bbox = {
    "x_min": max(person["x_min"], cx - hw),
    "y_min": person["y_min"],
    "x_max": min(person["x_max"], cx + hw),
    "y_max": person["y_min"] + 0.30 * ph,
}
```

### Face Bbox Refinement (Hotfix Addition)
If a face bbox is provided (e.g., Haar detection without pose, or MediaPipe without matrix):
```python
def geometric_head_estimate(person, face_bbox=None, face_match_score=None):
    if face_bbox is not None:
        bbox = face_bbox  # Use detected region
        reason = "refined_from_detected_face_no_pose"
        # Source remains estimated_geometric (no pose), validated=False
```

This improves spatial placement while honestly reporting unvalidated status.

### Strengths
- **Always available**: No model or cascade required
- **Predictable**: Deterministic placement
- **Fallback**: Ensures head_bbox never None when person detected

### Limitations
- **Not a detection**: Assumption, not measurement
- **Inaccurate**: Real head may not be at top-center (leaning, crouching, camera angle)
- **No pose**: Cannot determine left/right/down/backward
- **Quality misleading**: "High" quality refers to bbox size, not estimation accuracy
- **Dashed rendering**: Visual indicator of uncertainty (correct)

### Classification Behavior
Geometric estimator (`GeometricOrientationEstimator`) uses person centroid movement:
- Delta normalized: `(cx - prev_cx) / width`
- Left: delta < -0.15
- Right: delta > 0.15
- Backward: aspect >1.8 AND height <=140px AND |delta| >=0.15 AND quality != low
- Forward: otherwise
- Uncertain: first observation, or tall box without movement

**Critical note**: Hybrid estimator explicitly does NOT use centroid movement. Docstring: "a seated person turning their head barely moves the person bbox." Geometric-v1 is legacy; hybrid-v1 is default.

## Quality Validation Framework

### Source Trust Order
1. `detected_face` (MediaPipe) - Highest trust, pose available
2. `detected_haar` (OpenCV) - Detection confirmed, pose unavailable
3. `estimated_geometric` - Unvalidated assumption
4. `none` - Invalid bbox or degenerate estimate

### Validation Flags
- `head_roi_validated=True`: Real detection (face or haar)
- `head_roi_validated=False`: Estimate (geometric)
- `head_roi_source`: String identifier for rendering/debugging

### Rendering Policy
| Source | Style | Color |
|--------|-------|-------|
| detected_face | Solid | Blue (255,128,0) BGR |
| detected_haar | Solid | Blue (255,128,0) BGR |
| estimated_geometric | Dashed | Blue (255,128,0) BGR |
| none | None (no draw) | - |

Dashed indicates "estimated, not detected" - never looks like confirmed detection.

### Measurement Quality
| Quality | MediaPipe | Haar | Geometric (person size) |
|---------|-----------|------|--------------------------|
| High | face_w >=80px | - | w>=80 & h>=160 |
| Medium | face_w >=24px | face_w >=48px | w>=40 & h>=80 |
| Low | face_w <24px or no pose | face_w <48px | w<40 or h<80 |
| Unavailable | Model missing | Cascade missing | Invalid bbox |

**Reliable** for temporal rules: `quality in ("medium", "high")` AND `state not in ("uncertain", "unavailable")`.

## Multi-Person Association

### Problem
Multiple persons → multiple faces. Which face belongs to which track?

### Solution: Exclusive Greedy Assignment
`associate_faces(tracks, faces)`:
1. Compute score for every (face, track) pair via `face_person_score()`
2. Sort candidates descending by score
3. Greedily assign: highest score first, each face/track used once
4. Return `{track_id: (face, score)}`

### Validation Criteria (`face_person_score`)
Returns `None` (reject) if:
- Face center outside person box expanded by margins (15% X, 10% Y)
- Face width >95% person width OR height >90% person height (implausible)
- Face width <12px OR height <12px (microscopic)
- Face top >50% down person box (e.g., person in front)
- Face top <25% above person box (floating face)
- Overlap fraction <0.5 (face mostly outside person box)

Score = 0.6 * overlap_frac + 0.4 * (1 - normalized_center_distance)

### Edge Cases
- **Overlapping persons**: Face inside both boxes → higher score wins, exclusive
- **Occlusion**: Face hidden → no detection → geometric fallback → uncertain
- **Track switching**: Tracker maintains IDs; association follows tracks
- **Reappearance**: Same track ID after gap; face re-associates normally

**No facial recognition**: Association uses geometry only (position/size), never identity embeddings or face matching.

## Evaluation Summary

| Method | Detection | Pose | Validated | B1/B2/B3 Support |
|--------|-----------|------|-----------|------------------|
| MediaPipe | Yes | Yaw/Pitch/Roll | Yes | **Yes** (when model provisioned) |
| Haar | Yes | No | Yes | No (always uncertain) |
| Geometric | No | No | No | No (uncertain/low) |

**Key insight**: Only MediaPipe provides directional head pose. Haar and geometric provide head location but not orientation. System correctly refuses to guess left/right without angle data.

## Recommendations

1. **Provision MediaPipe model** for production B1/B2/B3 detection:
   - Place `face_landmarker.task` in `ai-service/models/`
   - Or set `MEDIAPIPE_FACE_MODEL_PATH` env var
   - Verify `mediapipe_model_available=True` in job metrics

2. **Haar-only deployments**: Expect head ROI visibility (solid blue) but no B1/B2 events. Suitable for presence/head localization, not orientation events.

3. **Geometric-only**: Head ROI dashed (estimate). B1/B2 possible via centroid movement in `geometric-v1` mode only, not recommended for hybrid.

4. **Quality monitoring**: Track `head_roi_detection_rate` and `valid_orientation_rate` in job metrics to diagnose provisioning issues.

## Hotfix Changes Summary

1. `geometric_head_estimate()`:
   - Quality based on person size (was always "low")
   - Optional face_bbox refinement
   - Maintains validated=False

2. `MediaPipeHeadPoseEstimator`:
   - `min_face_width_px`: 40 → 24

3. `HybridHeadPoseEstimator`:
   - Correct source attribution for MediaPipe faces without pose
   - `detected_face` instead of incorrect `detected_haar`

No threshold reductions to temporal rules. No facial recognition added. Head pose never described as eye gaze.
