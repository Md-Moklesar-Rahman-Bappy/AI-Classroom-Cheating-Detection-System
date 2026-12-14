# AI Classroom Cheating Detection System
## Real-Time Exam Surveillance Using Computer Vision and Behavioral Analysis

> AI-assisted examination surveillance system designed to detect predefined suspicious examination events using computer vision, object detection, tracking, and behavioral analysis.

## Master audit (2026-12-13)

A full-repository master audit verified the 2026-12-10 hotfixes end-to-end and fixed the residual defects: recorded-job submissions are now idempotent and reconcilable by correlation id (atomic submission claim; lost acknowledgements become `SUBMISSION_UNKNOWN` and are recovered instead of duplicated), recorded-path preprocessing letterboxes instead of squashing non-16:9 frames to 640×360, failed live starts no longer orphan the AI session (single-source slot leak), branded error pages no longer 500 for guests, and room/session/camera/model-version writes are role-guarded. Verification: Laravel **319 passed (1329 assertions)**; Python **259 collected, 29/29 files pass individually** (monolithic run not claimed on this CPU host); two full Laravel live cycles runtime-verified with synced metrics (jobs 25/26). Caveats: the webcam delivered near-black frames during validation, so subject detection/head-pose accuracy remains **not tested** (no ground truth; no accuracy claimed), and exclusive camera-busy behaviour could not be reproduced on this DSHOW driver. Classification remains **Research Prototype — not production-ready**. Details: `docs/MASTER_PROJECT_AUDIT.md`, `docs/LIVE_WEBCAM_RUNTIME_VALIDATION.md`, `docs/END_TO_END_TEST_REPORT.md`, `docs/SECURITY_AUDIT.md`, `docs/KNOWN_LIMITATIONS.md`.

## Final real-world validation (2026-12-13)

Recorded jobs in the AI service are now durable (SQLite store, `JOB_STORE_PATH`) and processed asynchronously (`JOB_PROCESSING_MODE=async`, `sync` rollback; startup recovery re-enqueues interrupted jobs), Laravel waits correctly across async acks, and missing recorded videos can be recovered in place via checksum/size-verified replacement (`video-assets/{id}/recover`, admin-only, audited) — dev assets 4-7 were recovered this way at runtime. A bootstrap middleware defect that broke no-camera live starts (SQLSTATE 22007) was also fixed. Verification: Laravel **341 passed (1439 assertions)**; Python **31/31 files pass individually** with isolated stores; live preview streamed through the Laravel proxy at ~14.8 FPS with clean stop/restart over HTTP; recorded job 34 completed end-to-end (9 events + evidence synced) and its record/metrics survive an AI-service restart (events stay in-memory server-side — known limitation). Still **not tested**: live subject/head-pose accuracy (webcam frames near-black during probes — BLOCKED), browser-visual UAT, and all detection/tracking accuracy (no ground truth exists yet). Classification remains **Research Prototype**. Details: `docs/FINAL_REAL_WORLD_VALIDATION.md`, `docs/RECORDED_END_TO_END_VALIDATION.md`, `docs/FASTAPI_DURABLE_JOBS_DESIGN.md`, `docs/RESEARCH_EVALUATION_PROTOCOL.md`, `docs/KNOWN_LIMITATIONS.md`.

## Live monitoring hotfix (2026-12-10)

Live sessions previously generated IDs and showed `monitoring` while the camera delivered no frames, the MJPEG preview stayed blank, and reports had null metadata. Root causes: the webcam was treated as connected on `isOpened()` alone (wrong Windows backend / reserved camera), the MJPEG generator emitted placeholder JPEGs while Laravel buffered the infinite stream with `body()`, live health exposed no captured/processed counters, live stop never synced metrics/events into the local job, and live jobs were rendered as `0%` progress. Fixed across the AI service and dashboard: DSHOW→MSMF→ANY probing with safe camera error codes (busy/unavailable/no-frames/invalid-index), real-only MJPEG with `Content-Length`, chunk-streamed Laravel preview proxy, measured live diagnostics (captured/processed, processing/preview FPS, last frame + age, inference status, safe error code, derived display status), a `LiveSessionSyncService` that persists real live metrics/events on stop/sync, **Monitoring** instead of percent for live jobs, and source-aware live reports with the corrected Responsible AI disclaimer. Runtime-verified on the actual All-in-One webcam: DSHOW #0, 50 captured / 50 processed, ~6.1 FPS, ~74 ms latency, real 4247-byte JPEG parts, stop releases the camera (immediate re-open OK), 0 events in an empty-room view. Details: `docs/LIVE_MONITORING_REPORT_AUDIT.md`, `docs/LIVE_MONITORING_RUNTIME_VALIDATION.md`.

## MediaPipe runtime validation (2026-12-10)

The official MediaPipe Face Landmarker model is now provisioned and verified at runtime (Google `mediapipe-models` GCS float16 bundle, SHA-256-pinned, gitignored under `ai-service/models/`; provision with `python -m scripts.provision_mediapipe_model` from `ai-service/`, configure via `MEDIAPIPE_FACE_MODEL_PATH`). Measured on authorized footage: hybrid-v1 face-ROI detection is camera-angle dependent (9.39% of observations on a teacher-facing classroom segment with 1× B2 at 15.01 FPS; 3.5% of sampled native frames across the full wide classroom video showing students' backs; 196/196 frames on a facing-camera close-up at native resolution, vs geometric-v1's 0% detected ROI and no B1/B2/B3). Portrait sources were broken by the fixed 640×360 resize; this was fixed on 2026-12-13 with aspect-preserving letterbox preprocessing for the recorded path (see the master-audit section above). No accuracy is claimed without labeled ground truth. Details: `docs/MEDIAPIPE_RUNTIME_VALIDATION.md`.

## Head orientation hotfix (2026-12-10)

Repeated head turning was not consistently detected as B1/B2 events. Root cause: without MediaPipe `face_landmarker.task` provisioned, the system falls back to Haar cascades (head bbox only, no yaw/pitch) → all observations "uncertain" → temporal rules correctly refuse to guess direction. Hotfix improves geometric estimate quality (size-based), lowers MediaPipe face width threshold (40→24px), and fixes source attribution for MediaPipe faces without pose. **Production B1/B2 detection requires provisioning the MediaPipe model** (`ai-service/models/face_landmarker.task` or `MEDIAPIPE_FACE_MODEL_PATH` env). Details: `docs/HEAD_ORIENTATION_ROOT_CAUSE.md`, `docs/HEAD_ROI_EVALUATION.md`, `docs/HEAD_POSE_RUNTIME_REPORT.md`.

## Final remaining-work audit (2026-12-10)

A full remaining-work audit verified the recorded runtime path end-to-end and fixed the residual defects found: missing-video assets can no longer be sent into new analysis/edit/retry flows (dev assets 4 and 5 are preserved but require re-upload); remote jobs resume polling/sync without duplicate submission after worker interruption; the AI-service recorded-jobs API now actually enforces its Bearer token and fails closed in production when no real token is configured; PDF downloads are verified as genuine PDF bytes; Pydantic/FastAPI deprecations were migrated. Local proof: AnalysisJob 19 completed at 8.55 FPS with 2 diagnostic S3 events, 4 checksum-verified evidence items, and idempotent recovery of the same remote job. MediaPipe measured 0 faces on 20 sampled classroom frames, so head-pose accuracy remains unvalidated and `hybrid-v1` fallback is required. Real-data evaluation remains **blocked**; no precision/recall/F1 is claimed. Classification: **Research Prototype — not production-ready**. Evidence: `docs/FINAL_REMAINING_WORK_AUDIT.md`, `docs/FINAL_PROJECT_STATUS.md`, `docs/RELEASE_CHECKLIST.md`.

## Final stability update (2026-12-09)

A stability verification pass made the temporal rules timestamp-based
(seconds equivalents for cooldown/absence/minimum-support-duration, with the
frame thresholds retained as fallback), separated processed-observation
absence ticks from source-frame spans in B4/S3 evidence, made
`hybrid-v1` the default head-pose method (MediaPipe detected face → Haar
detected ROI (uncertain) → explicitly unvalidated geometric estimate, one
factory for recorded and live modes), keyed Laravel evidence sync by
`remote_event_id` with resume-on-retry and multi-frame evidence import, and
fixed interleaved-episode incident grouping. Verified exactly:
Python 220 passed (all 24 files, in batches), Laravel 247 passed
(919 assertions), Ruff/Black/Pint/Composer/`npm run build` clean, AI health
OK. Head-pose accuracy on real footage is **not** claimed (no usable local
video for the runtime probe). Details: `docs/FINAL_STABILITY_AUDIT.md`,
`docs/TEMPORAL_EVENT_STABILITY_AUDIT.md`,
`docs/HEAD_POSE_TRACKING_STABILITY_AUDIT.md`,
`docs/EVIDENCE_SYNC_STABILITY_AUDIT.md`,
`docs/INCIDENT_REVIEW_STABILITY_AUDIT.md`,
`docs/FINAL_STABILITY_TEST_REPORT.md`.

## Corrective pipeline update (2026-12-09)

Event reliability and review workflow were corrected without replacing the
Laravel 12 + FastAPI/YOLO11n architecture: B4 "Possible Seat Departure" is now
seat-ROI-gated (track loss alone is diagnostic S3 only, never B4), D3 draws
individual person boxes as an informational scene event (no union box), stale
tracks no longer contaminate temporal rules, MediaPipe head-pose was measured
and kept opt-in (`mediapipe-headpose-v1`; `geometric-v1` remains default), and
Laravel now groups raw events into reviewable incidents with evidence quality,
explainable review priority (D3/S3 always low, B4 capped medium), best-evidence
selection, a Smart Incident Review Queue at `/incidents`, and job-scoped
playback. Raw events and human decisions are preserved. Details, measured
runtime numbers, and honest limitations: `docs/AI_PIPELINE_CORRECTIVE_AUDIT.md`
and the other corrective/validation/feasibility notes in `docs/`. No accuracy
percentage is claimed without labeled ground truth.

---

## Project Information

**Project Title**

AI Classroom Cheating Detection System | Real-Time Exam Surveillance

**Author**

Md Moklesar Rahman

**Program**

Master of Science (MSc) in IT

**Institution**

Jahangirnagar University (JU)

**Supervisor**

Risala Tasin Khan, PhD

**Email**

md.moklasarrahmanbappy@gmail.com

---

## Research Statement

This system is designed to assist authorized human invigilators by detecting predefined suspicious examination events.

⚠️ The system does **NOT** automatically determine that a student cheated.

AI-generated alerts indicate observable events that require human review.

Final decisions remain under authorized human supervision.

---

# Overview

Traditional examination monitoring depends heavily on human invigilators.

In large examination halls it becomes difficult to continuously observe every student, identify suspicious activities, and review long hours of surveillance footage.

This project proposes an AI-assisted surveillance framework capable of:

- Detecting students
- Detecting mobile phones
- Tracking movement
- Monitoring head orientation
- Flagging suspicious examination events
- Generating evidence logs
- Supporting live and recorded video analysis

The system combines:

- Computer Vision
- Deep Learning
- Multi-Object Tracking
- Behavioral Analysis
- Real-Time Monitoring
- Human Review Workflow

---

# Key Features

## Offline Recorded Video Analysis

✅ Upload recorded examination videos

✅ Process downloaded camera footage

✅ Generate annotated output video

✅ Create suspicious event timeline

✅ Save evidence snapshots

✅ Review events manually

✅ Export reports

---

## Live Camera Surveillance

✅ Real-time monitoring

✅ IP Camera support

✅ Webcam support

✅ Camera health monitoring

✅ Live dashboard

✅ Bounding boxes

✅ Instant alerts

✅ Human review workflow

---

## Computer Vision Features

✅ Person Detection

✅ Mobile Phone Detection

✅ Head Orientation Analysis

✅ Student Tracking

✅ Seat Leaving Detection

✅ Suspicious Event Detection

✅ Evidence Capture

✅ Event Logging

---

## Security Features

✅ Authentication

✅ Role-Based Access Control (RBAC)

✅ Protected Evidence Storage

✅ Audit Logging

✅ Secure APIs

✅ Configurable Retention Policy

---

# Operating Modes

---

## Mode 1: Recorded Video Analysis

### Workflow

```text
Recorded Video
        ↓
Frame Extraction
        ↓
Detection Engine
        ↓
Behavior Analysis
        ↓
Annotated Output Video
        ↓
Event Timeline
        ↓
Human Review
```

### Use Cases

- Dataset Evaluation
- Research Experiments
- Model Comparison
- Thesis Results
- Supervisor Demonstration

---

## Mode 2: Live Surveillance Monitoring

### Workflow

```text
IP Camera / Webcam
        ↓
Live Stream
        ↓
Detection Engine
        ↓
Behavior Analysis
        ↓
Live Dashboard
        ↓
Alert Queue
        ↓
Human Review
```

### Use Cases

- Real-Time Monitoring
- Practical Deployment
- Surveillance Demonstration
- Performance Benchmarking

---

# System Architecture

```text
Video Source
(Video File / Camera Stream)
            ↓
Input Adapter
            ↓
Frame Processing
            ↓
Object Detection
(YOLO)
            ↓
Pose / Head Analysis
            ↓
Tracking
(ByteTrack / DeepSORT)
            ↓
Behavior Analysis
            ↓
Suspicious Event Engine
            ↓
Evidence Generator
            ↓
Dashboard
            ↓
Human Review
```

---

# Technology Stack

## AI & Computer Vision

- Python
- OpenCV
- PyTorch
- Ultralytics YOLO
- MediaPipe
- ByteTrack
- DeepSORT
- NumPy

---

## Backend API

- FastAPI
- Uvicorn
- Pydantic

---

## Dashboard

- Laravel
- Bootstrap
- JavaScript
- Vite
- Chart.js
- DataTables

---

## Database

- MySQL

---

## Tooling

- Git
- GitHub
- VS Code
- PHPUnit
- Pytest
- Ruff
- Black

---

# Suspicious Event Taxonomy

## Normal

- Reading own paper
- Writing
- Natural movement

---

## Object-Based Events

### Mobile Phone Detected

Detection of a visible phone inside the monitored examination area.

---

## Orientation-Based Events

### Looking Left Repeatedly

Repeated orientation toward a neighboring desk.

### Looking Right Repeatedly

Repeated orientation toward a neighboring desk.

### Looking Back

Repeated backward orientation.

---

## Movement-Based Events

### Leaving Seat

Extended absence from a seat.

---

## Uncertain

Insufficient evidence to classify behavior.

---

# Dataset Strategy

The project supports:

- Staged Classroom Recordings
- Recorded Examination Videos
- Publicly Licensed Datasets
- Synthetic Evaluation Data

---

## Annotation Types

### Object Detection

- Person
- Mobile Phone

### Event Detection

- Looking Left
- Looking Right
- Looking Back
- Leaving Seat

---

# Evidence Annotation

Every screenshot highlights only the triggering student (Track #X + Event Label + timestamp) with color policy D1 green, D2 blue, B1/B2/B3 orange, B4 red; others gray. See `docs/EVIDENCE_ANNOTATION_SYSTEM.md`.

# Evidence Generation

The system may collect:

- Event Timestamp
- Event Type
- Bounding Box
- Snapshot
- Optional Short Clip
- Track ID
- Model Version
- Reviewer Decision

---

# User Roles

## System Administrator

Full access.

---

## Exam Administrator

Manage sessions and cameras.

---

## Invigilator

Monitor exams.

---

## Reviewer

Review suspicious events.

---

## Auditor

Read-only access.

---

# Dashboard Modules

- Dashboard Overview
- Exam Rooms
- Exam Sessions
- Camera Sources
- Recorded Analysis
- Live Monitoring
- Event Review
- Evidence Review
- Model Versions
- Performance Reports
- Audit Logs
- Settings

---

# Performance Goals

Research evaluations include:

- Precision
- Recall
- F1 Score
- mAP
- FPS
- Latency
- CPU Usage
- Memory Usage
- False Positive Rate
- False Negative Rate

---

# Ethical Considerations

This project follows responsible AI principles.

The system:

✅ Flags observable events

✅ Supports human review

✅ Preserves auditability

✅ Protects access to evidence

The system does NOT:

❌ Accuse students automatically

❌ Make disciplinary decisions

❌ Use facial recognition

❌ Infer emotions

❌ Infer intentions

❌ Infer protected characteristics

---

# Security

Security controls include:

- Authentication
- Authorization
- Session Protection
- Rate Limiting
- Secure Storage
- Audit Logging
- API Validation

Responsible disclosure:

Please report security issues privately to:

**md.moklasarrahmanbappy@gmail.com**

---

# Development Roadmap

## Version 1.0

- Person Detection
- Mobile Phone Detection
- Recorded Video Analysis

---

## Version 2.0

- Head Orientation Detection
- Tracking
- Suspicious Event Engine

---

## Version 3.0

- Live Surveillance Dashboard
- Real-Time Alerts
- Advanced Review Workflow

---

## Version 4.0

- Multi-Camera Support
- Advanced Analytics
- Enhanced Benchmarking

---

# Installation

Documentation will be available in:

```text
docs/
├── INSTALLATION_WINDOWS.md
├── CAMERA_SETUP.md
├── RECORDED_VIDEO_MODE.md
├── LIVE_SURVEILLANCE_MODE.md
├── ARCHITECTURE.md
├── EVENT_TAXONOMY_V2.md
├── EVIDENCE_ANNOTATION_SYSTEM.md
├── AUDIT_REPORT.md                 # consolidated audits (2026-09-07)
├── TECHNICAL_SUPPLEMENT.md        # orientation/tracking/benchmark guide
├── archive/                       # historical reports (27 files, not deleted)
```

---

# Testing

The project includes:

- Unit Testing
- Integration Testing
- Security Testing
- Performance Testing
- Research Evaluation

Verified 2026-12-09 (branch `cleanup/production-readiness`, integration pass):
`php artisan test` — 231 passed / 0 failed. Python `pytest` — 180 passed (run per-file; a single monolithic run exceeds 15 minutes on this CPU-only host). Ruff and Black clean; Pint clean; `composer validate` valid; `npm run build` passes (Tailwind v4 via `@tailwindcss/vite`; Bootstrap dashboard shell unchanged). Runtime spot-checks against the dev database (authorized data): playback and incident-review pages return HTTP 200; see `CHANGELOG.md` [0.9.1] and `docs/KNOWN_LIMITATIONS.md` for exact results and remaining limitations (e.g. re-upload required before re-analyzing assets whose files were cleared from local storage).

Verified 2026-12-10 (final remaining-work audit): full Laravel suite on current HEAD plus the audit change set — **266 passed (1061 assertions)**; targeted RemoteJobRecovery + ReportsIndex — **20 passed**. Python change-set scope — **224 passed in batches** (220 baseline + 4 new AI-auth tests; monolithic completion not claimed). Ruff/Black (92 files)/Pint/Composer/PHP syntax/Vite build/routes/migrations pass; AI health OK with model loaded. See `docs/FINAL_REMAINING_WORK_AUDIT.md`.

---

# Research Contributions

This project contributes:

1. AI-assisted examination surveillance framework.
2. Recorded-video and live-surveillance support.
3. Event-based human-review workflow.
4. Lightweight deployment strategy for resource-constrained institutions.
5. Practical evaluation of suspicious examination event detection.

---

# License

License information will be published after dependency and model-license compatibility review.

---

# Acknowledgements

Special thanks to:

- Risala Tasin Khan, PhD
- Jahangirnagar University
- Open Source Computer Vision Community
- Ultralytics
- OpenCV Contributors

---

# Contact

**Md Moklesar Rahman**

📧 md.moklasarrahmanbappy@gmail.com

Project Repository:

https://github.com/Md-Moklesar-Rahman-Bappy/AI-Classroom-Cheating-Detection-System

---

## Citation

If you use this project in academic work, please cite the project repository and associated thesis/dissertation 
## Reports & Trash (2026-12-09)
- Reports sidebar now opens the dedicated Reports Index (GET /reports, reports.index) listing reportable analysis jobs with summary cards, search/filter/pagination; job-scoped Events/Evidence links; report detail gains Print/All Reports. See docs/REPORTS_MODULE_AUDIT.md and docs/REPORTS_DASHBOARD_DESIGN.md.
- Trash redesigned as a unified, searchable, paginated table with guarded restore (parent/linked/physical-file checks) and restricted permanent deletion (only unlinked rooms/cameras). See docs/TRASH_MODULE_AUDIT.md and docs/TRASH_MANAGEMENT_DESIGN.md.

## Dashboard UX Modernization & Help Site Map (2026-12-10)
- Help Center gains an interactive, role-aware **System Site Map** (grouped by module, `Route::has` + authorization checked, current module highlighted, searchable accordion), a **Glossary**, and **role-specific shortcut cards** for the signed-in user's role(s). No fake links; internal API/debug routes are never listed. See `docs/HELP_SITEMAP_DESIGN.md`.
- Sidebar/footer/dropdown now **hide modules the user's role cannot open** (previously every link was shown to every role and led to 403s), gain the missing **Incidents** entry, and mark the active link with `aria-current="page"`.
- Trash restore/permanent-deletion blockers now carry explicit categories (**Missing physical file**, **Restore parent first**, **Parent missing**, **Linked records**, **retention restricted**, **protected audit history**) and permanent deletion eligibility is checked against real live+trashed FK children instead of blanket type bans (videos, jobs and evidence remain always retained). See `docs/TRASH_RESTRICTION_EXPLANATION.md` and `docs/TRASH_RESTORE_VALIDATION.md`.
- Responsive fixes validated in a real browser (9 pages × 9 viewports, 0 overflow/0 console errors): dashboard status cards below `sm`, glossary table fixed layout, long-link wrapping. See `docs/RESPONSIVE_UI_VALIDATION.md`, `docs/FULL_DASHBOARD_UX_FUNCTIONAL_AUDIT.md`, `docs/TABLE_BUTTON_AUDIT.md`, `docs/FINAL_DASHBOARD_QA_REPORT.md`.


## Unified Review Center (2026-12-10)
- **Review Center** (`GET /reviews`, sidebar: Detection & Review → Events / Review Center / Evidence) unifies the Smart Incident Review Queue with human review in one workspace: six tabs (Smart Review Queue default = pending high+medium, Pending Reviews, Reviewed Incidents, Needs Further Review, Review History, All Incidents incl. low/diagnostic) over the existing `IncidentGroup` / `DetectionEvent` / append-only `ReviewDecision` data. Decisions are recorded per raw event from the incident detail Human Review card (confirm suspicious / dismiss as normal / needs further review + notes), audited, and never overwrite earlier decisions; incident grouping and AI detection are unchanged and legacy `GET /incidents` routes remain valid. View: system_admin/exam_admin/reviewer/invigilator/auditor; record decisions: reviewer/system_admin/exam_admin (policy + role middleware). See `docs/UNIFIED_REVIEW_CENTER.md`.
