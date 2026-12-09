# Reports Dashboard Design

## Route and access

- `GET /reports` → `ReportController@index`, route name `reports.index`
- Middleware: `auth`, `verified`, `role:system_admin,exam_admin,invigilator,reviewer,auditor` (same list now also guards `reports.show`/`reports.download`; controller re-checks defence-in-depth)
- Existing detail/download routes under `analysis-jobs/{analysisJob}/report` are unchanged in URL/name.

## Page (Dashboard Design System V3, `layouts.bootstrap`)

- Title "Analysis Reports", layout breadcrumb, Responsible-AI notice (alerts are not proof of misconduct).
- Summary cards computed from live data: Total Reportable Jobs, Completed Reports, Pending Reviews (jobs with ≥1 pending event), Reviewed Reports (jobs with events, none pending), Failed Jobs.
- Search (job ID, correlation/remote ID, session name, model name/version, video filename), filters for analysis status and source type (options derived from distinct DB values), clear-filters, pagination (15/page, query string preserved).
- Responsive table (desktop) + card list (mobile): SL, Report/Job ID, Exam Session (+room), Source Type, Model Version, Analysis Status (+failure reason for failed), Review Status derived from event counts, Completed Date, Actions.
- Actions are only rendered when functional: View Report + Download only for `completed`/`failed` jobs (otherwise "Report pending"); Job, Events (`detection-events.index?analysis_job_id=`), Evidence (`evidence.index?analysis_job_id=`) always. The `analysis_job_id` filter was added to both index controllers.
- Report detail gained Print (`window.print()`) and "All Reports" links; all existing report content (session, job, video, model, config, remote metadata, events, metrics, disclaimer) is preserved. Download remains DomPDF-if-available / HTML-attachment fallback — labelled "Download", not "PDF", because DomPDF is not installed.
- Empty state distinguishes "no jobs at all" from "no matches for filters".

## Audit logging

`report_index_viewed` (with filter metadata), plus existing `report_viewed` / `report_downloaded`.
