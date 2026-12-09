# Intelligent Incident Implementation

Laravel services in `dashboard/app/Services/Incidents/`:

- **EventGroupingService** — groups raw `detection_events` of one analysis job
  by (event type, temporary track role, ≤30s gap; env `INCIDENT_GROUP_GAP_SECONDS`).
  D3 is scene-level (track role 0). Writes `incident_groups` rows and additive
  columns on events (`incident_group_id`, per-event quality/priority/reasons,
  `grouping_config_version=incident-grouping-v1`). Idempotent: `grouping_key`
  = sha256(version|job|type|track|first event id|start frame), `updateOrCreate`.
  Never merges across jobs, types, or tracks; never deletes events; never
  touches `review_status`/`reviewed_by`/`reviewer_note` or `review_decisions`
  (group review status is *derived* from member events).
- **EvidenceQualityService** — high/medium/low/insufficient from observable
  support only (evidence presence, duration, detector confidence as one input).
  This is temporal evidence quality, not a probability and not raw YOLO confidence.
- **IncidentPriorityService** — high/medium/low with reason codes. D3⇒low
  (`informational_scene_observation`), S3⇒low (`diagnostic_tracking_state`),
  B4⇒medium cap (`experimental_seat_departure_capped`), D1/S1/S2⇒low,
  insufficient⇒low, high quality⇒high, medium⇒medium.
  Priority = review sooner; never presented as a cheating score/probability.
- **BestEvidenceSelector** — scores evidence by checksum presence, snapshot
  type, resolution, and distance to the incident frame window; group stores
  `best_evidence_id`. First frame is not the default.

Trigger points: automatically after event/evidence sync in
`ProcessAnalysisJob` (failure is logged, sync still completes), or manually
via `php artisan incidents:group {jobId|--all}` (idempotent).

Dev-database evidence (2026-12-09, after additive migration, no fresh):
35 raw events → 20 incidents, all 35 events linked. Legacy rows: D3 24→9
incidents (low), S3 5 (low), B4 5 (medium cap; predate ROI gating), B3 1 (low).
See also EVENT_GROUPING_ARCHITECTURE.md, EVIDENCE_QUALITY_MODEL.md,
INCIDENT_PRIORITY_RULES.md (earlier design notes, kept).
