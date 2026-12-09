# Incident Priority Rules

**Phase 5: Incident Prioritization Service**

## Priority Levels

- **High**: Review immediately. Strong evidence, clear behavior pattern, low false-positive risk.
- **Medium**: Review within next business day. Moderate evidence, some uncertainty or partial support.
- **Low**: Schedule for later review. Weak evidence, insufficient observations, high missing count.

## Scoring Factors

Priority is computed from:

1. **Evidence Quality** (EVIDENCE_QUALITY_MODEL.md)
2. **Temporal Consistency** (Behavior rules: stable over time vs. gaps)
3. **Event Type Relevance** (Detection categories tied to cheating indicators)
4. **Observation Completeness** (supporting vs. missing observations)
5. **Configured Examination Rules** (job-specific thresholds)

### Formula (simplified)

```
priority_score = 
    0.4 * evidence_quality_score +
    0.25 * temporal_stability_score +
    0.15 * event_type_weight +
    0.1 * observation_completeness_score

where:
  - evidence_quality_score ∈ [0,1] from EVIDENCE_QUALITY_MODEL.md
  - temporal_stability_score ∈ [0,1] (1 if no >max_missing gap, else 0.5)
  - event_type_weight: D1(Person) high=1.0, B1/B2/B3/B4 medium=0.7, S1 neutral=0.3
  - observation_completeness_score = supporting_obs / total_obs
```

## Thresholds (Default)

| Score Range | Level |
|-------------|-------|
| ≥ 0.75      | High   |
| 0.50 – 0.74 | Medium |
| 0.30 – 0.49 | Low   |
| < 0.30      | Insufficient Evidence |

## Example Calculations

- **High priority**: Person detected with YOLO conf≥0.25, 12+ supporting obs, continuous tracking → score ~0.78.
- **Medium priority**: Mobile phone detected, 6 supporting obs, blurry bbox → score ~0.55.
- **Low priority**: Seat leaving after 35 frames absence but only 2 supporting obs → score ~0.32.

## Configuration

- Event type weights can be adjusted per job in `jobs/service/config.json`.
- Temporal stability weight can vary by analysis job (e.g., recorded video may have higher stability).

---
*Rules derived from EVENT_ENGINE_V2.md, TEMPORAL_EVENT_RULES.md.*
