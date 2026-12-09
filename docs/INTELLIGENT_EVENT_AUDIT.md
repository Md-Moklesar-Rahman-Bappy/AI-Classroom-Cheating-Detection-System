# Intelligent Event Audit — Phase 1

> **2026-12-09 addendum:** the recommendations below were implemented in the
> corrective pass (EventGroupingService, EvidenceQualityService,
> IncidentPriorityService, Smart Review Queue). See
> `AI_PIPELINE_CORRECTIVE_AUDIT.md` and `INTELLIGENT_INCIDENT_IMPLEMENTATION.md`.
> Original text retained for traceability.

**Date:** 2026-09-07  
**Project:** AI Classroom Cheating Detection System  

## Executive Summary

A single recorded examination video can generate **400–500 detection events**. This is not practical for human review. The system must reduce review workload while preserving traceability, evidence integrity, and auditability.

## Why Hundreds of Events Are Generated

### 1. Duplicate Detections & Track ID Instability
- **Anonymous tracker (`SimpleCentroidTracker`)** produces unstable IDs when persons cross or are occluded (>10 frames missing). New `track_id` leads to separate buffers/resets, spawning duplicate event streams.
- **Cooldown logic** applies per `(track_id, event_type)` pair. If cooldown windows overlap across frames or jobs, suppression fails, leading to repeated alerts.
- **Temporal engine** emits behavior events (B1-B5) even when no detection occurs, inflating count.

### 2. Repeated Temporal-Rule Triggers
- **Repeated orientation / looking patterns** require sustained observation within a window (15 frames) and minimum supporting observations (8). When frame-by-frame detection fires many times before meeting thresholds, multiple B/B3/B5 events occur.
- **Leaving seat rule** uses absence >30 frames; if tracking loses and reappears quickly, two S3/B4 events may be emitted instead of one.

### 3. Frame-Skipping Interactions
- Recording pipeline captures **multiple snapshots** per frame (e.g., TwoFrameEvidence for S3/B4). Each snapshot can trigger its own event.
- YOLO confidence threshold (0.25) on low-res thumbnails causes false positives at edges.

### 4. Multiple Snapshots for Same Incident
- For each detected object, the system saves an evidence snapshot at every frame index. Without deduplication, these become separate records.

### 5. Event Synchronization Issues
- Laravel FastAPI job sync may resend events across sessions, causing duplication.
- No explicit grouping by analysis job + exam session + event type before review.

### 6. Low-Quality Observations
- Small bboxes (640×360 thumbnails) lead to low-quality evidence → classified as insufficient evidence (S2/S3).

## Key Findings from Existing Audits

| Area | Status |
|------|--------|
| Dashboard (Laravel) | Implemented (web.php routes, controllers, Blade tokens, Vite modules) |
| API (Laravel→FastAPI) | Implemented (AiServiceClient endpoints, Guzzle timeout) |
| AI Service (FastAPI) | Implemented (main.py routers, Uvicorn, Pydantic) |
| Tracking (SimpleCentroidTracker) | Implemented (max_distance 90, max_missing 15, process_every_n 3) |
| Evidence (snapshot + annotator) | Implemented (EventEvidence, EvidenceAnnotator) |
| Events (11 codes) | Implemented (taxonomy v2, rules, engine) |
| Database (MySQL) | Implemented (15 tables, migrations safe) |
| RBAC | Implemented (5 roles, 11 permissions) |

## Root Causes Identified

1. **No grouping**: Raw detections remain ungrouped; related events (same track, same incident) are not merged into incidents.
2. **Inadequate cooldown enforcement**: Cooldown only suppresses same `(track_id, event_type)` pairs; overlapping windows across frames allow duplicates.
3. **Missing deduplication service**: No `EventGroupingService` to consolidate related detections into grouped incidents.
4. **Evidence selection heuristic**: Best evidence chosen as first frame where criteria met, not necessarily most representative.
5. **Priority calculation absent**: No `IncidentPriorityService` based on evidence quality, temporal consistency, etc.

## Recommendations (Phase 3+)

- Implement `EventGroupingService` to group events by:
  - Analysis job
  - Exam session
  - Event type
  - Temporary track ID
  - Temporal proximity (within configurable window)
  - Event duration
  - Tracking continuity
- Add `DetectionEvent` model fields: `incident_group`, `source_event_ids`, `group_start_time`, `group_end_time`.
- Create `GroupedIncident` table linking raw events to groups.
- Introduce `EvidenceQuality` assessment per event.
- Build priority scoring via `IncidentPriorityService`.

---
*Prepared by Principal Computer Vision Engineer, Machine Learning Researcher, Laravel Architect.*
