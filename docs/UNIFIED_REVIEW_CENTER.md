# Unified Review Center

**Date:** 2026-12-10 · **Branch:** `cleanup/production-readiness`

## Purpose

The Smart Incident Review Queue previously lived as a standalone **Incidents**
module (`GET /incidents`), while human review decisions were recorded from the
per-event page (`GET /detection-events/{id}`). The **Review Center**
(`GET /reviews`, route name `reviews.index`) unifies both into one human-review
workspace. Incident grouping and AI detection logic are unchanged; no incident
records are duplicated and no review decisions are deleted or overwritten.

## Pre-change architecture (audit findings)

- `IncidentGroup` (grouped episode) `hasMany` `DetectionEvent` via
  `detection_events.incident_group_id`. Grouping is produced by
  `EventGroupingService` (idempotent via `grouping_key`); an incident's
  `review_status` (`pending` / `partially_reviewed` / `reviewed`) is derived
  from its member events' `review_status` values.
- `ReviewDecision` is append-only and belongs to a **single**
  `DetectionEvent` (`detection_event_id`, `exam_session_id`, `reviewed_by`,
  `decision`, `note`). Decisions are created by
  `ReviewDecisionController@store` (`POST /detection-events/{id}/review`),
  which also updates the event's `review_status` / `reviewed_by` /
  `reviewed_at` / `reviewer_note` and writes an `event_reviewed` audit log.
- There was **no** `/reviews` route, no incident-level decision record, and no
  policy for incidents/reviews. Authorization was `role:` middleware plus
  inline `hasAnyRole` checks in controllers.
- The event detail page rendered the decision form to **all** authenticated
  users; the server correctly returned 403 for `invigilator`/`auditor`, but
  unauthorized users saw an action they could not use.

## Review Center structure

`ReviewCenterController@index` renders `resources/views/reviews/index.blade.php`
(Dashboard Design System V3, `layouts/bootstrap`) with six server-rendered,
keyboard-accessible tabs selected by `?tab=`:

| Tab (`tab=`) | Query over existing data |
|---|---|
| `smart` (default) | `review_priority` high/medium and `review_status != reviewed` — the Smart Review Queue |
| `pending` | `review_status = pending` |
| `reviewed` | `review_status = reviewed` |
| `needs_review` | incidents having a linked event with `review_status = needs_further_review` |
| `history` | `ReviewDecision` records (append-only), newest first, with reviewer/event/incident links |
| `all` | all incident groups, including low-priority and diagnostic (S3) items |

Incident tabs show Priority, Event Type, Track ID, Evidence Quality, Best
Evidence (scaled thumbnail + link), Review Status and Actions. The existing
filters (event type, priority, evidence quality, review status, track ID,
analysis job, time range) are preserved across tabs; pagination is 15/page.

## Human review flow

- **Decision point unchanged:** `POST /detection-events/{id}/review`
  (`detection-events.review`) with `decision` ∈
  `confirmed_suspicious` / `dismissed_normal` / `needs_further_review` and an
  optional reviewer note (max 500 chars).
- The incident detail page (`incidents.show`, existing route) now hosts a
  **Human Review** card: per-event decision forms (confirm suspicious / dismiss
  as normal / needs further review + notes), prior decisions per event, best
  evidence preview, playback link. Posting with `from_review_center=1` returns
  to the Review Center tab; otherwise the historic redirect to the event detail
  page is preserved.
- After a decision, the parent incident's derived `review_status` is re-synced
  from its member events (same derivation the grouping service uses) and the
  `event_reviewed` audit entry records `decision`, `review_decision_id` and
  `incident_group_id`. Earlier decisions are never modified.
- Nothing auto-classifies a person as cheating: priority is a review-ordering
  aid only, and copies throughout the UI state that an AI alert is not proof of
  misconduct.

## Authorization

| Capability | Roles |
|---|---|
| View Review Center, incidents, incident detail, evidence | `system_admin`, `exam_admin`, `reviewer`, `invigilator`, `auditor` |
| Record a review decision | `reviewer`, `system_admin`, `exam_admin` |

Enforced server-side with the `role:` middleware on `GET /reviews` and on
`POST /detection-events/{id}/review`, the new
`App\Policies\IncidentGroupPolicy` (`viewAny`/`view`/`reviewIncidents`/
`review`, used by `ReviewCenterController` and the views), and the retained
controller check in `ReviewDecisionController`. Read-only roles
(`invigilator`, `auditor`) never see decision forms. Role-less verified users
receive 403; guests are redirected to login.

## Navigation

Sidebar **Detection & Review** is now: **Events → Review Center → Evidence**
(Trash and Reports entries unchanged). The topbar “Reviews” shortcut points to
the Review Center. The Help Center site map lists both the preserved Smart
Incident Review queue and the Review Center.

## Backward compatibility

- `GET /incidents` (`incidents.index`) and `GET /incidents/{id}`
  (`incidents.show`) are unchanged and fully functional.
- `POST /detection-events/{id}/review` keeps its name, validation and default
  redirect; `DetectionEvent.review_status` semantics are unchanged.
- No migrations: the Review Center reads `incident_groups`,
  `detection_events` and `review_decisions` as they are.

## Responsive behaviour

Tabs are horizontally scrollable link-tabs with `role="tablist"`,
`aria-selected` and Arrow/Home/End key navigation. Tables sit in
`.table-responsive` containers inside cards (page-level horizontal overflow is
avoided at 320px widths; the table region itself scrolls), action buttons wrap,
evidence thumbnails are fluid-width, and KPI cards stack on small screens.
Design tokens and breakpoints are those of Design System V3
(`layouts/bootstrap.blade.php`); responsive primitives are asserted by
`UnifiedReviewCenterTest`.

## Tests

`dashboard/tests/Feature/UnifiedReviewCenterTest.php` (14 tests): center loads
with all six tabs; Smart Queue default; pending/reviewed/needs-further-review/
all filters; existing incident routes valid; decisions preserved + incident
status synced; unauthorized roles denied recording (403) but allowed read-only
view; all five roles may view, role-less denied; guest redirect; decisions
audited; pagination; mobile layout primitives.

Run:

```
php artisan test
vendor/bin/pint --test
composer validate
npm run build   (npm.cmd on Windows PowerShell)
```
