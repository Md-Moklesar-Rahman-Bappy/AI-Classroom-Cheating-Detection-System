# Live Inference Error Root Cause Fix

## Summary
Live webcam capture started successfully, but every frame failed during YOLO inference. The live session kept incrementing `frames_captured` while `frames_processed` stayed at `0`, no preview JPEG was generated, and the session reported `inference_error` / `preview_health=never_emitted`.

## Affected Session (reported)
- Session: `a56328c0-23b9-441b-b4cc-5a21b25834ae`
- Camera: DSHOW #0
- Frames captured: 1176
- Frames processed: 0
- Preview generated: 0
- Preview sequence: 0
- Preview clients: 0
- Processing FPS: unavailable
- Preview health: `never_emitted`
- Backend error: `inference_error`

## Exact Traceback (reproduced locally with the same Python environment)
Reproduction: load `UltralyticsDetector` with the configured `yolo11n.pt` and call `detect()` on a `640x480x3` uint8 BGR frame (same shape family as webcam frames).

```text
2026-12-16 10:59:27,454 INFO app.detection.yolo_detector Loaded model yolo11n.pt checksum=0ebbc80d4a7680d14987a577cd21342b65ecfd94632bd9a8da63ae6417644ee1
Traceback (most recent call last):
  File "C:\xampp\htdocs\ai_classroom_cheat_detection\ai-service\_tmp_repro.py", line 22, in <module>
    out = det.detect(frame)
  File "C:\xampp\htdocs\ai_classroom_cheat_detection\ai-service\app\detection\yolo_detector.py", line 63, in detect
    results = self.model.predict(
        frame, conf=self.conf, iou=self.iou, imgsz=self.imgsz, verbose=False
    )
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\ultralytics\engine\model.py", line 543, in predict
    return self.predictor.predict_cli(source=source) if is_cli else self.predictor(source=source, stream=stream)
                                                                    ~~~~~~~~~~~~~~^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\ultralytics\engine\predictor.py", line 241, in __call__
    return list(self.stream_inference(source, model, *args, **kwargs))  # merge list of Results into one
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\torch\utils\_contextlib.py", line 40, in generator_context
    response = gen.send(None)
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\ultralytics\engine\predictor.py", line 344, in stream_inference
    self.model.warmup(im=im)
    ~~~~~~~~~~~~~~~~~^^^^^^^
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\ultralytics\nn\autobackend.py", line 321, in warmup
    import torchvision  # noqa (import here triggers torchvision NMS use in nms.py)
    ^^^^^^^^^^^^^^^^^^
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\torchvision\__init__.py", line 8, in <module>
    from torchvision import (
    ^^^^^^^^^^^^^^^^^^^^^^^^^
    ...<8 lines>...
    )  # usort:skip
    ^
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\torchvision\_meta_registrations.py", line 163, in <module>
    @torch.library.register_fake("torchvision::nms")
     ~~~~~~~~~~~~~~~~~~~~~~~~~~~^^^^^^^^^^^^^^^^^^^^
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\torch\library.py", line 1262, in register
    use_lib._register_fake(
    ~~~~~~~~~~~~~~~~~~~~~~^
        op_name, func, _stacklevel=stacklevel + 1, allow_override=allow_override
        ^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^
    )
    ^
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\torch\library.py", line 352, in _register_fake
    handle = entry.fake_impl.register(
        func_to_register, source, lib=self, allow_override=allow_override
    )
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\torch\_library\fake_impl.py", line 87, in register
    lib.impl(self.qualname, meta_kernel, "Meta", allow_override=allow_override)
    ~~~~~~~~^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^
  File "C:\Users\risin\AppData\Roaming\Python\Python314\site-packages\torch\library.py", line 493, in impl
    if torch._C._dispatch_has_kernel_for_dispatch_key(
       ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~^
        dispatcher_op_name, "CompositeImplicitAutograd"
        ^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^
    ):
    ^
RuntimeError: operator torchvision::nms does not exist
```

## Root Cause
The active Python environment has a broken/incompatible `torchvision` installation for the installed `torch` build:

- `torch==2.13.0+cpu`
- `torchvision==0.28.0+cpu` (binary import/registration is broken in this environment)
- `ultralytics==8.4.135`
- Python `3.14.3` (`C:\Python314\python.exe`)

Ultralytics `AutoBackend.warmup()` (non-end2end models) unconditionally imports `torchvision` to trigger torchvision NMS registration. On CPU PT inference the actual warmup forward/NMS block is guarded and would not run, but the unconditional import still executes. Because `torchvision` import fails with `RuntimeError: operator torchvision::nms does not exist`, every `detector.detect()` call fails before returning detections.

The live loop caught this exception, marked the session `inference_error`, logged only the error type (no traceback), and continued. Capture kept incrementing, but processing/preview never advanced.

Evidence the environment changed from the previously healthy process: `ai-service/uvicorn_final_err.log` shows the earlier running uvicorn process (started 2026-12-15 14:22:32 in the same Python 3.14 path) successfully processed live/recorded sessions after startup (e.g. live `f6187dec... fps=4.3 captured=30 processed=30`, and earlier sessions with processed=captured). A fresh Python process in the current environment fails before first inference.

## Exact Failing Stage
- **Stage:** YOLO detector inference warmup (Ultralytics backend warmup) -> `detector.detect()` throws on every frame.
- **Upstream stages OK:** camera capture/open, frame read, frame validation.
- **Downstream stages never reached:** tracking, orientation, temporal rules, annotation, preview JPEG encode/publish.

## Fix (minimal, verified)
1. **`ai-service/app/detection/yolo_detector.py`**
   - Added `_patch_ultralytics_warmup_for_broken_torchvision()` and applied it during detector load.
   - The wrapper preserves normal warmup behavior. It only falls back when warmup fails due to the known broken-torchvision import (`torchvision` / `nms does not exist`).
   - This avoids the broken optional torchvision import path while keeping YOLO inference active. It does not disable detection, tracking, or rules.

2. **`ai-service/app/live/session.py`**
   - Added stage-specific diagnostics fields: `capture_status`, `preprocessing_status`, `detector_status`, `tracking_status`, `orientation_status`, `annotation_status`, `preview_status` (exposed in diagnostics snapshot; no secrets/frames/tracebacks).
   - Switched detection/preview/source-error logging to `logger.exception(...)` so protected backend logs capture the real traceback for future diagnosis.
   - Reset new stage fields on session start.

3. **`ai-service/tests/test_detector.py`**
   - Added regression test: detector inference succeeds on CPU when Ultralytics warmup raises the broken-torchvision `RuntimeError`.
   - Added safety test: unrelated `RuntimeError`s are not swallowed.

## Files Changed
- `ai-service/app/detection/yolo_detector.py`
- `ai-service/app/live/session.py`
- `ai-service/tests/test_detector.py`
- `docs/LIVE_INFERENCE_ERROR_ROOT_CAUSE_FIX.md` (this report)

## Before / After (runtime)
### Before (reported)
- Frames captured: 1176
- Frames processed: 0
- Preview generated: 0
- Preview sequence: 0
- Processing FPS: unavailable
- Preview health: `never_emitted`
- Backend error: `inference_error`

### After (real laptop webcam validation, local API/session manager, DSHOW index 0)
Cycle 1 (8s window):
- `state=monitoring`
- `frames_captured=25`
- `frames_processed=24`
- `processing_fps=5.39`
- `preview_frames_generated=24`
- `preview_frame_sequence=24`
- `preview_jpeg_bytes=6696` (latest frame buffer)
- `person_detections=13`, `frames_with_person=13`
- `detector_status=ok`, `capture_status=ok`, `preview_status=ok`, `inference_status=running`
- `last_safe_error_code=null`
- stop result: `stopped_state=stopped`, `capture_running_after_stop=False`, `thread_running_after_stop=False`

Cycle 2 (5s window, restart):
- `state_before_stop=ai_processing`
- `frames_captured=6`
- `frames_processed=5`
- `preview_frame_sequence=5`
- `processing_fps=2.80`
- `preview_jpeg_bytes=3828`
- `last_safe_error_code=null`
- stop result: `stopped_state=stopped`, `capture_running_after_stop=False`

## Tests / Checks
- `cd ai-service; python -m pytest tests/test_detector.py -q` => **6 passed**
- `cd ai-service; python -m pytest tests/test_live_monitoring_hotfix.py -q` => **16 passed**
- `cd ai-service; python -m pytest tests/test_live_preview_stability.py -q` => **8 passed**
- `cd ai-service; python -m pytest tests/test_live_stop_events_evidence.py -q` => **3 passed**
- `cd ai-service; python -m pytest tests/test_live_finally_fix.py -q` => **5 passed** (1 existing StarletteDeprecationWarning)
- `cd ai-service; python -m pytest tests/test_live.py -q` => **16 passed** (1 existing StarletteDeprecationWarning)
- `cd ai-service; python -m ruff check app/detection/yolo_detector.py app/live/session.py tests/test_detector.py` => **All checks passed**
- `cd ai-service; python -m ruff format --check app/detection/yolo_detector.py app/live/session.py tests/test_detector.py` => **3 files already formatted**
- `cd ai-service; python -m black --check app/detection/yolo_detector.py app/live/session.py tests/test_detector.py` => **FAILED to run in this env** (`ImportError: DLL load failed while importing pytokens: An Application Control policy has blocked this file`; Black tooling is broken on this machine/Python 3.14 install, not a code formatting failure)
- `cd dashboard; php vendor/bin/pint --test` => **FAIL (pre-existing, unrelated)**: `tests/Feature/LoginProtectionTest.php` (`fully_qualified_strict_types`) — not modified.
- `cd dashboard; npm run build` => **PASS** (`✓ built in 15.50s`)
- `cd dashboard; php artisan test --compact` => **PASS** (`Tests: 380 passed (1658 assertions)`)

## Remaining Limitations / Notes
- The underlying environment still contains a broken `torchvision==0.28.0+cpu` / `torch==2.13.0+cpu` pairing (importing `torchvision` directly crashes). The detector now safely bypasses the broken Ultralytics warmup import on CPU, but the package mismatch should be repaired in the Python environment when convenient (install a compatible torch/torchvision pair for Python 3.14, or use the project's known-good environment). I did not reinstall packages because the prompt required identifying a real issue first and avoiding blind reinstalls.
- Real webcam validation was performed through the actual live session pipeline (real DSHOW webcam, real YOLO, real MediaPipe, real preview encoding) and confirmed processing/preview/detection/stop/restart. I did not automate a browser UI screenshot; browser rendering uses the same preview endpoints/buffer that now receive generated frames.
- Existing unrelated local changes were preserved (`AI_Classroom_Cheating_Detection_System_Complete_Documentation_v2.docx`, and pre-existing Pint issue in `tests/Feature/LoginProtectionTest.php`).
