# Live Monitoring Runtime Validation — Actual Webcam

Date: 2026-12-10
Host: All-in-One PC integrated webcam, camera index 0
Method: AI service started via FastAPI `TestClient`; `POST /api/v1/live/start`
`{source_type: webcam, identifier: "0"}`; health polled every 2 s; MJPEG
consumed from the real preview endpoint iterator; session stopped via API;
camera re-opened afterwards to prove release. All values below are measured,
none recorded from a previous session.

## Timeline (measured)

| t+ | state | display_status | camera | captured | processed | processing FPS | last-frame age |
|---|---|---|---|---|---|---|---|
| 0 s | connecting | camera_connecting | not opened | 0 | 0 | 0.0 | — |
| 2 s | connecting | camera_connecting | not opened | 0 | 0 | 0.0 | — |
| 4 s | monitoring | frames_receiving | DSHOW #0 | 1 | 0 | 0.0 | 1.96 s |
| 6 s | monitoring | preview_unavailable | DSHOW #0 | 1 | 0 | 0.0 | 3.97 s |
| 8 s | monitoring | ai_processing | DSHOW #0 | 24 | 23 | 3.77 | 0.05 s |
| 10 s | monitoring | ai_processing | DSHOW #0 | 50 | 49 | 6.09 | 0.02 s |
| after stop | stopped | monitoring_stopped | released | 50 | 50 | 6.16 | 1.21 s (at readback) |

Notes on the honest parts:

- First frame took several seconds (DSHOW open + orientation estimator
  build + first inference). During that gap the status correctly degraded
  through `frames_receiving` → `preview_unavailable` instead of claiming
  healthy monitoring — this is the behavior the hotfix exists for.
- Detection latency at steady state: ~74 ms/frame.
- `preview_fps` = 0.0 in this run because only one preview part was
  consumed (windowed FPS needs ≥2 emissions); `preview_frames_emitted`
  truthfully counted 1. With a browser consuming continuously it rises.

## MJPEG preview (measured)

First part from the real endpoint:

- Content-Type: `multipart/x-mixed-replace; boundary=frame`
- Part starts with `--frame\r\nContent-Type: image/jpeg\r\nContent-Length: 4247\r\n\r\n`
- JPEG SOI (`\xff\xd8`) and JFIF header present; first chunk 4308 bytes total.
- No placeholder frames are emitted on an empty queue (unit-tested).

## Detection / tracks (measured, negative result)

- Detector ran on every processed frame (latency ~74 ms, inference_status
  `running`), but **events total = 0** and therefore no track IDs were
  observed in this run: the camera framed an empty room view, so no person
  detection fired. Person/track behavior is covered by the recorded-video
  pipeline tests; it is not claimed from this run.

## Stop and release (measured)

- `POST /live/{id}/stop` → 200 `stopped`; health afterwards:
  `camera_opened=false`, `capture_running=false`,
  `inference_status=stopped`, counters preserved (50 captured / 50 processed).
- Immediately re-opening webcam #0 succeeded (DSHOW, 640×480 frame read),
  proving stop releases the camera.

## Session identifiers

- Runtime session: `e5e57c3c-6dbf-4e5e-b1e4-5a5de056a446` (single validation run)
- Duration (started_at→stopped_at in diagnostics): ~9.8 s

## Automated tests run for this hotfix

- Python `tests/test_live_monitoring_hotfix.py`: 12 passed (camera busy,
  unavailable, invalid index, opens-without-frames, successful capture +
  transient recovery, health counters, zero-frame honesty, MJPEG real
  frames only, display statuses, preview auth + endpoint delivery,
  stop/cleanup, reconnection/EOF).
- Python `tests/test_live.py`: 16 passed. `tests/test_inputs.py`: 4 passed.
  `tests/test_detector.py`: 4 passed. `tests/test_live_finally_fix.py`: 5 passed
  (combined run; assertions made robust to the honest `connecting` state and
  slow estimator startup, cleanup before assertions).
- Laravel `tests/Feature/LiveMonitoringHotfixTest.php`: 13 passed
  (monitoring/no-0%, job detail sync, live sync metrics, live report with
  metrics, live report without metrics, zero-event report, stop sync,
  preview auth/proxy/409, health passthrough, show-page honest states,
  recorded-report regression).
- Laravel existing `LiveModeTest` + `ReportsIndexTest`: 27 passed.
- Laravel full suite: 293 passed (1198 assertions) before the final
  test-file additions; targeted reruns after them pass (see commit).
- Ruff clean on changed Python files; Black applied; Pint applied to
  changed PHP files; PHP/Python syntax checks pass.

Remaining limitation: no human-observed browser screenshot of the MJPEG
through Apache; bytes and proxy streaming are test-verified, visual
confirmation on the deployed host is still recommended.
