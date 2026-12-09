# Smart Review Workflow

**Phase 9: Review Workflow**

## View Incident

- Navigate to **Intelligent Incident Review Dashboard**.
- Filter by Priority, Event Type, Track ID, Time Range.
- Select incident → view summary cards (Raw Events, Grouped Incidents, High/Medium/Low priority).

## Actions Supported

| Action | Description |
|--------|-------------|
| View incident details | Full timeline, source events, grouping rule version. |
| View supporting detections | List raw detection IDs and frames. |
| View best evidence | Highlight frame with highest quality, minimal occlusion. Optional short clip. |
| Confirm suspicious | Mark as confirmed cheating (requires human authorization). |
| Dismiss as normal | Bulk dismiss only for authorized reviewers after explicit confirmation. |
| Add reviewer note | Annotate observations, reasoning, or flag concerns. |

## Bulk Operations

- Authorized reviewers can bulk dismiss only after explicit confirmation per incident.
- No bulk confirmation of misconduct allowed.

## Audit Trail

Every decision is logged in `review_decisions` table:
- Decision type (confirm/dismiss/needs_review)
- Reviewer ID
- Timestamp
- Reason code
- Previous state preserved (no overwrite).

---
*Workflow integrated with Laravel dashboard (web.php routes) and FastAPI job sync.*
