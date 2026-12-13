# Live Monitoring Complete Fix — Preview, Detection, Events, Status & Reporting

Date: 2026-12-13 · Branch: `cleanup/production-readiness` · Affected session: correlation `468baff0-c47c-481d-a9f4-432a36ac7764`, remote session `8fb22966-c794-4dc6-94f6-d44a0931e507` (job 29)

## 1. Root causes (confirmed)

### 1.1 Preview died after ~4 frames (primary defect)
Observed across jobs 25–29: `preview_frames_emitted` froze at 3–4 while processing continued
(389/389 captured/processed, `dropped_frames=383`).

Traced end-to-end (camera → producer → MJPEG generator → FastAPI → Laravel proxy → browser):

1. **Single shared bounded queue (producer side).** One `queue.Queue(maxsize=2)` served every
   viewer; when no consumer pulled, the producer dropped nearly every frame
   (`dropped_frames ≈ processed − emitted`). Consumers also stole frames from each other.
2. **Laravel proxy loop broke on transient empty reads.** `proxyLivePreview()` read the Guzzle
   streamed body (`'stream' => true` sink stream) with `read(8192)` and broke on the first
   `''` chunk. Sink-stream reads during an in-flight curl transfer intermittently return empty
   (pump timing), killing the proxy and therefore the FastAPI generator. Reproduced locally:
   direct FastAPI consumption emitted 1103 parts flawlessly; through Laravel one run streamed
   cleanly (107 parts/9s) and another spun ~848 KB after only 3 emitted parts — non-deterministic
   sink-stream behaviour. In production it broke after ~4 parts (≈2 reads) every session.
3. **Browser had no working reconnect.** In `live/show.blade.php`, once stall polls reached 2 the
   `else` branch always called `showPreviewFallback()`; `hidePreviewFallback()` (the only path
   that reassigns `img.src`) was unreachable, so the preview could never recover without a reload.

`preview_frames_emitted` semantics: parts handed to MJPEG generators (per client yields summed).
It is **not** a browser-rendered counter. `preview_fps` was a windowed average over the first
emitted timestamps and stayed frozen-positive (2.53) forever after the stall — misleading.

### 1.2 Zero detection observability
Live health exposed no detection counters, so a zero-event session could not distinguish
"no subject" from "detector broken". Job 29 (32 s): person/phone counts were unknowable; only
the absence of tracks/events was visible indirectly.

### 1.3 Live jobs displayed recorded-job submission metadata
`submissionStatus()` derives `SUBMITTED` for any row with a `remote_job_id`. Live jobs have one
(the live session id) but `submission_status=NULL, attempts=0`. Job Detail therefore showed
`SUBMITTED · Attempts: 0 · Never attempted` for live_stream jobs (lines in the header grid and
Diagnostics), which is recorded-job vocabulary and meaningless for live sessions.

### 1.4 Live status presentation
Local `status=cancelled` + remote `stopped` is the **normal user-requested stop** representation
(`LiveController@stop` sets exactly this; `monitoringStatusLabel()` already maps it to
`Stopped`). But the primary status badges on Job Detail/Index showed the raw `cancelled` value.

### 1.5 Report/diagnostics presentation defects
- Job diagnostics showed `Video Exists: No / Video Readable: No` for live jobs (no video asset by design).
- Raw-precision FPS (`12.453582177003526`) printed in Job Detail and Reports (HTML + PDF).
- Reports dumped the full raw `remote_output_metadata` JSON.
- Recorded-branch "Frames Processed" diagnostic actually printed `processing_fps`.

### 1.6 Events endpoint truncation
`GET /live/{id}/events` returned only the last 20 events; a longer session's earlier events
could never sync to Laravel on stop.

## 2. Fixes

### AI service (`ai-service/app/live/session.py`, `app/api/live.py`)
- Producer now **publishes** each annotated JPEG into a condition-variable broadcast
  (`publish_preview_frame`): latest frame + monotonic `preview_frame_sequence`,
  `preview_frames_generated`, `last_preview_frame_timestamp`. Each MJPEG client tracks its own
  last-seen sequence — slow/absent clients skip to latest instead of dropping producer frames;
  multiple clients each receive every sequence. No queue drops on the producer side.
- Generator registers/unregisters clients (`active_preview_clients`, `preview_disconnect_count`,
  `last_preview_disconnect_reason` incl. `client_disconnect` / `stream_stopped`).
- New `GET /live/{id}/frame` latest-JPEG endpoint (`X-Preview-Sequence`) for degraded fallback.
- **Detection observability** in health/diagnostics: `person_detections`, `phone_detections`,
  `frames_with_person`, `frames_with_phone`, `last_detection_at`, `tracks_seen`, and
  `orientation_method` (configured estimator actually built for the session, e.g. `hybrid-v1`).
- **Preview delivery health** separated from AI health: `preview_delivery_status`
  (`active|stalled|never_emitted|ended`), `last_preview_emit_age_seconds`; `preview_fps` is
  reported as `0.0` while delivery is stalled/never-emitted instead of a frozen historical average.
- Events endpoint returns **all** session events.

### Laravel proxy (`AiServiceClient`, `LiveController`, routes)
- `mjpegChunks()` iterator: empty/exception reads are retried with a bounded idle budget instead
  of terminating the stream; stops immediately on client abort; upstream `read_timeout=2`.
- `set_time_limit(0)` + `session_write_close()` so the long-lived preview request neither times
  out nor blocks the session lock for concurrent health polls.
- `getLiveFrame()` + `live.frame` route as the degraded latest-frame fallback.
- Live page JS: stall detection by emission/sequence progress, bounded MJPEG reconnect with
  exponential backoff (1s→8s, max 5 attempts), then latest-frame fallback; AI processing is
  never restarted to recover a preview-only failure (reconnect = new preview request only).

### Sync, status & presentation (Laravel)
- `LiveSessionSyncService` persists the new fields into `remote_output_metadata`
  (preview generated/sequence/delivery/ages/clients/disconnects, detection counters,
  tracks seen, orientation method). Raw precision preserved in stored metrics.
- Job Detail (live): primary badge = monitoring label (`Monitoring`/`Stopped`/`Failed`, raw
  local/remote values in tooltip + diagnostics); recorded submission block replaced by
  **Start Acknowledgement / Stop Acknowledgement / Runtime Health / Last Synchronization**;
  diagnostics `Video Exists/Readable/File Size` → `Not Applicable - Live Stream`; submission
  diagnostic cells → Last Synchronization / Preview Frames Emitted; FPS shown to 2 decimals;
  Person/Phone detection rows added; recorded "Frames Processed" diagnostic fixed.
- Job Index (live): status cell shows the monitoring label.
- Reports (HTML + PDF): FPS 2 decimals, latency 1 decimal (already), duration 1 decimal;
  raw JSON dump replaced by a formatted sync summary; person/phone detection rows added.
- Recorded-job submission presentation unchanged (regression-tested).
- No DB status values rewritten; no thresholds changed.

## 3. Runtime validation (actual webcam DSHOW #0, 2026-12-13)

After restarting the AI service with the fixes, driven through Laravel (`:8000`) login → start →
preview → stop:

- **10 × 35 s preview segments (5 min total, reconnect between segments):** every segment
  delivered 432–494 MJPEG parts through the Laravel proxy (12.3–14.1 fps at the client);
  `preview_frames_emitted` advanced continuously 441 → 4728; `preview_delivery_status=active`
  in every segment; `active_preview_clients` returned to 1 after each reconnect.
- Final AI health: captured=4723, processed=4723, generated=4723, emitted=4728,
  processing FPS ≈13.7, preview FPS ≈13.71.
- Laravel stop: HTTP 302; DB job 30: `status=cancelled`, `remote_status=stopped`, label
  `Stopped`, metrics imported, `preview_frames_emitted=4728` synced.
- **Empty-room view:** `person_detections=0`, `phone_detections=0`, `tracks_seen=0`, events=0 —
  a valid zero-event session, now distinguishable from detector failure.
- **YOLO on authorized repo footage:** evidence frame `..._frame_000102_...jpg` →
  `person conf=0.528 bbox=(190,200,293,248)`; post-departure evidence frames → 0 detections
  (correct). No phone visible in sampled frames → phone count 0 **on that footage**.
- **MediaPipe:** `hybrid-v1` estimator with `models/face_landmarker.task` loads (FaceLandmarker
  graph init in logs) and executes `estimate_for_tracks` on a detected person track, producing
  head-ROI observations with graceful fallback keys. **Live head-pose with a visible subject:
  NOT TESTED** (no consenting subject in front of the camera during validation).
- **Browser visual rendering through a real browser: NOT TESTED** (no browser automation on this
  host). Preview verified byte-level through the Laravel proxy with a curl client (part counts,
  segment continuity, reconnects). A human browser check is still recommended.
- Apache (`:80`) sub-path pretty URLs return 404 on this host (`/ai_classroom_cheat_detection/dashboard/live`);
  the app is served via `php artisan serve :8000` here. Host config issue, unrelated to app code;
  documented as a limitation.

## 4. Tests

Python (per-file processes; see limitation):
- `test_live_monitoring_hotfix.py` — 16 passed (incl. new: stalled delivery zeroes preview FPS,
  never-emitted delivery, detection counters in a live run, events endpoint returns all 25).
- `test_live_preview_stability.py` — 8 passed (multi-client sequences, slow-client skip,
  disconnect/reconnect, stop termination, latest-frame endpoint, AI-without-client).
- `test_live.py` — 16 passed. `test_live_finally_fix.py` — 5 passed.
- `test_detector.py`, `test_inputs.py`, `test_tracking_orientation.py`,
  `test_head_orientation_hotfix.py`, `test_mediapipe_runtime_validation.py`,
  `test_b4_state_machine.py` — 69 passed.
- Known limitation: running `test_live_preview_stability.py` + `test_live_finally_fix.py` in one
  process hangs in the TestClient test (native MediaPipe graph accumulation across many estimator
  builds in one process). Each file passes standalone. Pre-existing interaction, not introduced here.

Laravel (Pest):
- `LiveMonitoringHotfixTest` — 17 passed (incl. new: stopped live job shows live sync fields and
  `Not Applicable - Live Stream`, no `SUBMITTED`/`Never attempted`; FPS 2-decimal formatting;
  recorded-job submission regression; sync stores detection/delivery metrics).
- `LivePreviewStabilityTest` + `LiveModeTest` + `AnalysisJobSubmissionSyncTest` — 46 passed.

## 5. Files changed (this fix)

AI service: `app/live/session.py`, `app/api/live.py`,
`tests/test_live_monitoring_hotfix.py`, `tests/test_live_preview_stability.py` (new).
Laravel: `app/Services/AiServiceClient.php`, `app/Services/LiveSessionSyncService.php`,
`app/Http/Controllers/LiveController.php`, `app/Models/AnalysisJob.php`, `routes/web.php`
(live.frame route only), `resources/views/live/show.blade.php`,
`resources/views/analysis-jobs/show.blade.php`, `resources/views/analysis-jobs/index.blade.php`,
`resources/views/reports/show.blade.php`, `resources/views/reports/pdf.blade.php`,
`tests/Feature/LiveMonitoringHotfixTest.php`, `tests/Feature/LivePreviewStabilityTest.php` (new),
`docs/LIVE_MONITORING_COMPLETE_FIX.md` (this file).

Unrelated concurrent work (durable async jobs, video-asset recovery) present in the working tree
was deliberately **not** included in this commit.

## 6. Remaining limitations

- Browser-rendered preview (real Chrome/Edge <img> lifecycle) not automated-tested; byte-level
  proxy delivery + JS reconnect logic verified by unit tests and curl-client runs.
- Live head-pose accuracy with a visible consenting subject not tested this round.
- Phone detection live accuracy not measured (no phone in validation footage).
- Combined-process pytest hang (stability + finally files) noted above; run per-file.
- Apache vhost for pretty URLs on this XAMPP host still needs fixing if Apache serving is desired.
- Events are returned in full now; very long sessions produce larger sync payloads (acceptable here).
