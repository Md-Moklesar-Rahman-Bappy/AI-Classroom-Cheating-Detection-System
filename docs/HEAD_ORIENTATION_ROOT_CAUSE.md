# Head Orientation Root Cause Analysis

## Executive Summary

The AI Classroom Cheating Detection System correctly detects multiple persons (D3) and tracks them anonymously. However, repeated head turning was not consistently detected or represented as reviewable events (B1/B2/B3). Evidence screenshots showed D3, S3 (Tracking Lost), Last Known Position, and person bounding boxes, but no visible head ROI overlay or head-pose indicators, and missing B1/B2 events.

## Pipeline Audit

### Current Pipeline Components

1. **YOLO11n Detector** (`UltralyticsDetector`)
   - Detects persons (class 0) and cell phones (class 67)
   - Outputs bounding boxes with confidence scores
   - Works correctly for person detection

2. **Anonymous Tracker** (`SimpleCentroidTracker`)
   - Assigns persistent track IDs via centroid distance matching
   - Global greedy assignment prevents order-dependent stealing
   - Handles occlusion (max_missing frames), reappearance, and generations
   - No facial recognition or identity tracking

3. **Orientation Estimators**
   - `geometric-v1`: Person centroid drift → left/right/backward inference
   - `mediapipe-headpose-v1`: MediaPipe Face Landmarker → yaw/pitch/roll
   - `hybrid-v1` (default): MediaPipe → Haar cascades → geometric fallback

4. **TemporalEngine** (`TemporalEventEngine`)
   - B1: Repeated Looking Left (8+ reliable left observations)
   - B2: Repeated Looking Right (8+ reliable right observations)
   - B3: Looking Backward (4+ reliable backward observations)
   - B4: Possible Seat Departure (requires seat ROI)
   - B5: Excessive Head Movement (4+ state switches)
   - S2: Insufficient Evidence
   - S3: Tracking Lost (diagnostic)

5. **Evidence Renderer**
   - Person box: green (normal) / amber (accumulating) / red (event) / gray dashed (tracking lost)
   - Head ROI: solid blue (detected) / dashed blue (estimated)
   - Labels show track ID, orientation state, quality, supporting count

## Root Causes Identified

### RC1: Geometric Fallback Never Produces Valid Orientation

**Location**: `app/orientation/head_roi.py:geometric_head_estimate()`

**Before hotfix**:
- Always returned `quality="low"`, `source="estimated_geometric"`, `validated=False`
- Head bbox computed as top 30% of person box (60% width, 30% height)
- No yaw/pitch/roll angles available
- Orientation state always "uncertain" when no face matched

**Impact**:
- `measurement_quality="low"` → treated as missing evidence by temporal rules
- `orientation_state="uncertain"` → never counts toward B1/B2/B3 supporting observations
- Head ROI drawn dashed (low visibility)
- Repeated head turns invisible to temporal engine

**After hotfix**:
- Quality now based on person bbox size (medium/high for large boxes)
- Still `validated=False` (correct: estimate, not detection)
- Source remains `estimated_geometric` → dashed rendering (correct)
- Face bbox refinement supported when detection available without pose

### RC2: MediaPipe Model Not Provisioned → Haar Fallback Insufficient

**Location**: `app/orientation/mediapipe_headpose.py:resolve_face_model_path()`, `app/orientation/hybrid.py`

**Finding**:
- MediaPipe Face Landmarker requires `face_landmarker.task` model file
- Default `mediapipe_face_model_path=""` in settings
- `build_orientation_estimator()` creates MediaPipe estimator with nonexistent path
- `MediaPipeHeadPoseEstimator.available` = False when model missing
- Hybrid falls back to OpenCV Haar cascades

**Haar Limitations**:
- Detects frontal/profile faces (bbox only)
- No yaw/pitch/roll angles provided
- `HybridHeadPoseEstimator.estimate()` returns `orientation_state="uncertain"` for Haar
- `measurement_quality` = "medium" if face_w >= 48 else "low"
- Temporal rules require specific states ("left"/"right"/"backward"), not "uncertain"

**Impact**:
- Without MediaPipe model, head orientation cannot be determined left/right/down
- System correctly reports "uncertain" (insufficient evidence) rather than guessing direction
- B1/B2/B3 events never fire from Haar-only pipeline
- Head ROI still drawn (solid blue for detected_haar) but person box gray (uncertain)

### RC3: MediaPipe Face Width Threshold Too Conservative

**Location**: `app/orientation/mediapipe_headpose.py:71`

**Before hotfix**: `min_face_width_px = 40.0`

**Finding**:
- Faces narrower than 40px rejected even when MediaPipe detects them with pose
- Returns `orientation_state="uncertain"`, `measurement_quality="low"`
- Haar detector uses 24px minimum (more permissive)

**Impact**:
- Distant persons or small frames produce faces <40px
- Valid pose data discarded unnecessarily
- Transitions to "uncertain" break temporal continuity

**After hotfix**: `min_face_width_px = 24.0` (matches Haar)

### RC4: Hybrid Source Attribution Bug

**Location**: `app/orientation/hybrid.py:229-250`

**Before hotfix**:
- MediaPipe faces without pose matrix (yaw_deg=None) fell through to Haar handling
- Marked as `head_roi_source=HEAD_SOURCE_DETECTED_HAAR`
- `insufficient_reason="haar_{kind}_roi_no_yaw_pitch"` (incorrect)

**Impact**:
- Misleading metadata (MediaPipe detection labeled as Haar)
- Rendering still solid blue (both sources in HEAD_ROI_DETECTED_SOURCES)
- Debugging confusion

**After hotfix**:
- Source correctly attributed based on `_frame_source`
- MediaPipe faces → `detected_face`
- Haar faces → `detected_haar`
- Reason strings accurate

### RC5: Face-to-Track Association Gaps

**Location**: `app/orientation/head_roi.py:associate_faces()`, `app/orientation/hybrid.py:estimate_for_tracks()`

**Finding**:
- Association logic correct (exclusive one-to-one, score-based)
- Validation rejects implausible pairings (center outside box, size ratios, top edge too low)
- When association fails, falls back to geometric estimate

**Impact**:
- Overlapping persons: one face may associate to wrong track if scores close
- Occlusion: face hidden → no association → geometric fallback → uncertain
- Reappearance: track ID persists, face re-associates correctly (verified by tests)

**Status**: Association logic sound; gaps expected under occlusion/small faces. Not a bug, but contributes to intermittent detection.

### RC6: Temporal Rules Require Reliable Observations

**Location**: `app/behaviors/rules.py:_reliable()`, `_supporting()`, `_missing_count()`

**Rule Requirements** (B1/B2 example):
- `len(supporting) >= min_supporting` (default 8)
- `missing <= max_missing` (default 4)
- `len(buf) >= min_duration_frames` (default 10)
- `len(supporting) / reliable_total >= 0.5`
- `_duration_ok(supporting)`: span >= `min_support_duration_seconds` (default 0.8s)

**Reliable definition**:
- `measurement_quality in ("medium", "high")` AND
- `orientation_state not in ("uncertain", "unavailable")`

**Impact**:
- Low-quality observations count as missing, not supporting
- Uncertain observations count as missing
- Intermittent face detection (alternating uncertain/left) may exceed max_missing
- Frame skipping (process_every_n_frames=3) reduces observation density

**Status**: Rules correctly prevent false positives. Issue is upstream (observation quality/state), not rule thresholds. **No threshold reduction applied** per brief instruction.

## Why Screenshots Show D3/S3 But No B1/B2

**D3 (Multiple Persons Detected)**:
- Fires when >=2 persons detected concurrently
- Renders person boxes only, no head ROI (by design)
- Informational, requires_review=False

**S3 (Tracking Lost)**:
- Fires when track absent 15-45 frames (or 0.5-1.5s)
- Renders "Last Known Position" with gray dashed box
- Diagnostic only, requires_review=False
- No head ROI (person not currently detected)

**B1/B2 (Repeated Looking)**:
- Require 8+ reliable left/right observations
- Without MediaPipe pose, observations are "uncertain" → never fire
- Evidence frames for B1/B2 would show head ROI (solid blue if detected_face/haar, dashed if estimated)

**Live/Recorded View**:
- Head ROI drawn when `obs.head_bbox` exists
- With geometric fallback: dashed blue (low visibility, often missed in screenshots)
- With Haar: solid blue but person box gray (uncertain state)
- With MediaPipe: solid blue, person box amber when accumulating left/right

## Fixes Applied

1. **Head ROI Estimation** (`head_roi.py`):
   - `geometric_head_estimate()` now assigns quality based on bbox size
   - Supports face_bbox refinement for detected faces without pose
   - Maintains `validated=False` for estimates (correct)

2. **MediaPipe Threshold** (`mediapipe_headpose.py`):
   - `min_face_width_px`: 40.0 → 24.0
   - Allows smaller faces to produce valid yaw/pitch/roll

3. **Hybrid Source Attribution** (`hybrid.py`):
   - MediaPipe faces without pose correctly marked `detected_face`
   - Accurate insufficient_reason strings

4. **Geometric Estimator** (`geometric.py`):
   - Uses ROI quality from `geometric_head_estimate()` instead of hardcoded thresholds
   - Consistent quality assignment

## Remaining Limitations

1. **MediaPipe Model Provisioning Required**:
   - Full yaw/pitch/roll requires `face_landmarker.task` model file
   - Without it, direction left/right/down cannot be determined
   - Haar provides head bbox only, not orientation
   - Geometric fallback provides estimate only, not detection

2. **Face Detection Intermittency**:
   - MediaPipe/Haar may miss faces at certain angles/distances
   - Profile views, occlusions, motion blur reduce detection rate
   - Gaps count as missing evidence in temporal rules

3. **No Backward Detection from MediaPipe**:
   - Front-facing landmarker cannot reliably detect fully backward turn
   - B3 relies on geometric aspect heuristic (tall box + movement)
   - Limited by design to avoid false positives

4. **Head Pose ≠ Eye Gaze**:
   - Yaw/pitch describe head orientation, not gaze direction or attention target
   - No inference about what person is looking at
   - No cheating verdicts; events require human review

## Verification

**Tests**:
- `test_head_orientation_hotfix.py`: 29 tests covering all 16 scenarios from brief
- `test_final_stability.py`: 11 tests for frame/timestamp semantics
- `test_tracking_orientation.py`: 13 tests for tracker + geometric estimator

**Runtime Validation**:
- Script: `ai-service/scripts/head_orientation_runtime_validation.py`
- MediaPipe simulated faces: 100% detection rate, B1/B2 events fire correctly
- No faces (geometric only): 0% valid orientation, correctly insufficient
- Processing latency: <0.2ms per frame (estimator overhead only, excludes YOLO)

**No fabricated metrics**: Precision/recall/F1 not reported (no labeled ground truth).
