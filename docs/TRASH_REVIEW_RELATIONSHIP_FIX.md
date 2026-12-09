# Trash Review Decision Relationship Fix

Date: 2026-12-09 · Branch: `cleanup/production-readiness` · Severity: critical hotfix (Trash page crash)

## Symptom

`GET /trash` returned HTTP 500:

```
BadMethodCallException: Call to undefined method App\Models\ReviewDecision::event()
TrashController.php:359  (linkedSummary, AnalysisJob case)
TrashController.php:115  (index loop calling linkedSummary)
```

## Root cause

`dashboard/app/Models/ReviewDecision.php` defined **no Eloquent relationships at all**, while
`TrashController::linkedSummary()` counts linked reviews for a trashed `AnalysisJob` with:

```php
ReviewDecision::whereHas('event', fn ($q) => $q->withTrashed()->where('analysis_job_id', $record->id))->count()
```

The crash only fired when at least one trashed `AnalysisJob` existed, because `linkedSummary()`
runs per trashed row in `index()`. Existing Trash tests never trashed a job *and* then loaded the
index, so the defect escaped. The FK itself was always correct:
`review_decisions.detection_event_id → detection_events.id`
(migration `2026_08_30_132716_create_phase5_foundation_tables`, cascadeOnDelete; a *soft* delete of
the event therefore retains its review history).

## Fix (no Trash rebuild, no data change)

`App\Models\ReviewDecision` gained the missing relationships, following the conventions of the
neighbouring models (`DetectionEvent::job()/analysisJob()`, `EventEvidence::event()`):

| Method | Relation | FK |
|---|---|---|
| `event()` | `BelongsTo DetectionEvent` | `detection_event_id` |
| `detectionEvent()` | alias of `event()` | `detection_event_id` |
| `session()` | `BelongsTo ExamSession` | `exam_session_id` |
| `examSession()` | alias of `session()` | `exam_session_id` |
| `reviewer()` | `BelongsTo User` | `reviewed_by` |

`TrashController` was **not** modified: every relationship/FK column it uses was audited and found
correct (`EventEvidence::event()` exists; all direct FK filters — `exam_room_id`,
`exam_session_id`, `camera_source_id`, `video_asset_id`, `model_version_id`, `analysis_job_id`,
`detection_event_id`, `created_by`, `reviewed_by` — exist in the migrations; all 9 Trash types use
`SoftDeletes`; authorization, restore blockers, permanent-delete restrictions and audit logging
were re-verified unchanged).

## Review-decision integrity (verified)

- Soft-deleting a `DetectionEvent`/`AnalysisJob` never deletes `ReviewDecision` rows (no `SoftDeletes`
  on the model, no cascade from soft deletes); counts survive trash and restore.
- Restore (`restoreBlocker` + `$record->restore()`) touches only the trashed record — decisions,
  notes and `detection_events.review_status` are preserved verbatim (tested through the real
  reviewer → trash → restore flow).
- Permanent deletion of jobs/events/evidence/video/sessions/users/model versions remains
  **restricted** by `permanentBlocker()`, so review history cannot be silently destroyed; only
  unlinked leaf rooms/camera sources can be force-deleted.
- Linked-count arguments in Trash now resolve: trashed job → `N event(s) · N evidence · N review(s)`,
  trashed event → `N evidence · N review(s)` (including reviews of soft-deleted events via
  `withTrashed()` in the `whereHas`).

## Runtime verification

- `GET /trash` as `system_admin` on the **development database** (2 trashed jobs present): **HTTP 200**,
  "Trash Management" rendered. Also HTTP 200 on the pre-existing `artisan serve` (port 8000) after
  the OPcache note below.
- Empty Trash, deleted VideoAsset/AnalysisJob/DetectionEvent/EventEvidence, linked ReviewDecision,
  missing physical video (restore blocked), and restricted records are covered by tests (below).

### Operational note — OPcache on this Windows/XAMPP dev box (not a code defect)

`C:\xampp\php\php.ini` sets `opcache.validate_timestamps=0`, and on Windows all PHP processes with
the same (empty) `opcache.cache_id` **share one OPcache segment**. A long-running dev server started
before this fix therefore kept serving the old `ReviewDecision` class — and a freshly started server
attached to the same stale segment and showed the same crash, while CLI/tests (OPcache CLI off) were
already fixed. Remedies: restart the dev server, or reset the shared cache once (e.g. request a
one-off `opcache_reset()` script via the running server, then delete it). Production Apache/FPM
deployments should keep `validate_timestamps` semantics appropriate to their deploy process
(restart/reload on deploy) — this environment quirk is dev-only.

## Tests

New `dashboard/tests/Feature/TrashReviewDecisionRelationshipTest.php` (12 tests, 92 assertions):
relationship resolution incl. the exact crashing `whereHas('event', …->withTrashed())` query;
index loads with a trashed job + linked reviews (original crash); linked counts on job and event;
deleted event/evidence display; restore preserves decisions; permanent delete respects
dependencies and preserves history; unauthorized access denied; audit that every relationship used
by Trash/human-review returns an Eloquent `Relation`; filters; missing-video blocker; existing
AnalysisJob and human-review (reviewer POST → trash → restore) flows intact.

Results: `php artisan test` **247 passed** (919 assertions), Trash suites 25 passed.
`vendor/bin/pint --test` clean on changed files (full-repo Pint still reports the parallel
session's uncommitted `ProcessAnalysisJob.php`/`FinalStabilityTest.php` — untouched here).
`composer validate` OK; `npm run build` OK; `php artisan route:list --path=trash` shows the 5
expected routes. No migration was added or run (`migrate:fresh` not used; dev data preserved).

## Files changed

- `dashboard/app/Models/ReviewDecision.php` — added `event()`, `detectionEvent()`, `session()`,
  `examSession()`, `reviewer()`.
- `dashboard/tests/Feature/TrashReviewDecisionRelationshipTest.php` — new regression suite.
- Docs: this file; `docs/TRASH_MODULE_AUDIT.md`; `docs/TRASH_MANAGEMENT_DESIGN.md`;
  `docs/DATABASE_DESIGN.md`; `CHANGELOG.md` ([0.9.2]).
