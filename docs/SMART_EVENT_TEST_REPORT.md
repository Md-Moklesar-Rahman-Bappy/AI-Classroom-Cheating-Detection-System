# Smart Event Test Report

**Phase 12: Automated Tests**

## Test Coverage Areas

1. Duplicate event grouping
2. Separate incident preservation (no merging of unrelated events)
3. Different tracks
4. Different event types
5. Different analysis jobs
6. Grouping-window boundaries
7. Tracker ID changes
8. Missing timestamps
9. Missing evidence
10. Low-quality evidence
11. High-quality evidence
12. Priority calculation
13. Confidence handling
14. Temporal-rule score handling
15. Raw-event traceability
16. Existing human decisions preservation
17. Unauthorized review prevention
18. Bulk dismiss authorization
19. Pagination
20. Filters
21. No event loss during regrouping
22. Idempotent regrouping
23. Existing event synchronization
24. Existing evidence synchronization
25. Recorded-video end-to-end regression

## Test Scripts Already Exists

- `audit_v2.py` – audits detection_events, event_evidence.
- `query_events.py` – queries job events and evidence.
- `check_job5.py`, `check_evidence_files.py`, `check_ai_evidence.py` – validation helpers.
- `generate_v2.py`, `fix_tests.py`, `fix_tests2.py` – test generation/updates.

## Planned New Tests

| Test | Description |
|------|-------------|
| `test_grouping_window_boundaries` | Verify groups formed within/outside configured window. |
| `test_tracker_id_changes` | Ensure new track_id resets buffer correctly. |
| `test_missing_timestamps` | Handle missing start_at_frame/timestamp gracefully. |
| `test_low_quality_evidence` | Classify as Insufficient Evidence when bbox low quality. |
| `test_high_quality_evidence` | Classify as High when confidence high & supporting obs present. |
| `test_priority_calculation` | Compute priority scores for sample incidents. |
| `test_confidence_handling` | YOLO conf≥0.25 triggers D1; <0.25 does not. |
| `test_temporal_rule_score` | B1/B2/B3/B5 emit based on orientation switches. |
| `test_raw_event_traceability` | All raw IDs linked to group via foreign keys. |
| `test_existing_decisions_preserved` | Review decisions unchanged after regrouping. |
| `test_unauthorized_review_denial` | Non-authorized users cannot bulk confirm. |

## Execution Plan

Run existing Laravel/Python tests first (`php artisan test`, `pytest`). Then execute new scripts:

```bash
python audit_v2.py          # audit current state
python generate_v2.py       # regenerate docs from data
python check_*.py           # validation checks
```

All tests should pass without fabricating accuracy values.

---
*Test suite integrated with CI pipeline (GitHub Actions).*
