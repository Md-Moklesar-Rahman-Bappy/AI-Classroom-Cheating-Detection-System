# AI Pipeline Corrective Audit (2026-12-09)

Initial state: branch `cleanup/production-readiness`, HEAD
`b10f729250581de5aca4de3cdc22d9ae5fdc929e`. The working tree was **not clean**
at audit start: a prior session had left uncommitted Python changes
(15 modified files, `app/rendering/boxes.py` and 7 docs untracked). Those
changes were audited, kept where correct, and completed — not discarded.

## Capability classification

| Capability | Status |
|---|---|
| YOLO11n detection, frame skipping (every 3rd) | Implemented, runtime-validated |
| SimpleCentroidTracker | Implemented; stale-track lifecycle corrected in this pass |
| geometric-v1 orientation | Implemented; `backward` now height-gated (still a weak heuristic) |
| mediapipe-headpose-v1 | Implemented opt-in behind interface; feasibility-limited (see MEDIAPIPE_FEASIBILITY.md) |
| Temporal rules B1–B5/S3 | Implemented; B4 ROI-gated, buffer-gap reset added |
| D3 multi-person | Corrected: episode-based, individual boxes, informational |
| EvidenceManager/annotator | Implemented; D3 individual boxes, S3/B4 dashed last-known |
| Laravel sync (ProcessAnalysisJob) | Implemented; incident grouping hook added |
| Incident grouping/quality/priority | **New in this pass** (Laravel services + migration) |
| Smart Incident Review Queue | **New in this pass** (`/incidents`) |
| Playback | Bug fixed: was querying nonexistent `detection_events.video_asset_id` |
| ByteTrack | Evaluated, **not adopted** (see TRACKING_STABILITY_REPORT.md) |
| Labeled accuracy evaluation | Blocked: no authorized labeled ground truth in repo |

## Confirmed root causes (source-verified)

1. **B4 from absence alone** — `LeavingSeatRule.mark_missing` emitted B4 purely
   from missing frames; S3 and B4 raced on the same signal.
2. **D3 union box** — `create_d3_events` built min/max union over all persons.
3. **Dead IoU in D3** — overlap result computed, then ignored (count check returned).
4. **Stale tracks fed temporal rules** — tracker `update()` returned unmatched
   (missing>0) tracks; recorded/live loops treated them as detections.
5. **Same signal, many labels** — lost track could surface as S3, B4, or feed
   B3 buffers after a gap.
6. **400–500 raw events/video** — no grouping; every cooldown expiry a new row.
7. **Playback broken** — queried a column that does not exist.

## Files inspected (representative)

AI: `app/events/{rules,models,taxonomy}.py`, `app/behaviors/{rules,engine,config,models}.py`,
`app/tracking/centroid_tracker.py`, `app/orientation/geometric.py`,
`app/rendering/{renderer,boxes}.py`, `app/evidence/annotator.py`,
`app/jobs/service.py`, `app/live/session.py`, `app/config/settings.py`, tests.
Laravel: models `DetectionEvent/AnalysisJob/VideoAsset/EventEvidence/ReviewDecision`,
`ProcessAnalysisJob`, `PlaybackController`, `DetectionEventController`, routes,
migrations, playback/incident-relevant Blade views, tests.
