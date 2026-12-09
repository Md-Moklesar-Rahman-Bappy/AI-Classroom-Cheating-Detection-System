# Head Pose Method

Two selectable methods behind `app/orientation/`:

## geometric-v1 (default baseline)
Uses person bbox centroid movement + aspect ratio. Known weakness: it
infers direction from whole-body box motion, not the head, and `backward`
from a tall/narrow box. Mitigation in this pass: backward only when bbox
height ≤140px (processed frame), so distant full-body boxes in multi-person
shots no longer read as "backward". It remains a weak heuristic — B3 output
must be treated as low-certainty by reviewers.

## mediapipe-headpose-v1 (opt-in, experimental)
`MediaPipeHeadPoseEstimator`: runs FaceLandmarker once per frame
(`set_frame`), matches faces to tracks by bbox containment/centroid,
decomposes the facial transformation matrix to camera-relative
yaw/pitch/roll (degrees, stored in `supporting_geometry`).

States emitted: `forward`, `left` (yaw ≤ −25°), `right` (yaw ≥ 25°),
`down` (pitch ≤ −20°), `uncertain` (face <40px wide or no pose matrix),
`unavailable` (model missing/API failure/no face matched).
**`backward` is never emitted** — a front face landmarker cannot defensibly
distinguish it. Head direction is not eye gaze; neither is proof of anything
beyond observed head movement, and temporal rules still require sustained
supporting observations before any B-code fires.

Enable recorded mode only: set `ORIENTATION_METHOD_VERSION=mediapipe-headpose-v1`
and provide the model (`MEDIAPIPE_FACE_MODEL_PATH` or
`ai-service/models/face_landmarker.task`). Live mode still constructs
`geometric-v1` (noted limitation). Feasibility evidence:
MEDIAPIPE_FEASIBILITY.md (faces found in only 6.7% of sampled frames at
classroom distance on current footage).
