# Live Webcam Runtime Validation — 2026-12-13

Runtime evidence collected on the All-in-One host during the master audit. Complements (does not replace) `docs/LIVE_MONITORING_RUNTIME_VALIDATION.md` (2026-12-10). All numbers below are from this host's runs on 2026-12-13; nothing is extrapolated.

## Environment

- AI service: single uvicorn instance on `127.0.0.1:8001` (health `status=ok, model_loaded=true, version=0.4.0`).
- Laravel: one `artisan serve` on `127.0.0.1:8000` + one `queue:work`, restarted mid-audit (see pitfall note below).
- Webcam: DSHOW index 0, 640×480 frames delivered by the driver.
- **Scene caveat:** frames captured during these probes were near-black (pixel mean ≈ 7/255 per channel, max 19, uniform across quadrants — lens covered, privacy shutter closed, or unlit room). The pipeline therefore exercised capture, transport and inference on real frames but **no person/face was present**, so detection accuracy on a subject was **NOT TESTED** in this pass. Zero detections below are a property of the scene, not evidence of model failure.

## Mystery session resolution (job 24 / `f4ea3801-c802-43b9-9ee4-b8a4b0423f2f`)

At audit start this session was actively monitoring (state `monitoring`, health `healthy`, 1,341 frames captured at first probe) with local job 24 `processing/monitoring`, started 11:28:04 local via a Laravel `live_start` audit event. The starter could not be attributed from available logs. It was stopped **through Laravel** (`POST /live/{id}/stop` as seeded admin):

- AI health after stop: `state=stopped`, `display_status=monitoring_stopped`, `camera_opened=false`, `thread_running=false`, `inference_status=stopped`.
- DB job 24: `status=cancelled`, `remote_status=stopped`, `completed_at=2026-12-13 05:30:25` (UTC).
- Synced metadata (matching AI counters exactly): frames_captured=1515, frames_processed=1515, processing_fps≈8.43, preview_fps≈2.18, latency≈74.0 ms, duration≈141.4 s, `camera_backend=DSHOW`, `display_status=monitoring_stopped`; a `ProcessingMetric` row was imported; `liveReportData()` returned `monitoring_status=Stopped` with no unavailable reason.
- Jobs 23 and 24 were soft-deleted minutes later (11:30:57 / 11:31:00 local, `deleted_at` set; recoverable from Trash). This audit did not delete them.

## Repeated Laravel start/stop cycles (jobs 25 and 26)

Two consecutive full cycles driven over HTTP (login → `POST /live/start` webcam `0` → health → preview → `POST /live/{id}/stop`), each ~5–9 s of monitoring:

| Job | Session | Health during run | Preview via Laravel proxy | After stop (DB) |
|---|---|---|---|---|
| 25 | `faecbbed-…` | 200, `monitoring`, `ai_processing`, 31 captured / 31 processed @3 s | 200, `multipart/x-mixed-replace; boundary=frame`, JFIF bytes, `Content-Length` present | `cancelled/stopped`, synced |
| 26 | `dd5aae19-…` | 200, `monitoring`, `ai_processing`, 35 captured / 34 processed @3 s | same as above | `cancelled/stopped`; synced: 54/54 frames, ≈13.92 processing FPS, ≈28.9 ms latency, duration ≈5.26 s, `Webcam #0` |

Direct-API recovery start after releasing a held camera also worked (46 captured / 45 processed, ≈13.8 processing FPS in 4 s) and stopped cleanly — the single-source slot was not leaked.

## Camera-busy scenario — NOT REPRODUCED on this driver

A holder process opened webcam 0 via DSHOW and read frames; the AI service was then asked to start `webcam 0`. Contrary to an exclusive-lock expectation, the second open **succeeded**: the session reached `monitoring/ai_processing` and captured frames, albeit slowly (13 captured over ~15 s vs ~14 FPS uncontended). Conclusion: this host's DSHOW driver permits concurrent opens with degraded throughput, so the `camera_busy` safe-error path could not be runtime-reproduced here (it remains covered by unit tests in `test_live_monitoring_hotfix.py`). Do not generalise either way to other hosts/apps (browsers/Teams may still contend differently).

## Letterbox + MediaPipe/YOLO on real frames

Using the real webcam frames above (640×480):

- `letterbox_params(640×480) = (scale 0.75, pad_x 80, pad_y 0, 480×360)`; portrait `(480×640) = (0.5625, 185, 0, 270×360)` — geometry as designed; preprocessed output is 640×360×3.
- YOLO11n `detect()` ran on raw, letterboxed and old-squished variants: **0 detections in all three** (empty/black scene), letterboxed 79 ms / squished 53 ms after warm-up.
- MediaPipe availability: `mediapipe_available=True`; `detect_faces()` executed on real frames (4–14 ms) returning 0 faces; `estimate_for_tracks()` correctly returned `uncertain/low` with `no_face_matched_to_track` on both raw and letterboxed frames. The landmark/pose path with an actual subject remains **NOT TESTED** on this pass (no subject in frame).

## Reconciliation endpoint on the running server

`GET /api/v1/jobs/by-correlation/{unknown-uuid}` on the live uvicorn instance returned `404 {"detail":"Job not found"}` — the new endpoint is active in the running process (not just in tests), and absence is definitive for the Laravel reconciler.

## Reports `0%` investigation

Refined search of `/reports`, `/analysis-jobs`, `/dashboard` HTML: **zero** standalone `>0%<` labels and zero `width:0%` bars. All raw `0%` substring hits are inside CSS or `width: 100%`. Live rows display Monitoring/Stopped as designed; no regression.

## Operational pitfalls encountered

- **Duplicate dev servers:** two `artisan serve` trees were bound to :8000 simultaneously and requests intermittently hung (single-threaded `php -S` + a long-lived MJPEG stream). Restarted as exactly one serve + one worker. Do not run two.
- The restarted serve later died once with `^C` in its log (external stop); restarted again and re-verified. Long-running `php -S` workers also serve stale classes under XAMPP OPcache (`validate_timestamps=Off`) — restart after code changes.
- Client disconnects from the MJPEG proxy log `Unable to read from stream` at ERROR level (Guzzle) even though the stop path is handled; cosmetic log noise, noted in the security audit residual risks.

## Not covered by this pass

Human-observed browser preview through Apache on the production host; any subject-present detection/pose accuracy; RTSP/EZVIZ devices; exclusive-lock camera-busy behaviour on other drivers.
