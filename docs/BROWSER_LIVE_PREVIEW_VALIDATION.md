# Browser Live Preview Validation

**Date:** 2026-12-16  
**Branch/HEAD:** main / dcec9ad093ac3c8a9d186cc4c7f401c453749976 (baseline; fix under test: 4c414507d95ac9c8c16c21aab4950e1994e93b53)  
**Environment:** Windows laptop, Python 3.14.3 (C:\Python314\python.exe), FastAPI on 127.0.0.1:8001, Laravel dashboard on 127.0.0.1:8000, Chrome (installed), Edge (installed).  
**Tester/method:** Automated Playwright (Chromium channel=chrome, headless) for login-page smoke; real FastAPI live-session runtime validation via running service + real DSHOW webcam for preview generation; no human-observed browser monitoring session completed.

## What was actually verified (evidence)

| Check | Result | Evidence |
|---|---|---|
| Chrome can open Laravel Dashboard login page | PASS | Playwright Chrome headless: HTTP 200, title "Real-Time Exam Surveillance Using Computer Vision and Behavioral Analysis — Authentication", URL http://127.0.0.1:8000/login, email/password/submit present, console errors = [] (screenshot: C:\Users\risin\AppData\Local\Temp\opencode\login.png, local temp artifact) |
| FastAPI health (running service) | PASS | GET /api/v1/health => {"status":"ok","model_loaded":true,"version":"0.4.0"} |
| Real webcam live session via running FastAPI (DSHOW #0) | PASS | Session c308b7ab-de9f-4a07-917c-796d2822fcc6: frames_captured=21, frames_processed=20, processing_fps=4.66, preview_frames_generated=20, preview_frame_sequence=20, person_detections=18, preview 320x180, detector/capture/preview_status=ok, last_safe_error_code=null |
| Restart monitoring (second cycle) | PASS | Session f90f73ba-c8c0-4db0-839b-43295f4bee62: frames_captured=33, frames_processed=32, preview_frame_sequence=32, processing_fps=7.18, person_detections=25, last_safe_error_code=null |
| Stop monitoring releases camera/thread | PASS | Both sessions: state=stopped, capture_loop_running=false, 	hread_running=false |
| Preview frame/JPEG generation (endpoint-level) | PASS | Preview sequence/generated increased; JPEG bytes confirmed in direct pipeline validation (6696 bytes cycle 1 / 3828 bytes cycle 2 in local session-manager test). Not a browser visual rendering proof. |

## BLOCKED / NOT TESTED (honest)

| Check | Status | Reason |
|---|---|---|
| Authenticated Live Monitoring page in browser | BLOCKED | No known dashboard credentials available without mutating DB; did not reset/create users. |
| Start Monitoring from browser UI | BLOCKED | Depends on authenticated UI session. |
| Live video visible in browser | NOT TESTED (browser-visual) | No authenticated browser session. HTTP/preview-buffer evidence exists but prompt forbids claiming browser PASS from HTTP-only MJPEG tests. |
| Video updates continuously (browser) | NOT TESTED | Same as above. |
| Person bounding box / Track ID / Head ROI visible in browser | NOT TESTED | Same as above; detection/preview generation was verified at service level (person_detections > 0). |
| Processing FPS updates in browser UI | PARTIAL | FPS/frames updated in API diagnostics; browser DOM not observed. |
| No browser console errors on live page | PARTIAL | Login page had no console errors; live monitoring page not loaded authenticated. |
| Browser Fullscreen / ESC / responsive sizes | NOT TESTED | Authenticated live page not reachable. |
| Preview quality switch (Low/Medium/High) in browser | NOT TESTED (browser) | API supports preview_profile; not exercised through browser UI. |
| 30s/2min/5min browser soak | NOT TESTED | Authenticated browser session unavailable. |

## Preview quality / size notes
- API-level evidence confirms preview generated at low profile 320x180 with actual_preview_width/height=320x180. Medium/High UI switching and fullscreen browser behavior were **not** browser-validated.

## Result
**PARTIAL / BLOCKED**. Service-side live preview generation is verified with real webcam; real browser visual confirmation of the authenticated Live Monitoring page remains blocked by credentials.
