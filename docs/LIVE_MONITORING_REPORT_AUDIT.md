# Live Monitoring Pipeline and Report Correction — Audit

Date: 2026-12-10
Branch: `cleanup/production-readiness`
Symptom: Live Session started and IDs were generated, but preview was blank,
Processing FPS / Last Frame were unavailable, no frame counters were visible,
the Live Job showed 0%, remote status showed `monitoring`, remote output
metadata was null, the Analysis Report showed no metrics, and events were 0.

## Root causes by layer

### 1. Camera capture reported "connected" without frames (primary)

- `WebcamInput` used plain `cv2.VideoCapture(index)` (CAP_ANY) and treated
  `isOpened()` as success. On Windows an opened device can still deliver no
  frames (wrong backend / reserved by another app).
- `frames()` stopped at the first failed read.
- The live session set `state=monitoring` and `camera_opened=True`
  immediately after `open()`, before any frame had been captured, so the
  dashboard showed a healthy monitoring session with zero counters.
- There were no safe error codes distinguishing busy / unavailable /
  invalid-index / opened-but-no-frames.

Fix: Windows backend order DSHOW → MSMF → ANY; open() probes for one valid
frame (the successful probe frame is delivered first, not discarded);
`CameraOpenError` carries `camera_busy` / `camera_unavailable` /
`camera_no_frames` / `camera_invalid_index`; frame reads tolerate transient
failures (bounded consecutive-failure limit) with monotonic timestamps;
webcam identifiers are validated as non-negative indexes in Python and
Laravel. "Camera opened" is now only reported after a real frame arrives.

### 2. MJPEG preview could never reach the browser (primary)

- The AI generator emitted a 2-byte placeholder JPEG
  (`\xff\xd8\xff\xd9`) on every queue timeout: HTTP 200 with blank frames,
  no `Content-Length`.
- Laravel's `proxyLivePreview()` used `$response->body()`, buffering the
  infinite MJPEG stream in memory — the response never completed, so the
  browser `<img>` stayed blank even when the AI service had frames.

Fix: the AI generator yields only real encoded JPEG parts with
`Content-Length`, correct `multipart/x-mixed-replace; boundary=frame`,
no-cache headers, and terminates on stop/failure. Laravel streams the body
chunk-by-chunk (no JSON timeout/retry on the infinite stream), sets the
same content type, and aborts when the browser disconnects. Preview
authorization is enforced (role check in Laravel, Bearer token in the AI
service; upstream 401/404/409/422 are mapped through).

### 3. Live health exposed almost nothing

Health previously returned only `fps`, `latency_ms`, `frame_count`
(captured count reused as processed). There was no captured-vs-processed
split, frame age, preview activity, inference state, or safe error code.

Fix: diagnostics now expose `camera_opened`, `capture_running`
(+ `capture_loop_running` alias), `frames_captured`, `frames_processed`,
`last_frame_timestamp`, `last_frame_age_seconds`,
`processing_fps` (windowed, 0 until frames are processed),
`preview_fps` (windowed from actual emitted preview frames, 0 until ≥2),
`preview_frames_emitted`, `inference_status`, `safe_error_code`
(+ `last_safe_error_code` alias), camera backend/index, `started_at` /
`stopped_at`, and a derived `display_status`. Nothing is fabricated:
zero frames ⇒ fps 0.0 and null last-frame timestamp.

### 4. Live job showed 0% and the report was empty (sync layer)

- `AnalysisJob` rows for live sessions keep the DB default
  `progress_percent = 0`; every view rendered that as "0%" with an empty
  bar. An indefinite stream has no percent-complete.
- `LiveController::stop()` only flipped local status to cancelled/stopped.
  It never fetched live health/events, so `remote_output_metadata` stayed
  null, no `ProcessingMetric` row was ever created, and live events were
  never imported — hence the empty report even when the session worked.
- `AnalysisJobController::show()/sync()` and `SyncAnalysisJob` called the
  recorded-jobs API (`GET /jobs/{id}`) with the live *session* id, which
  cannot return live metrics.

Fix: new `LiveSessionSyncService` syncs from the live health/events
endpoints into `remote_output_metadata` (real snapshot incl. frames,
fps values or null, latency, timestamps, duration, safe error code),
upserts `ProcessingMetric`, and imports events deduped by
`remote_event_id`. It runs on live stop, job cancel, explicit Sync, and
job-detail auto-sync. Recorded-job sync paths are unchanged.

### 5. Dashboard/report presentation

- Live dashboard now renders measured state (Session Created → Camera
  Connecting → Camera Active → Frames Receiving → AI Processing →
  Preview Unavailable / Camera Busy / Camera Disconnected / Monitoring
  Stopped) from `display_status`, with Processing FPS, Preview FPS,
  processing/alert latency, last frame + age, captured/processed/preview
  counters, camera backend/index, and safe error hints. An indeterminate
  striped bar replaces percent widths; nothing says "connected" before
  frames arrive.
- Job list/detail/reports show **Monitoring** (or Stopped/Failed) for
  `live_stream` instead of `0%`; recorded jobs keep real percent progress.
- `reports/show` and `reports/pdf` are source-aware for live streams:
  session, camera source (credentials redacted), monitoring status,
  started/stopped, duration, frames captured/processed, processing FPS,
  preview FPS, latency, last frame, events, evidence count, human-review
  count. When metrics were never synced or no frames were captured, the
  actual reason is shown instead of blanks or zeros.
- Disclaimer corrected everywhere it appears in these views: "AI-generated
  observations require human review. Where review decisions exist, they
  are recorded with an audit trail. No academic misconduct determination
  is made automatically." Reports with no decisions now state that no
  human review decisions are recorded, instead of claiming all decisions
  were reviewed.

## Files changed

Python (AI service):
`app/inputs/webcam.py`, `app/inputs/camera_config.py` (connecting state +
webcam index validation), `app/inputs/rtsp.py` (`camera_opened`),
`app/live/session.py` (diagnostics, display-status derivation, safe error
codes, preview timestamps, stop timestamp), `app/api/live.py` (real-only
MJPEG, health fields, auth-fail-closed kept).

Laravel (dashboard):
`app/Services/AiServiceClient.php` (streaming preview proxy),
`app/Services/LiveSessionSyncService.php` (new),
`app/Http/Controllers/LiveController.php`,
`app/Http/Controllers/AnalysisJobController.php`,
`app/Http/Controllers/ReportController.php`,
`app/Jobs/SyncAnalysisJob.php`, `app/Models/AnalysisJob.php`
(`isLiveStream`, `monitoringStatusLabel`, `liveReportData`,
`liveCameraSourceLabel`, `cameraSource` relation),
views `live/show`, `live/index`, `analysis-jobs/index`,
`analysis-jobs/show`, `reports/index`, `reports/show`, `reports/pdf`.

Tests: `ai-service/tests/test_live_monitoring_hotfix.py` (new),
`dashboard/tests/Feature/LiveMonitoringHotfixTest.php` (new),
flake fixes in `ai-service/tests/test_live_finally_fix.py`.

## What was verified vs not

Verified with automated tests and a real-webcam runtime run
(`docs/LIVE_MONITORING_RUNTIME_VALIDATION.md`). Not verified: a human
watching the browser preview end-to-end through Apache —
MJPEG bytes were verified at the AI endpoint and through the Laravel
proxy in tests (`Http::fake` streamed content), and the proxy is
streaming code-reviewed, but no headless browser screenshot was taken.
Person/event detection during the runtime run: detector processed frames
(~74 ms) but no event fired in the empty-room view, so no track IDs were
observed to report.
