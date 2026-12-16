# Torch/Torchvision Compatibility Validation

**Date:** 2026-12-16  
**Baseline:** main / dcec9ad093ac3c8a9d186cc4c7f401c453749976  
**Scope:** Read-only diagnosis + isolated venv probe. No package reinstall performed in the working environment.

## Current working environment (recorded)

| Component | Value |
|---|---|
| Python executable | C:\Python314\python.exe |
| Python version | 3.14.3 |
| torch | 2.13.0+cpu |
| torchvision | 0.28.0+cpu |
| ultralytics | 8.4.135 |
| opencv-python / cv2 | 5.0.0.93 / 5.0.0 |
| mediapipe | 1.0.1 |
| numpy | 2.4.6 |
| YOLO model | i-service/yolo11n.pt (present, checksum 0ebbc80d4a7680d14987a577cd21342b65ecfd94632bd9a8da63ae6417644ee1) |
| MediaPipe model | i-service/models/face_landmarker.task (present) |

## Observed failure (actual)

Importing torchvision in this environment fails:
`	ext
import torchvision
...
RuntimeError: operator torchvision::nms does not exist
`

Reproduced YOLO failure before workaround (same env): UltralyticsDetector.detect() on a 640x480 uint8 frame failed during AutoBackend.warmup() when ultralytics imported torchvision (ultralytics/nn/autobackend.py line 321) -> torchvision registration crashed. Full traceback in docs/LIVE_INFERENCE_ERROR_ROOT_CAUSE_FIX.md.

## Version pairing note
- Nominal pairing appears aligned by PyTorch convention (torch 2.13 -> torchvision 0.28). The failure is a broken/binary-incompatible runtime registration in this environment (operator missing), not an obviously wrong version number.
- Environment is also mixed historically (older logs show C:\Users\risin\AppData\Local\Programs\Python\Python314; current service uses C:\Python314\python.exe with user-site packages). This increases risk of ABI/package mismatch.

## Existing workaround (active, verified)
- Code workaround in i-service/app/detection/yolo_detector.py wraps Ultralytics warmup and only bypasses the known broken-torchvision import case on CPU. YOLO inference then succeeds.
- Verified after fix: detector test passes; real webcam live session processes frames and generates preview (see browser/live validation doc).
- Workaround is not removed.

## Isolated environment probe (no working-env modification)

Created isolated venv: C:\Users\risin\AppData\Local\Temp\opencode\torchcompat-venv (Python 3.14.3, no system site packages).
- import torch => ModuleNotFoundError (clean venv, as expected).
- No local torch/torchvision wheel cache found (pip cache list torch/torchvision empty).
- Did **not** download/install packages (no approved package source/wheel cache; instruction forbids blind reinstall).

## Compatibility determination
- **Official compatible pair for this exact env:** NOT CONFIRMED by installation test (blocked by no local wheels/network install in this constrained run).
- **Working env status:** BROKEN for raw 	orchvision import; WORKING for YOLO inference with targeted CPU warmup workaround.
- **Recommended safe next step (not executed):** in isolated venv, install an official CPU wheel pair from PyTorch index matching Python 3.14 (or a supported Python version per PyTorch support matrix if 3.14 wheels are not supported), then verify import torchvision; torchvision.ops.nms(...); ultralytics YOLO inference on yolo11n.pt; mediapipe; opencv. Only migrate after passing. If PyTorch does not officially support Python 3.14 for the needed torch/torchvision pair, document and migrate to a supported Python (e.g. 3.12) in a new venv.

## Comparison (current workaround vs isolated compatible env)

| Metric | Current env + workaround | Isolated compatible env |
|---|---|---|
| Model loading | PASS (yolo11n.pt loads) | NOT TESTED (blocked - no install) |
| YOLO inference | PASS (real webcam frames processed) | NOT TESTED |
| Processing FPS (real webcam) | 4.66 / 7.18 FPS observed | NOT TESTED |
| Latency | ~101ms inference latency observed in health snapshot | NOT TESTED |
| Memory/CPU | NOT MEASURED (no benchmark harness run) | NOT TESTED |
| Import errors | torchvision import broken; YOLO path mitigated | NOT TESTED |
| Stability | Two start/stop cycles passed after fix | NOT TESTED |

## Result
**PARTIAL / BLOCKED**. Root cause and working mitigation verified; permanent package-level compatibility fix not installed/validated because no local wheels and reinstall is disallowed without controlled source.
