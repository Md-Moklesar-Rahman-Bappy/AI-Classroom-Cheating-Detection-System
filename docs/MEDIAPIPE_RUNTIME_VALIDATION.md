# MediaPipe Head-Pose Runtime Validation

Real-runtime validation of the MediaPipe Face Landmarker integration on
authorized recorded footage, performed 2026-12-10 on top of hotfix
`178878d6`. This supersedes the synthetic-only numbers in
`docs/HEAD_POSE_RUNTIME_REPORT.md` (which remain unit-level evidence).
No precision/recall/F1/accuracy is reported anywhere below: there is no
labeled ground truth, so every event count is a system output, not a
correctness claim.

## Environment

| Item | Value |
|---|---|
| Python | 3.14.0 |
| mediapipe | 1.0.1 (installed; validated as compatible) |
| opencv-contrib-python | 5.0.0 |
| Device | CPU (XNNPACK delegate) |

`requirements.txt` (root and `ai-service/`) now pins `mediapipe>=1.0.1,<2.0.0`.

## Official model provisioning

- **Model**: Face Landmarker bundle, float16 —
  `face_landmarker/face_landmarker/float16/1/face_landmarker.task` from
  Google's official `mediapipe-models` GCS bucket
  (generation `1683136941916318`, created 2023-05-03). This is the model
  bundle linked from Google's Face Landmarker documentation
  (`ai.google.dev/edge/mediapipe/solutions/vision/face_landmarker`).
- **Size**: 3,758,596 bytes
- **MD5**: `b0e7274907a1644404fef66b28dd6d85` — matches the GCS object
  `md5Hash` (`sOcnSQehZEQE/vZrKN1thQ==`) exactly.
- **SHA-256**: `64184e229b263107bc2b804c6625db1341ff2bb731874b0bcc2fe6544e0bc9ff`
- **Cross-check**: byte-identical to the `litert-community/MediaPipe-FaceLandmarker`
  copy linked from the same Google documentation (same size and SHA-256).
- **Location**: `ai-service/models/face_landmarker.task`. Weights are
  gitignored (`*.task` and `/ai-service/models/*.task`); only
  `ai-service/models/.gitkeep` is committed so fresh clones have the directory.
- **Provisioning**: `python -m scripts.provision_mediapipe_model`
  (from `ai-service/`) downloads over HTTPS from the allowlisted Google
  host only, verifies size+MD5+SHA-256 before an atomic move, and supports
  `--check-only` and `--force`. Both paths were exercised end-to-end,
  including a forced re-download.
- **Configuration**: `MEDIAPIPE_FACE_MODEL_PATH` is set in the local
  (gitignored) `ai-service/.env`; `ai-service/.env.example` documents the
  relative form `models/face_landmarker.task`. Resolution order stays
  explicit arg > env > `ai-service/models/face_landmarker.task` > `%TEMP%`.
  Verified: `Settings` → factory → estimator reports
  `mediapipe_available=True` with the provisioned file. With no model,
  the estimator still auto-detects the bundled path, and with a bogus path
  it reports `unavailable`/`model_missing` (covered by tests).

## Model loading

`MediaPipeHeadPoseEstimator` loads successfully under mediapipe 1.0.1
(`available=True`, no init error). The installed result object exposes
`face_landmarks` and `facial_transformation_matrixes`; parsing was hardened
to also accept the `..._matrices` spelling and to log detect failures once
instead of silently returning "no faces" (a Tasks-API break would
otherwise be indistinguishable from an empty classroom).

Blank frame smoke: 0 faces, first-call inference ≈11 ms.

## Landmarker-only measurements (no YOLO/tracker)

Tool: `scripts.mediapipe_feasibility` plus equivalent estimator sampling
(lines are 640×360 pipeline resizes unless marked native).

Classroom video (`1f675a…mp4`, 1280×720, 29.97 fps, 13,886 frames),
first 120 frames: 0% frames with a face, 3.22 ms/frame mean — the opening
scene shows students from behind at desks.

Dense 300-frame windows at 640×360:

| Window (source frame) | Scene | Frames with face |
|---|---|---|
| 0 | students at desks (backs/profile) | 0/300 |
| 4800 | teacher facing camera | 167/300 (55.7%) |
| 8700 | desk work | 2/300 |

Native-resolution sampling of the whole classroom video (every 15th
frame, 926 sampled): **32/926 frames (3.5%) contain a detected face**.
First-face discrete states in that sample: forward 14, right 9, down 7,
left 2 (thresholds yaw ±25°, pitch-down 20°).

Portrait close-up (`c7120a…mp4`, 478×850, 196 frames) at native
resolution: **196/196 frames with a face**, 478 landmarks, face width
≈230–245 px. Yaw range −32.6°…−0.5° (median −7.6°), pitch range
−0.6°…16.7° (median 10.3°); discrete states: forward 176, left 20
(one sustained yaw ≤ −25° excursion), right/down 0. This is actual
landmarker behavior on a facing-camera subject; whether that excursion
was a deliberate head turn is unknown (no ground truth).

## Full-pipeline probe (YOLO + tracker + estimator + temporal engine)

Tool: `scripts.head_pose_runtime_probe` (now with `--start-frame` segment
seeking and a per-track fallback so `geometric-v1` can be probed — it
previously crashed on the missing `estimate_for_tracks`). Both methods
were run on identical segments; track/observation counts matched exactly,
confirming determinism of detection+tracking across methods.

Classroom segment @ source frame 4800, 300 processed frames
(every 3rd), 735 observations, 16 distinct track ids:

| Metric | hybrid-v1 (MediaPipe provisioned) | geometric-v1 |
|---|---|---|
| Face ROI detected | 69 (9.39%) | 0 |
| Haar ROI detected | 0 | 0 |
| Geometric-estimate ROI | 666 | 735 |
| ROI detection rate | **0.0939** | 0.0000 |
| Valid orientation obs. | 69 (**9.39%**) | 681 (92.65%)* |
| Insufficient obs. | 666 | 54 |
| B1 / B2 / B3 | 0 / **1** / 0 | 0 / 0 / 0 |
| Processing FPS | 15.01 | 26.35 |
| Mean latency | 57.6 ms | 30.5 ms |
| P95 latency | 80.9 ms | 31.2 ms |

\* geometric-v1 "valid" means a centroid-derived state at medium/high
quality with an *unvalidated* estimated ROI. It measures person-centroid
movement, not head orientation, and produced no B1/B2/B3 on this segment.

Portrait close-up, 180 processed frames (every 1st), 56 observations —
through the production 640×360 resize:

| Metric | hybrid-v1 | geometric-v1 |
|---|---|---|
| ROI detection rate | 0.0357 (2/56) | 0.0000 |
| Valid orientation rate | 0.0357 (2/56) | 0.9643 (54/56)* |
| B1 / B2 / B3 | 0 / 0 / 0 | 0 / 0 / 0 |
| Processing FPS | 15.12 | 22.69 |
| Mean / p95 latency | 64.1 / 89.9 ms | 42.0 / 60.8 ms |

## Limitations found by this validation (measured, not assumed)

1. **Camera angle dominates availability.** On wide classroom footage
   showing backs of heads, a frontal face landmarker finds a face in only
   ~3.5% of sampled native frames. Hybrid B1/B2 therefore rarely fires on
   such angles — correctly so (no direction is guessed), but operators
   must not expect directional events from a rear-facing camera.
2. **Portrait sources are broken by the fixed 640×360 resize.** The
   pipeline squashes portrait frames to landscape; the landmarker then
   finds 0 faces (vs 196/196 native) and YOLO person detection becomes
   intermittent. A letterbox resize is the proper fix; it is out of scope
   here and recorded as future work.
3. **No Haar fallback while MediaPipe is available.** Per-frame face
   sourcing is MediaPipe-only when provisioned (`detected_haar = 0` in
   every probe); unmatched tracks fall back to the unvalidated geometric
   estimate with `uncertain` state.
4. **B3 never comes from MediaPipe** (by design: a front-facing
   landmarker cannot defensibly claim "backward"). Geometric-v1's aspect
   proxy remains the only backward source and is movement-gated.
5. **Yaw/pitch sign conventions are as coded** (yaw ≤ −25° → left,
   pitch ≤ −20° → down) and were not validated against labeled head turns.
6. **Latency headroom**: hybrid pipeline ≈15 FPS processing on this
   CPU-only host (YOLO included); landmarker alone ≈3–10 ms/frame
   depending on resolution and face presence.
7. **Test-suite process isolation**: `test_live.py` +
   `test_live_finally_fix.py` in a single process hangs on the last test
   (`test_stop_during_reconnect_via_api`) on this host. Verified
   pre-existing (identical hang with MediaPipe disabled; each file passes
   alone). Run live tests per-file.

## Uncertain/unavailable preservation

Missing model → `unavailable`/`model_missing`; no face matched →
`uncertain` with estimated (unvalidated) ROI; Haar face → `uncertain`
(`haar_*_roi_no_yaw_pitch`); MediaPipe face without pose matrix or below
24 px width → `uncertain`/`face_too_small_or_no_pose_matrix`. No path
fabricates a direction. Regression coverage:
`tests/test_mediapipe_runtime_validation.py` (13 tests).

## Verification performed

- Python: **237 passed** across all 26 test files, run in batches
  (66 orientation/head-pose incl. 13 new · 17 api/config/cli · 27
  recorded/jobs · 106 remaining regressions · 16 live · 5 live-finally).
  A single monolithic run exceeds this host's limits (pre-existing), and
  the two live files must run per-file (limitation 7). No test skipped
  for slowness; real-model tests run (not skipped) on this host because
  the model is provisioned, and skip cleanly where it is not.
- Ruff: clean on `app/ scripts/ tests/`. Black: clean (92 files).
- Provisioning script: `--check-only` and `--force` re-download both
  verified against the pinned checksums.
