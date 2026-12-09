# Reports Module Audit

Date: 2026-12-09 · Branch: `cleanup/production-readiness`

## Root cause (Reports sidebar opened Analysis Jobs)

In `dashboard/resources/views/layouts/bootstrap.blade.php` the Reports nav item was hardcoded to the Analysis Jobs index:

```blade
<a class="nav-link {{ request()->routeIs("reports.*") ? "active" : "" }}" href="{{ route("analysis-jobs.index") }}">Reports</a>
```

No `GET /reports` / `reports.index` route existed (`php artisan route:list --name=reports` showed only `reports.show` and `reports.download`, both nested under `analysis-jobs/{analysisJob}/report`). The sidebar therefore sent users to Analysis Jobs, while the active-state check (`reports.*`) could never match the index. There was no redirect — the link target itself was wrong, and the Reports Index page/view did not exist.

## Existing workflow (preserved)

- Reports are generated dynamically from `AnalysisJob` records; there is **no reports table** (verified in migrations/schema), and none was created.
- `ReportController@show` (`reports.show`) renders job/session/video/model/config/events/metrics with the Responsible-AI disclaimer; `download` (`reports.download`) streams DomPDF when installed, otherwise an HTML attachment fallback (DomPDF is **not** installed in this environment).
- `show`/`download` already wrote `report_viewed` / `report_downloaded` audit entries.

## Authorization findings

- Report routes previously had **no route middleware**; only the controller checked roles (`system_admin, exam_admin, reviewer, auditor`) — `invigilator` was excluded even though `AnalysisJobPolicy` and the Evidence routes include it.
- There is no per-session ownership/tenant column in the schema, so authorization is role-based (global). No cross-session scoping exists to enforce; this is documented rather than fabricated.
