# Live MJPEG Preview Stability Fix

Date: 2026-12-13 · Branch: `cleanup/production-readiness` · Affected session:
`8fb22966-c794-4dc6-94f6-d44a0931e507` · Code commit: `5820f28`
(`fix(live): stabilize preview detection and reporting`)

Companion document: `docs/LIVE_MONITORING_COMPLETE_FIX.md` (preview delivery
health, detection counters, live reporting). This document records the MJPEG
streaming failure itself: root cause, counter trace, fix, tests, and measured
runtime validation on the actual All-in-One PC webcam (DSHOW #0).

## 1. Symptom

Live Monitoring started and AI processing continued, but the browser preview
froze within about a second:

- Initially: 62 captured · 61 processed · **4 preview**, processing FPS 11.9
- Later: 271 captured · 270 processed · **4 preview**, processing FPS 12.9
- Camera: DSHOW #0 · Last frame: 0 seconds ago · Preview: unavailable

Final health of the affected session after stop: 389 captured / 389 processed,
`preview_frames_emitted=4`, `dropped_frames=383`, `preview_fps=2.53` (frozen
windowed value from the first frames).

## 2. Counter trace (`preview_frames_emitted`)

Traced before changing anything:

| Question | Answer (pre-fix) |
|---|---|
| Where does it increment? | `ai-service/app/api/live.py`, inside `mjpeg_frames()` after a successful `preview_queue.get()` and before `yield`. |
| Generated frames? | No. Produced/encoded frames were counted nowhere; overflow was only reflected in `dropped_frames`. |
| Emitted frames? | Yes — parts handed from the FastAPI generator to the HTTP transport, summed over all clients. |
| Received/rendered by browser? | No. There is no acknowledgement path; the counter cannot prove browser rendering. |
| Resets per connection? | No. It is a session counter, reset only in `start_session()`. |
| Capped? | No explicit cap; it froze because the sole consumer disappeared. |
| Depends on active clients? | Yes, indirectly: with no client pulling from the queue, the counter never increments. |

Why it froze at 4: the counter increments only when a consumer pulls a frame
from the single shared `preview_queue`. Once the downstream chain
(Laravel proxy → browser) disconnected after a few frames, nothing pulled the
queue again. The capture/AI thread kept running and dropped almost every
encoded frame on the full queue (`dropped_frames=383` of 389 processed),
which is why capture and processing kept advancing while "preview" stayed
at 4.

## 3. Root causes (three defects, one chain)

1. **Laravel proxy terminated the stream on a transient read.**
   `AiServiceClient::proxyLivePreview()` looped over the Guzzle streamed body
   with `$body->read(8192)` and broke on the first `''`/`false` chunk; an
   exception from `read()` was not handled at all. Reproduced locally against
   the running AI service: response headers returned in ~0.05 s, then
   `read(8192)` threw `RuntimeException: Unable to read from stream` within
   the first reads (the proxy passed `read_timeout => 0`, making socket reads
   poll instead of block, so the first inter-frame gap produced a failed
   read). The exception propagated out of the streamed-response callback
   after a handful of frames — exactly the production symptom.
2. **Single shared bounded queue in FastAPI.** One `queue.Queue(maxsize=2)`
   fed every viewer: consumers stole frames from each other, a slow or
  half-dead consumer blocked delivery for everyone, and with no consumer the
   producer silently dropped nearly all frames.
3. **Browser recovery latch.** In `live/show.blade.php`, once the emitted
   counter stalled for 2 polls the `else` branch always called
   `showPreviewFallback()`; `hidePreviewFallback()` — the only path that
   reassigns `img.src` — became unreachable. Any transient disconnect was
   therefore permanent until a manual page reload, even if the producer was
   healthy again.

Secondary hazards fixed at the same time: the preview request held the PHP
session lock for the whole stream (which would starve the 2 s health/event
polls once the stream became long-lived), and PHP `max_execution_time`
(300 s on this PC) would have killed a healthy stream at 5 minutes.

## 4. Reproduction (pre-fix)

1. Direct FastAPI consumption (bypassing Laravel) for 10 s: continuous
   delivery, `preview_frames_emitted` advanced 119 = frames processed,
   `dropped_frames=0`. Producer + `StreamingResponse` were healthy.
2. The same session consumed through the Laravel/Guzzle read loop exactly as
   `proxyLivePreview()` implemented it: headers 200 in 0.047 s, then
   `RuntimeException: Unable to read from stream` on read; server-side
   emitted counter stopped at 2 while capture continued.
3. Post-fix, the identical orchestration through Apache → Laravel → FastAPI
   streamed continuously (see §7).

## 5. Fix

### FastAPI (`ai-service/app/live/session.py`, `ai-service/app/api/live.py`)

- Replaced the shared queue as the transport with a latest-frame broadcast:
  the capture loop calls `publish_preview_frame()` (latest JPEG + sequence
  under a `threading.Condition`); each MJPEG client keeps its own sequence
  cursor, so every client receives every new frame and slow clients skip to
  the newest frame instead of stealing/dropping.
- New per-session health fields: `preview_frames_generated`,
  `preview_frame_sequence` (alias `preview_sequence`),
  `last_preview_frame_timestamp`, `preview_frame_age_seconds`,
  `active_preview_clients`, `preview_disconnect_count`,
  `last_preview_disconnect_reason` (`client_disconnect` / `stream_stopped` /
  `generator_closed`), plus the companion commit's `preview_delivery_status`
  derivation (`active` / `stalled` / `never_emitted` / `ended`, with preview
  FPS zeroed when delivery is stalled).
- `preview_frames_emitted` semantics preserved (parts yielded to transports,
  all clients summed) so existing dashboards/tests remain valid; it is now
  additionally distinguishable from generated frames and sequence.
- Legacy queue puts are still drained into the broadcast slot for
  compatibility with existing tests/callers.
- New authorized `GET /api/v1/live/{id}/frame` returns the latest JPEG with
  `X-Preview-Sequence` (409 when no frame / not monitoring) for the browser
  fallback. No second camera capture was introduced; detection thresholds
  and the live engine were not modified.

### Laravel proxy (`AiServiceClient`, `LiveController`, routes)

- Extracted `mjpegChunks()`: transient empty reads and read exceptions are
  retried (bounded idle attempts, then a clean end of stream) instead of
  killing the response; EOF and client-abort still terminate immediately.
- `read_timeout` changed from 0 (poll) to 2 s (block) for the streamed
  request; total `timeout` remains 0 (infinite stream), no JSON retry policy
  is applied to the stream.
- Stream callback lifts the execution time limit (`set_time_limit(0)`) and
  the preview controller releases the session lock (`session_write_close()`)
  before streaming so health/event polling is not starved.
- New authorized `live.frame` route/controller/client method proxying the
  latest-frame endpoint (401/404/409/422 mapping identical to preview).
  API credentials are never exposed to the browser.

### Browser (`live/show.blade.php`)

- Stall detection is now based on emitted-counter/sequence progress with a
  timestamp, not a poll-count latch.
- Bounded recovery: on stall or `<img>` error, restart MJPEG with bounded
  exponential backoff (1 s, 2 s, 4 s, 8 s cap, max 5 attempts per stall
  episode); attempt counter resets only while MJPEG itself is progressing.
- Degraded fallback: after attempts are exhausted (or while waiting),
  poll the authorized latest-frame endpoint and display it
  ("Preview: latest frame (degraded)"); when progress resumes, recovery to
  MJPEG is attempted automatically.
- A healthy stream is never reconnected: `img.src` is only reassigned on
  error/stall transitions, and the monitoring-stopped state removes the
  source instead of leaving a stale frame.
- Frames line now shows `captured · processed · preview · seq N · generated ·
  clients`, distinguishing producer, transport, and viewers.

## 6. Tests

New regression suites plus the existing live suites (each file run in its
own process; see limitations):

- Python `tests/test_live_preview_stability.py` (8): continuous delivery of
  12 frames with increasing sequence; generated vs emitted counts; two
  concurrent clients each receiving the same sequence; slow client skipping
  to latest; disconnect records reason/count and reconnect works; legacy
  queue delivery; stop terminates the generator (`stream_stopped`);
  latest-frame endpoint auth/404/409/200; AI pipeline generating preview
  frames with no client attached (processing unaffected by preview).
- Python `tests/test_live_monitoring_hotfix.py` (16, incl. delivery-health
  and detection-counter tests from the companion commit),
  `tests/test_live.py` (16), `tests/test_live_finally_fix.py` (5),
  `tests/test_inputs.py` (4): **49 passed**.
- PHP `LivePreviewStabilityTest` + `LiveMonitoringHotfixTest` + `LiveModeTest`:
  **45 passed (169 assertions)** — chunk iterator survives thrown/empty
  reads, terminates bounded when upstream stays unreadable, stops on client
  abort; proxy forwards 10/10 frames; frame fallback 200/401/409; viewer
  authorization 403; health diagnostics passthrough; browser recovery
  markers present and the old `stallPolls` latch gone.

## 7. Runtime measurements (actual DSHOW #0 webcam, Apache → Laravel → FastAPI)

Direct-to-FastAPI pre-fix baseline (10 s): emitted = processed = 119,
dropped = 0 — producer healthy, failure downstream.

Post-fix sustained runs (session started via AI service, preview consumed
through authenticated Apache/Laravel proxy with curl; health sampled from
FastAPI every 10 s):

| Run | Duration | Frames received (file) | Bytes | Emitted (final) | Generated (final) | Disconnects | Dropped |
|---|---|---|---|---|---|---|---|
| Apache 30 s | ~50 s curl cap | 679 markers / 679 JPEG SOI | 2,932,736 | 683 | 683 | 0 during run | 0 |
| Apache 2 min | 121.5 s | 1,631 / 1,631 | 7,026,348 | 1,631 | 1,647 | 1 (`stream_stopped`, at stop) | 0 |
| Apache 5 min | 301.5 s | 4,222 / 4,222 | 18,188,376 | 4,222 | 4,237 | 1 (`stream_stopped`, at stop) | 0 |

Preview FPS tracked processing FPS throughout (e.g. 5 min run: ~12–15 FPS
both, sampled every 10 s, `active_preview_clients=1`, no disconnect until
the timed stop). The 5-minute stream survived past the old 300 s PHP
execution limit. Stop released the camera (`thread_running=false`,
`camera_opened=false`) and an immediate restart session captured frames
normally in every run. The latest-frame endpoint returned
`200 image/jpeg` (4,247 bytes, valid JPEG SOI) via Apache in the 30 s and
5 min runs; in the 2 min run the check raced with the timed stop and
correctly returned 409.

Browser validation (headless Chrome via CDP, authenticated session cookie,
real `live.show` page, 22 s): `<img>` `naturalWidth=320` (real MJPEG frames
painting), badge "Preview: receiving frames", frames line advancing
(133→260 captured, seq 132→259), `previewMode=mjpeg`, `mjpegAttempts=0`,
and **img `src` unchanged over 10 s** — no reconnect churn on a healthy
stream. Screenshot confirmed the preview area rendering the stream with
frames/health advancing. (Browser validation: TESTED via headless Chrome;
a human watching the physical screen was not part of this run.)

## 8. Remaining limitations / observations

- **Camera content:** during server-process runs the DSHOW device returned
  a byte-identical static 4,247-byte "camera off" placeholder JPEG for every
  frame (all 4,222 parts of the 5 min run identical), while direct in-process
  reads returned dark sensor noise and a concurrent second open returned
  black frames. This is pre-existing device/driver behaviour (the same
  4,247-byte parts appear in earlier validations) and is independent of this
  fix: the transport, counters, and browser rendering are validated, but if
  the preview shows a static camera-off icon, check the physical privacy
  shutter / vendor camera app / Windows camera privacy settings. No frames
  were fabricated by the pipeline.
- The PHP built-in web server (`artisan serve`) is single-threaded on
  Windows: a long-lived preview occupies it and queues other requests. Use
  Apache (as validated) for live monitoring.
- Combined-process Python test runs intermittently stalled under concurrent
  load (parallel agent/process activity on this PC); each live suite passes
  when run in its own process, and `test_live_finally_fix.py` passes 5/5 in
  ~6 s on retry. The full ai-service suite exceeds a single 15 min window on
  this machine and was not completed in one process.
- `preview_fps` remains a windowed estimate over recent emission timestamps
  (companion commit zeroes it when delivery is stalled); sequence/generated
  counters are the authoritative delivery evidence.
- Slow or absent preview clients no longer increment `dropped_frames` for
  overwritten latest frames; use generated-vs-emitted delta and sequence to
  observe skipping.
