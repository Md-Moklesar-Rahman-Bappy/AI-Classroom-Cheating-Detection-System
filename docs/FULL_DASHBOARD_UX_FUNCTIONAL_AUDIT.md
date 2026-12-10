# Full Dashboard UX / Functional Audit — 2026-12-10

Baseline at audit start: branch `cleanup/production-readiness`, HEAD `8ef3a42e59ddb36bdf5e60956e466f3cd37d4981`, with pre-existing uncommitted changes from a prior session (AI-service, `VideoAsset` physical-file helpers, `ProcessAnalysisJob`, reports test). Those were preserved, not reset. Baseline suite: **258 passed** before this session's edits.

## Page inventory (verified against `php artisan route:list`, 122 routes)

| Page | Route name | Controller / view | Required role | Status after this session |
|---|---|---|---|---|
| Dashboard | `dashboard` | DashboardController / dashboard.blade.php | any verified | OK; 320px card overflow fixed |
| Exam Rooms | `exam-rooms.*` | ExamRoomController | any verified (auth group) | OK |
| Exam Sessions | `exam-sessions.*` | ExamSessionController | any verified | OK |
| Camera Sources | `camera-sources.*` | CameraSourceController | any verified | OK |
| Live Monitoring | `live.*` | LiveController | system/exam admin, invigilator, reviewer, auditor | OK; sidebar link now role-gated |
| Video Assets | `video-assets.*` | VideoAssetController | view: ops roles (Policy); create/edit/del narrower | OK (see OPcache note below) |
| Analysis Jobs | `analysis-jobs.*` | AnalysisJobController | view: ops roles (Policy) | OK |
| Detection Events | `detection-events.*` | DetectionEventController + ReviewDecisionController | any verified (index/show/review); delete/restore: system/exam admin | OK |
| Incidents | `incidents.index/show` | IncidentController | any verified | OK; sidebar link added (was missing) |
| Evidence | `evidence.*` | EvidenceController | view/download: ops roles; delete/restore: system/exam admin | OK; sidebar link now role-gated |
| Playback | `playback.show/stream/tracks` | PlaybackController | `view` policy on VideoAsset | OK; job-scoped via analysis_job_id |
| Reports | `reports.index/show/download` | ReportController | REPORT_ROLES | OK; dedicated index, no redirect to jobs |
| Trash | `trash.*` | TrashController | index/restore: system/exam admin; force: system admin | Improved categorisation (see TRASH_* docs) |
| Metrics | `metrics.index` | route closure | any verified | OK |
| Model Versions | `model-versions.*` | ModelVersionController | any verified | OK |
| Users | `users.*` | UserController | system_admin (route middleware) | OK; sidebar/dropdown now match middleware |
| Audit Logs | `audit-logs.index` | AuditLogController | system_admin, auditor, exam_admin | OK; sidebar/footer links now role-gated |
| Security | `security.*` | SecurityController | system_admin | OK |
| Settings | `settings.index` | closure view | any verified | OK |
| Profile | `profile.edit/update/destroy` | ProfileController | auth | OK |
| Help Center | `help.index`, `help.documentation.*` | HelpController | any verified (admin guide: admins) | Site Map + glossary + role shortcuts added |

## Defects found and fixed this session

1. **Sidebar showed unauthorized modules** (Live, Evidence, Trash, Reports, Audit Logs, Video Assets, Analysis Jobs, Users via a non-existent `User` policy check) to every role, producing 403 dead-ends. Links are now hidden unless the role/policy allows them and the named route exists. `aria-current="page"` added to active links.
2. **Missing Incidents entry point** in the sidebar despite the route and help guides promoting it. Added under Detection & Review.
3. **No interactive site map** in Help. Added grouped, authorized, searchable sitemap + glossary + role shortcuts.
4. **320px horizontal overflow**: dashboard status cards used `col-6` at 320px (badge rows overflowed by 8px); help glossary table overflowed by 28px and a long support link by 24px. Fixed (full-width cards below `sm`, fixed-layout glossary table, `overflow-wrap:anywhere`).
5. **Trash permanent-deletion blockers were blanket type bans** (e.g. every user/model/event/session blocked with a "still linked" message even when nothing linked them). Blockers now check actual live+trashed FK children; videos/jobs/evidence remain always retained. Restore blockers now carry categories (Missing physical file / Restore parent first / Parent missing / Linked records).
6. **Dev-server stale-code 500 (environmental, not code)**: `/video-assets` returned 500 under `php artisan serve` because XAMPP Windows OPcache SHM persists across processes with `opcache.validate_timestamps=Off`, so the long-running server kept serving a `VideoAsset` class compiled before `isMissingPhysicalFile()` was added by the prior session. Fresh-process render succeeded (28,359 bytes) and the page returns 200 when the server is restarted / OPcache revalidation is enabled. **Action for developers: restart the dev server after model edits, or set `opcache.validate_timestamps=1` locally.**

## Verified healthy (no change needed)

- Reports: dedicated `reports.index` (not a redirect), detail + DomPDF download with HTML fallback labelled as HTML, print in detail view.
- Playback: events reached via `video_asset_id → analysis_jobs → detection_events.analysis_job_id`; other-video `job_id` ignored; protected range streaming with policy authorization.
- Trash restore: parent-first and missing-physical-file guards were already correct; confirmation dialogs and audit logging existed.
- Help search/FAQ/documentation authorization (allowlist + admin restriction) already enforced and tested.

## Browser validation summary

Real Edge (Playwright) against the dev server with OPcache disabled (to avoid the stale-SHM artefact above): 9 pages × 9 viewports (320×568 … 1920×1080) = 81 loads, **0 non-200, 0 page-level horizontal overflow, 0 console errors**; mobile sidebar opens at 390px. Screenshots were captured to a temp folder and **not** committed. See `docs/RESPONSIVE_UI_VALIDATION.md`.
