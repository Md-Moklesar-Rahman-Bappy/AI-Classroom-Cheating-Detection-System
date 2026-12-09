# Head-Pose / Tracking Stability Audit — 2026-12-09

## What changed

- **Default orientation method is now `hybrid-v1`**
  (`settings.orientation_method_version`), built through the single
  construction point `app/orientation/factory.py` used by both recorded
  jobs and live sessions (live previously hardcoded geometric-v1).
  Resolution order (`app/orientation/hybrid.py`):
  1. MediaPipe Face Landmarker when its model file is provisioned
     (`detected_face`): real face bbox + yaw/pitch/roll. The rotation
     decomposition in `mediapipe_headpose.py` was corrected to a consistent
     intrinsic ZYX convention.
  2. OpenCV Haar frontal/profile cascades (`detected_haar`): a real head
     box, but **no** defensible yaw/pitch claim — state stays `uncertain`.
  3. `estimated_geometric` top-of-person-box estimate: explicitly
     unvalidated, low quality, dashed rendering, and never by itself
     support for a left/right/down claim.
- **Head ROI association** (`app/orientation/head_roi.py`): exclusive
  one-face-per-track greedy association (`associate_faces`) with
  plausibility validation (face must sit plausibly in the upper person
  box; a face belonging to a person in front is rejected). No facial
  identity is used or stored; head pose is observable orientation only,
  never eye gaze or attention target.
- **Rendering:** solid blue ROI = detected, dashed blue = estimated
  (`rendering/boxes.py::draw_head_roi`, used by `renderer.py` and
  `evidence/annotator.py`); uncertain observations render gray with the
  measurement quality, never as accumulating behaviour; labels carry
  quality and supporting counts (`TemporalEventEngine.get_track_status`).
- **Tracking:** `generation` on tracks is stamped into observation
  `supporting_geometry` in both estimators and into B1/B2/B3/B4/S3 and
  phone events, so a reassociated track cannot silently inherit the old
  track's buffer semantics.

## Verification and limits

`ai-service/tests/test_head_orientation_hotfix.py` (29 tests) covers
multi-person association, exclusive assignment, Haar-fallback uncertainty,
estimated-ROI flagging, B1/B2 end-to-end (recorded and live components),
occlusion, S3-not-B4 on tracking loss, low-quality suppression, cooldown +
timestamp-duration, evidence/renderer colours, and pure-axis rotation
decomposition. All pass (batch total 70/70).

**Runtime probe blocked:** `scripts/head_pose_runtime_probe.py` returns
`blocked:video_unopenable` for every local video on this host (all are
0–12 byte fixtures). No precision/recall/F1 or real-footage accuracy is
claimed; re-run the probe after re-uploading a real authorized video.
