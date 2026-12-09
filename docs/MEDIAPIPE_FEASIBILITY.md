# MediaPipe Feasibility (measured 2026-12-09)

Experiment: `ai-service/scripts/mediapipe_feasibility.py` on an existing
locally-stored authorized video (not committed). Model file
`face_landmarker.task` was fetched to the machine temp dir for the
experiment only; it is **not** added to the repository (`.gitignore`d).

| Check | Result |
|---|---|
| Python | 3.14.0 |
| mediapipe | 1.0.1 (Tasks API `vision.FaceLandmarker`) |
| API compatibility | OK — `output_facial_transformation_matrixes=True`, CPU XNNPACK delegate |
| Blank 640×360 frame | ~16.5 ms, 0 faces (correct) |
| Real footage, first 60 consecutive frames (640×360 CPU) | mean 17.5 ms/frame, max 30.0 ms |
| Frames with ≥1 face | **6.7%** (max 1 face/frame) |

## Interpretation
The API works and latency is acceptable, but at classroom camera distance
faces are too small for reliable landmark detection on this footage.
MediaPipe therefore **cannot be the primary orientation method** for the
current camera setup. It is implemented opt-in as `mediapipe-headpose-v1`
(see HEAD_POSE_METHOD.md) and stays off by default; `geometric-v1` remains
the selectable baseline. No accuracy claim is made for either method —
there is no labeled ground truth in the repository.

Re-run: `python ai-service/scripts/mediapipe_feasibility.py --video <path>`
(model via `--model`, `$MEDIAPIPE_FACE_MODEL_PATH`, `ai-service/models/`, or `%TEMP%`).
License: MediaPipe is Apache-2.0; the face landmarker model terms apply to
the model file itself, another reason it is not vendored in Git.
