# Evidence Quality Model

**Phase 4: Evidence Quality Assessment**

## Evaluation Criteria

Evidence quality is assessed per detection event and per grouped incident. The model classifies evidence as **High**, **Medium**, **Low**, or **Insufficient Evidence**.

### Factors Evaluated

| Factor | Description |
|--------|-------------|
| Detector Confidence | YOLO confidence score (D1) or phone confidence (D2). Low confidence → lower quality. |
| Number of Supporting Observations | Count of observations meeting "supporting" criteria (e.g., sufficient frames with target state). Minimum threshold varies by rule. |
| Observation Quality | Bbox sharpness, aspect ratio, occlusion. Small/blurry bboxes → low quality. |
| Temporal Consistency | Frames where observation state remains stable over time; gaps > max_missing indicate instability. |
| Tracking Continuity | Presence of same temporary track ID across events; cross-track splits reduce continuity. |
| Occlusion | If object partially hidden for > max_missing frames without reappearance. |
| Missing Landmarks | No visible landmarks detected (head orientation only proxy). |
| Evidence Availability | Snapshot existence, file integrity, checksum. Missing files → insufficient. |
| Event Duration | Short events (< min_duration_frames) may lack depth; longer events provide more context. |

## Thresholds (Configurable)

- `min_supporting_observations`: default 8 (behavior rules)
- `max_missing_observations`: default 4 (orientation/tracking)
- `min_duration_frames`: default 10
- `confidence_threshold_yolo`: default 0.25 (person), 0.40 (phone)
- `quality_low`: bbox aspect ratio < 1.5 or size below threshold → low quality.
- `evidence_file_exists`: required for High quality.

Configuration stored in `settings.py` under `behaviors/`, exposed via FastAPI settings.

## Scoring Logic

```
score = w1 * conf_score + w2 * supporting_ratio + w3 * quality_factor + w4 * temporal_stability - w5 * missing_count

where:
  conf_score = detector_conf / 100   (0-1)
  supporting_ratio = supporting_obs / total_obs
  quality_factor = 1 if high-quality bbox else 0.5
  temporal_stability = 1 if no large gaps else 0.5
  missing_count = missing_obs / total_obs

Final classification:
  >= 0.7 -> High
  >= 0.4 -> Medium
  >= 0.2 -> Low
  < 0.2 -> Insufficient Evidence
```

Weights (`w1-w5`) can be tuned per event type. Default weights favor detector confidence and supporting observations.

## Example

- Person detection with YOLO conf=0.30, 12 supporting observations, good bbox → High.
- Mobile phone detection with conf=0.35, 6 supporting obs, blurry bbox → Medium.
- Seat leaving with absence 35 frames (>30), but no supporting observations → Low (insufficient).

All thresholds are configurable via `EVENT_CONFIGURATION_GUIDE.md`.

---
*Model derived from EVENT_ENGINE_V2.md, BEHAVIOR_EVENT_LIMITATIONS.md.*
