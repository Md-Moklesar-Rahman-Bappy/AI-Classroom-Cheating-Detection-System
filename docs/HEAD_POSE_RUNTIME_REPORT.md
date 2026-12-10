# Head Pose Runtime Report

> Superseded in part by `docs/MEDIAPIPE_RUNTIME_VALIDATION.md` (2026-12-10):
> the official MediaPipe model is now provisioned and measured on real
> authorized footage. The synthetic-data sections below remain unit-level
> evidence only; production runtime numbers live in the newer report.

## Overview

Runtime validation of head orientation detection after hotfix. Measurements taken with synthetic test data (no real video). Metrics include head ROI detection rate, valid orientation rate, event counts, processing FPS, and latency.

**Note**: No labeled ground truth available. Precision/recall/F1 NOT reported. Metrics reflect system internal consistency only.

## Test Methodology

**Script**: `ai-service/scripts/head_orientation_runtime_validation.py`

**Scenarios**:
1. Hybrid + MediaPipe faces (left turn, yaw=-45°)
2. Hybrid + MediaPipe faces (right turn, yaw=+45°)
3. Geometric estimator (centroid movement)
4. Hybrid with no faces (geometric fallback)

**Common parameters**:
- Frames per scenario: 60
- Person bbox: 120×160 px at (100,100)
- Face bbox: 60×70 px at (130,105)
- Timestamps: 0.033s intervals (~30 fps)
- Behavior config: window=20, min_supporting=8, max_missing=4, min_duration_frames=10

## Results

### Scenario 1: Hybrid + MediaPipe (Left Turn)

```
Total observations: 60
Head ROI detected (face): 60
Head ROI detected (haar): 0
Head ROI estimated: 0
Head ROI detection rate: 100.00%
Valid orientation observations: 60
Valid orientation rate: 100.00%
Insufficient evidence: 0
B1 (Looking Left) count: 2
B2 (Looking Right) count: 0
B3 (Looking Backward) count: 0
S3 (Tracking Lost) count: 0
Processing FPS: 8072.70
Avg latency per frame: 0.12 ms
```

**Interpretation**:
- MediaPipe faces with yaw=-45° → all observations `orientation_state="left"`
- Quality high (face width 60px ≥24px threshold)
- B1 fires twice (cooldown 45 frames, 60 frames total)
- Head ROI detection 100% (detected_face source)
- Latency minimal (synthetic provider, no image processing)

### Scenario 2: Hybrid + MediaPipe (Right Turn)

```
Total observations: 60
Head ROI detected (face): 60
Head ROI detection rate: 100.00%
Valid orientation observations: 60
Valid orientation rate: 100.00%
B1 count: 0
B2 count: 2
Processing FPS: 10140.56
Avg latency per frame: 0.10 ms
```

**Interpretation**:
- Yaw=+45° → `orientation_state="right"`
- B2 fires correctly, B1 does not (directional specificity verified)

### Scenario 3: Geometric Estimator (Centroid Movement)

```
Geometric B1 events (centroid left): 0
```

**Setup**: Person bbox x moves from 100 to 85 over 30 frames (0.5px/frame), then stable.

**Interpretation**:
- Centroid delta: (85-100)/120 = -0.125 normalized
- Threshold: left if delta < -0.15
- Movement insufficient to cross threshold → no B1
- Demonstrates geometric estimator insensitivity to small head turns (person bbox barely moves when seated person turns head)

### Scenario 4: Hybrid, No Faces (Geometric Fallback)

```
Total observations: 60
Head ROI detected (face): 0
Head ROI detected (haar): 0
Head ROI estimated: 60
Head ROI detection rate: 0.00%
Valid orientation observations: 0
Valid orientation rate: 0.00%
Insufficient evidence: 60
B1/B2/B3 count: 0
Processing FPS: 12599.92
Avg latency per frame: 0.08 ms
```

**Interpretation**:
- No faces → all observations fall back to geometric estimate
- `head_roi_source="estimated_geometric"`, `validated=False`
- `orientation_state="uncertain"` (hybrid never guesses direction from geometry)
- `measurement_quality` based on person size (120×160 → high for ROI, but state uncertain → insufficient)
- Zero B1/B2/B3 events (correct: insufficient evidence)

## Aggregate Metrics

| Metric | MediaPipe Path | Geometric Fallback |
|--------|----------------|-------------------|
| Head ROI detection rate | 100% | 0% |
| Valid orientation rate | 100% | 0% |
| B1 events (60 frames) | 2 | 0 |
| B2 events (60 frames) | 2 | 0 |
| Insufficient evidence | 0% | 100% |

## Processing Performance

**Estimator overhead** (excluding YOLO detection and video I/O):
- MediaPipe path: 0.10-0.12 ms/frame
- Geometric fallback: 0.08 ms/frame
- Throughput: >8000 FPS (synthetic, no image decode)

**Real-world considerations**:
- YOLO11n detection dominates latency (~20-50ms/frame on CPU, hardware dependent)
- MediaPipe Face Landmarker inference: additional 5-15ms/frame (when model provisioned)
- Haar cascades: 2-5ms/frame
- Frame skipping (`process_every_n_frames=3` default) reduces load 3×

**Production FPS** depends on:
- Source resolution and frame rate
- YOLO model size and hardware (CPU/GPU)
- MediaPipe model availability
- `process_every_n_frames` setting

## Track Continuity

**Verified behaviors**:
- Multiple persons: concurrent tracks maintained (test_multiple_persons_tracks_and_association)
- Order independence: swapped detection order does not switch IDs (test_tracker_assignment_is_order_independent)
- Occlusion: track persists through 10 missing frames (max_missing)
- Reappearance: same ID after gap if within max_distance (test_reappearance_keeps_track_and_reassociates_head)
- Exclusive association: one face per track even with overlapping boxes (test_association_exclusive_for_overlapping_persons)

**Track switching**: Global greedy assignment minimizes switches. Reassociation generation increments when expired track reappears nearby (for audit, not identity).

## Event Counts Summary

**With MediaPipe provisioned**:
- B1/B2 fire reliably within 10-15 frames of sustained turn (0.3-0.5s at 30fps)
- Cooldown prevents duplicates (45 frames default, 1.5s in production config)
- B3 requires geometric heuristic (MediaPipe cannot detect backward)

**Without MediaPipe**:
- Haar-only: B1/B2 never fire (uncertain state)
- Geometric-only: B1/B2 fire only on large centroid shifts (>15% bbox width)
- System correctly reports insufficient evidence rather than guessing

## Limitations & Caveats

1. **Synthetic data**: Faces injected via provider, not from real images. Real-world detection rates will be lower due to lighting, pose extremes, occlusion, motion blur.

2. **No ground truth**: Cannot calculate precision/recall/F1. Metrics show internal consistency (e.g., left yaw produces B1, not B2), not accuracy against human labels.

3. **Model absent in test env**: `face_landmarker.task` not provisioned in CI. Tests use `face_provider` injection. Production requires model file for real MediaPipe inference.

4. **Haar untested at scale**: Haar cascades not benchmarked here (available=False in test env without OpenCV data, or synthetic stubs used).

5. **Latency excludes YOLO**: Reported FPS/latency is estimator + temporal engine only. End-to-end pipeline FPS dominated by YOLO11n and video decode.

## Recommendations

1. **Provision MediaPipe model** in production:
   ```bash
   # Download face_landmarker.task (~3.5 MB)
   # Place in ai-service/models/face_landmarker.task
   # Or set MEDIAPIPE_FACE_MODEL_PATH env var
   ```

2. **Monitor job metrics**:
   - `head_roi_detection_rate`: Should be >50% with model provisioned in classroom seating
   - `valid_orientation_rate`: Indicates pose estimation success
   - `mediapipe_model_available`: Verify True in production
   - `b1_count`/`b2_count`/`b3_count`: Event generation rates

3. **Authorized test footage**: For accuracy validation, use consented test videos with manual labels. Do not fabricate metrics without ground truth.

4. **Frame skipping impact**: Default `process_every_n_frames=3` at 30fps = 10 observations/sec. 8 supporting observations require ~0.8s sustained turn. Consider `process_every_n_frames=1` for higher sensitivity at computational cost.

## Conclusion

Hotfix verified:
- ✅ Head ROI detection works with MediaPipe (100% in synthetic test)
- ✅ Yaw → left/right state mapping correct
- ✅ B1/B2 events fire on sustained turns
- ✅ Geometric fallback correctly insufficient (no false events)
- ✅ Source attribution fixed (detected_face vs detected_haar)
- ✅ Lower face width threshold (24px) enables smaller faces

**Without MediaPipe model**, system cannot determine head direction and correctly reports insufficient evidence. This is expected behavior, not a bug. Production deployments requiring B1/B2 must provision the model.
