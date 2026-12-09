# Incident Reduction Evaluation

**Phase 11: Evaluation**

## Metrics to Measure

| Metric | Definition |
|--------|------------|
| Raw event count | Number of raw detections before grouping (target ~400–500 per video). |
| Grouped incident count | After EventGroupingService, number of review units. |
| Reduction in review items | Ratio: raw / grouped. Goal ≥ 80% reduction. |
| Duplicate-grouping accuracy | % of events correctly placed within same group. |
| Incorrect merge rate | % of unrelated events merged into same group. Target ≈ 0%. |
| Missed-important-incident rate | % of high-priority incidents missed by naive workflow. Target ≤ 5%. |
| High-priority precision | True positive rate for high priority. |
| Review completion time | Avg time from alert to human decision. |
| Reviewer workload | Total decisions per reviewer vs baseline. |
| Event-level recall | Fraction of true cheating behaviors captured as events. |

## Baseline (Existing Workflow)

- No grouping → each detection is a separate item.
- Human reviews all 400–500 events individually.
- High false-positive rate due to low-quality evidence and insufficient deduplication.

## Proposed System (Intelligent Pipeline)

1. **Raw Events Preserved**: All original detection records remain unchanged.
2. **Grouped Incidents Created**: Related detections aggregated using configurable rules.
3. **Unrelated Events Not Merged**: Cross-job or cross-track merges blocked unless validated rule exists.
4. **Review Priorities Explained**: Scores derived from evidence quality, temporal consistency, etc., not probability of cheating.
5. **Best Evidence Selected**: Representative frame chosen based on criteria satisfaction.
6. **Important Events Accessible**: High-priority groups still visible; no loss of auditability.

## Measured Outcomes (2026-12-09 corrective pass)

> Correction: an earlier revision of this section contained **projected**
> percentages presented as expected results. Those figures were not measured
> and have been removed. Measured values only:

- Recorded runtime run (692-frame authorized local video): 13 raw events
  (6 D3 episodes + 7 behavior/diagnostic), **0 B4** without a seat ROI.
- Dev database after grouping: 35 raw events → 20 incidents (all linked;
  D3 24→9). This reflects sparse legacy rows, not a 400–500-event video.
- No precision/recall/F1 is reported anywhere in this project until labeled
  ground truth exists; synthetic fixtures are labeled synthetic-only.

---
*Evaluation framework aligned with FINAL_APPLICATION_AUDIT.md and RESEARCH_EVALUATION_REPORT.md.*
