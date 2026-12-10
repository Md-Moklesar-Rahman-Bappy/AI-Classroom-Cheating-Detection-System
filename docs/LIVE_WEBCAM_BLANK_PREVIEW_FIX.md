# Live Webcam Blank Preview Fix

Date: 2026-12-10
Component: AI Classroom Cheating Detection System (Laravel 12 dashboard, FastAPI AI service, OpenCV, YOLO11n)

## Symptom

Live Monitoring appeared to start successfully:

- Session Started
- Connection: Connected
- Monitoring: Monitoring

But the preview was completely black, Processing FPS / Alert Latency / Last Frame were
unavailable, no detection boxes appeared, and no events appeared.
A previous Windows error `CameraReservedByAnotherApp` had also been observed.

## Root cause (layered — the detector was not the primary fault)

1. **Laravel MJPEG proxy buffered an infinite stream (primary blank-preview cause).**
   `AiServiceClient::proxyLivePreview()` called `$response->body()` on a
   `multipart/x-mixed-replace` stream that never ends, using the 10 s JSON timeout and
   retry policy. The browser therefore never received MPJPEG parts as they were
   produced. HTTP 200 alone was never proof of preview frames.

2. **FastAPI emitted empty placeholder JPEGs.**
   When no frame arrived within 5 s, `mjpeg_gen()` yielded `\xff\xd8\xff\xd9` (an empty
   JPEG) every 0.5 s forever. Browsers render that as a successfully loaded black image,
   hiding the real problem and defeating the `<img onerror>` fallback.

3. **Session reported Connected/Monitoring/Healthy before the camera opened.**
   `start_session()` set `state=monitoring` at thread spawn and `_run_live()` set
   `connected`/`healthy` *before* `source.open()` succeeded. Health therefore reported
   a live-looking session even when the camera never opened or produced frames.
   A capture thread blocked in `cap.read()` also froze state forever: no new frames,
   but health stayed `healthy`.

4. **Webcam capture used the OpenCV default backend with no verification.**
   `WebcamInput` used `cv2.VideoCapture(index)` (MSMF on Windows here), never verified
   that a *valid frame* could be read, stopped the whole stream on the first transient
   failed read, silently mapped non-numeric identifiers to index 0, and recorded no
   backend, frame counters, or safe error codes. A camera reserved by another app can
   open successfully yet deliver no frames — indistinguishable in the old code.

5. **Stop did not reliably release the camera.**
   `stop_token` cannot interrupt a blocked `cap.read()`. A stuck thread kept the
   single-source semaphore and the camera handle, so the next start either blocked on
   the semaphore (looking like "monitoring" with no frames) or failed with a
   camera-reserved error. Reconnect sleeps also used `time.sleep()`, ignoring stop.

6. **Dashboard hardcoded the misleading status.**
   `live/show.blade.php` shipped static "connected" / "monitoring" badges, a hardcoded
   92% progress bar, and a polling script that swallowed fetch errors and only copied
   `health` into the connection badge. It never read `state`, frame counters, or
   last-frame age.

## Camera capture fix (`ai-service/app/inputs/webcam.py`)

- Windows backend order: `CAP_DSHOW` → `CAP_MSMF` → `CAP_ANY` (other platforms: `CAP_ANY`).
  `CAP_PROP_BUFFERSIZE=1` is set after open.
- An backend is accepted only after a *probe read returns a valid frame*
  (ndarray, 3-channel, non-empty). The probed frame is yielded first.
- Safe error codes via `CameraOpenError` (a `ValueError` subclass):
  - `camera_invalid_index` — negative/non-integer index (also rejected earlier by
    `CameraSourceConfig.validate()` and Laravel validation, surfaced as 422).
  - `camera_busy` — no backend opened (in use by another app, or unavailable).
  - `camera_unavailable` — capture factory itself failed for every backend.
  - `camera_no_frames` — a backend opened but delivered no valid frame
    (classic reserved-by-another-app behaviour on Windows).
- Transient read failures are tolerated (default 30 consecutive failures before EOF);
  frame timestamps use real monotonic elapsed time, not `frame_index / nominal_fps`.
- `close()` is idempotent, thread-safe, and callable from the stop path to release
  the handle and unblock the capture loop. Duplicate opens on one instance release
  the previous handle first. The single-source semaphore in the session layer still
  enforces one live source.

### Actual camera probe on the All-in-One PC (2026-12-10, OpenCV 5.0.0)

| Backend | Index 0 | Index 1 |
| --- | --- | --- |
| CAP_DSHOW | opened, 3/3 reads OK, 640×480, ~1.6 s | not opened |
| CAP_MSMF | opened, 3/3 reads OK, 640×480, ~1.2 s | not opened |
| CAP_ANY (default) | opened as MSMF, 640×480, ~0.9 s | not opened |

So the camera/index 0 are functional; the failure was in session/preview plumbing
(and, when another app holds the camera, in the busy/no-frames paths above).

## Live session fix (`ai-service/app/live/session.py`, `app/api/live.py`)

- New honest states: session starts as `connecting`; `monitoring`/`healthy` are set
  only after the source opens, and FPS/latency/last-frame advance only from real
  captured/processed frames. `SourceState.connecting` was added.
- Diagnostics (no credentials, tokens, private paths, or frame data):
  `camera_opened`, `capture_loop_running` (alias `capture_running`),
  `frames_captured`, `frames_processed`, `last_frame_age_seconds`,
  `last_processed_age_seconds`, `last_frame_timestamp`, `preview_frames_emitted`,
  `processing_fps`, `preview_fps`, `inference_status`
  (`not_started`/`running`/`error`/`stopped`), `last_safe_error_code`
  (alias `safe_error_code`), `camera_backend`, `camera_index`, `started_at`,
  `stopped_at`, `thread_running`.
- `display_status` is derived, never merely "session exists":
  `session_created`, `camera_connecting`, `camera_active`, `frames_receiving`,
  `ai_processing`, `preview_unavailable`, `camera_busy`, `camera_disconnected`,
  `monitoring_stopped`.
- Processing FPS is windowed over recent processed-frame timestamps (not cumulative
  average since start, which hid stalls). Preview drops are counted in
  `metrics.dropped_frames`.
- Unexpected EOF from a live source (webcam/RTSP/HTTP) goes through bounded reconnect
  (`source_disconnected` / `camera_no_frames`); reconnect waits are interruptible via
  `stop_token.wait()`. Stop joins briefly, then closes the active source to unblock
  capture, then joins again; semaphore acquisition also polls the stop token, so a
  stopped session cannot zombie-hold the single-source slot.
- Detector/encode failures set `inference_status=error` with a safe code instead of
  silently freezing or masquerading as healthy. Raw exception text is redacted
  (URL credentials and paths) before logging; clients only receive safe messages.
- MJPEG generator (`mjpeg_frames`) yields **only real JPEG parts** with
  `Content-Length`, increments `preview_frames_emitted` (and preview FPS timestamps)
  per emitted part, ends on stop/failure, and never emits placeholder frames.
  Preview is allowed while `connecting` so the browser waits for the first real
  part instead of erroring. `Content-Type: multipart/x-mixed-replace; boundary=frame`
  with `Cache-Control: no-cache, no-store` and `X-Accel-Buffering: no`.

## Laravel dashboard fix

- `AiServiceClient::proxyLivePreview()` now streams chunk-by-chunk
  (`stream=true`, no total/read timeout, no retry, `response()->stream(...)`,
  flush per chunk, stop on `connection_aborted()`) instead of buffering with `body()`.
  Upstream 401/404/409/422 are mapped through; anything else becomes 503.
- `LiveController` validates UUIDs on health/events/preview (422) and rejects
  non-numeric webcam identifiers at start.
- `live/show.blade.php`: no hardcoded Connected/Monitoring/92%. Initial badges say
  "Checking…". Polling derives the nine display states above, shows
  Processing FPS / Processing Latency / Alert Latency / Last Frame (with age) /
  frame counters / camera backend as **Unavailable** until real values exist, shows
  the safe error code, and drives the preview overlay from whether
  `preview_frames_emitted` actually advances. Recovery instructions per state
  (close other camera apps, stop/wait/start, check index 0, check AI service).
- On stop, live metrics/events are synced into the local job
  (`LiveSessionSyncService`), and live jobs/reports show Monitoring + real synced
  counters instead of invented 0% progress. Recorded-video reports are unchanged.

## Actual runtime validation (All-in-One PC webcam, final code, 2026-12-10)

Live session `1516a9b8-fce8-4227-aad2-bbaa8d637449`, webcam index 0, backend **DSHOW**:

```
t+2s  state=connecting       display=camera_connecting  captured=0  processed=0
t+4s  state=monitoring       display=frames_receiving   captured=1  processed=0
t+6s  state=monitoring       display=ai_processing      captured=20 processed=19 processing_fps=4.77 latency_ms=61.1
t+8s  state=monitoring       display=ai_processing      captured=50 processed=49 processing_fps=8.32 latency_ms=80.6 last_frame_age=0.008s
MJPEG content_type=multipart/x-mixed-replace; boundary=frame
      first chunk 4308 bytes, part Content-Length 4247, JPEG SOI/JFIF present
events total=0
stop 200 -> state=stopped, display=monitoring_stopped, camera_opened=false,
            capture_loop_running=false, thread_running=false
reopen after stop: opened=true backend=DSHOW frame_shape=[480,640,3]
```

- Frames captured: yes (50 in ~8 s of processing window).
- Frames processed: yes (50 processed by stop).
- MJPEG preview: real JPEG parts emitted by the FastAPI endpoint; Laravel proxy is
  covered by a streamed-content feature test (a logged-in browser session was not
  driven automatically).
- Processing FPS: 4.8–8.4 (windowed, rising as the window fills); latency ~60–81 ms.
- Last frame timestamp/age: updating (age < 0.05 s while running).
- Person detection / Track ID: **not observed in this validation** — a direct
  detector run on a live 640×480 frame returned `[]` (no person in frame at that
  moment) and the live events list was empty. The YOLO11n detector loads and runs
  on live frames (latency above); do not treat this validation as a person-detection
  pass. Re-validate with a person in front of the camera.
- Stop releases camera: proven by immediate DSHOW reopen + frame read.

## Tests

Python (ai-service):

- `tests/test_live_monitoring_hotfix.py` — 12 passed: camera busy, camera
  unavailable, invalid index (unit + config), opens-without-frames, successful
  capture + transient-failure recovery, health counters (real values only,
  zero-frame honesty), MJPEG real-parts-only, preview auth/content-type/real JPEG
  through the endpoint, display-status derivation, stop/cleanup, capture-loop-stops
  on source EOF, reconnecting state.
- `tests/test_live.py` — 16 passed (existing start/stop/health/events/duplicate/
  unauthorized/repeated-stop suite).
- `tests/test_live_finally_fix.py` — 5 passed (assertion made robust to the honest
  `connecting` state and to slow orientation-estimator startup; cleanup now happens
  before assertions so a failure cannot leak a semaphore-holding thread).
- `tests/test_inputs.py`, `tests/test_detector.py` — 8 passed.
- `ruff check` on all changed Python files — clean.

Laravel (dashboard):

- `tests/Feature/LiveMonitoringHotfixTest.php` + `LiveModeTest.php` — 30 passed,
  including: MJPEG proxy streams real parts with correct content type, upstream
  409 mapping, health diagnostics passthrough, show-page honest initial state and
  error labels, live stop sync, live reports with synced metrics, recorded-report
  regression.
- Full Laravel suite — **293 passed (1198 assertions)**.

## Remaining limitations

- **Do not use the PHP built-in server (`php artisan serve` / `php -S`) for the
  live dashboard on Windows.** It is single-threaded: one MJPEG preview request
  occupies the server, so health polling from the same browser queues behind it.
  Use Apache (XAMPP :80/:443) for live monitoring.
- One shared preview queue serves all viewers of a session; multiple viewers steal
  frames from each other, and frames are dropped (counted) while nobody is watching.
- `camera_busy` vs `camera_unavailable` is a heuristic: no-backend-opened is reported
  as busy (the common AiO cause is another app), factory exceptions as unavailable.
  The safe error code plus the UI recovery text cover both.
- Releasing a `VideoCapture` from the stop thread while another thread is blocked in
  `read()` is best-effort on some drivers; stop still joins with timeouts and the
  semaphore is released by the capture thread only. If a driver hangs hard, restart
  the AI service.
- Person/track validation still needs a run with a person in front of the camera;
  the 2026-12-10 validation frame contained no detectable person (`events=[]`).

## Files changed

Python: `app/inputs/webcam.py`, `app/inputs/camera_config.py`,
`app/inputs/rtsp.py`, `app/live/session.py`, `app/api/live.py`,
tests `test_live_monitoring_hotfix.py`, `test_live_finally_fix.py`.
Laravel: `LiveController`, `AiServiceClient`, `LiveSessionSyncService`,
`AnalysisJob` model/helpers, `SyncAnalysisJob`, `AnalysisJobController`,
`ReportController`, live/analysis-jobs/reports views,
`tests/Feature/LiveMonitoringHotfixTest.php`.
