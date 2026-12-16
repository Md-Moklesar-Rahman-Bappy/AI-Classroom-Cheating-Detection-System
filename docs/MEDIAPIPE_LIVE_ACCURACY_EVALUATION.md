# MediaPipe Live Accuracy Evaluation

**Date:** 2026-12-16  
**Baseline:** main / dcec9ad093ac3c8a9d186cc4c7f401c453749976  
**Model:** i-service/models/face_landmarker.task (present, 3,758,596 bytes)  
**Configured method:** hybrid-v1 (settings default)

## Scope and honesty constraints
- No consenting participant session was conducted in this run.
- No human-verified ground-truth labels were created.
- No precision/recall/F1/angular-error accuracy is claimed.

## Technical runtime evidence (actual)

| Check | Result | Evidence |
|---|---|---|
| MediaPipe model file exists | PASS | i-service/models/face_landmarker.task present |
| MediaPipe initializes in live pipeline | PASS | Real webcam run logs showed FaceLandmarker graph/XNNPACK initialization during session startup |
| Hybrid estimator active | PASS | Live diagnostics reported orientation_method=hybrid-v1 |
| Real webcam frames processed with YOLO+pipeline | PASS | person detections observed (18 and 25 in two runs); frames processed increased; preview generated |
| Head-pose accuracy on consenting participant | NOT TESTED / BLOCKED | No consenting participant, no labeled ground truth |
| Forward/left/right/down/occlusion/no-face scenarios | NOT TESTED | No controlled participant protocol executed |
| B1/B2/B3 live event validation with ground truth | NOT TESTED | No labeled scenario run |

## Ground-truth protocol (required before any accuracy claim)
For each recorded segment (consenting participant, approved capture):
1. Record metadata: camera distance, lighting, camera angle, resolution, FPS, frame count, participant consent/reference id (non-public).
2. Human-label actual head orientation per agreed time window/frame range: forward / left / right / down / occluded / no-face.
3. Record model prediction per frame: yaw/pitch/roll (if available), orientation state, confidence/quality, track id.
4. Mark each observation as valid / uncertain / unavailable.
5. Only then compute confusion matrix and per-class precision/recall/F1. Compute angular error only when reliable angle reference exists (not scripted movement alone).

## Metrics (cannot be fabricated)
- Confusion matrix: NOT AVAILABLE (no labels)
- Per-class precision/recall/F1: NOT AVAILABLE
- Valid orientation rate / uncertain rate / incorrect orientation rate: NOT AVAILABLE
- Yaw/pitch/roll angular error: NOT AVAILABLE

## Result
**BLOCKED (accuracy) / PARTIAL (technical initialization)**. MediaPipe is present and initializes in the live pipeline; live head-pose accuracy evaluation is blocked pending consenting participant + human-verified ground truth.
