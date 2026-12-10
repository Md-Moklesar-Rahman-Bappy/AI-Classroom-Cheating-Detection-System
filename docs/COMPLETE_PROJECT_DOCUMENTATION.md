# Complete Project Documentation — Markdown Source

This is the intermediate reviewed Markdown source used to generate:
`AI_Classroom_Cheating_Detection_System_Complete_Documentation.docx`

Content verified against repository state (commit feat/ui). All claims trace to verified source files (see docs/audit/COMPLETE_DOCUMENTATION_SOURCE_AUDIT.md). No private paths, secrets, videos, datasets, or model weights included. Real-data evaluation blocked. Synthetic/non-identifiable evaluation only.

For full content see the DOCX file (59.6 KB, 627 paragraphs, 292 headings, all required sections 1-285 plus front matter and appendices).

## UI-FINAL — 2026-08-31 — Production-Grade Redesign

Landing (`/`): Hero (YOLO + ByteTrack badge, surveillance mock, REC, AI Notice), feature cards (8), architecture preview (6-step flow Video→AI→Events→Evidence→Review→Report), Responsible AI + Review workflow cards, implementation status (verified/pending), research contributions, footer with Login/Register/GitHub/Docs. No Laravel welcome. Mobile 360/375/390/768 no overflow, offcanvas sidebar on mobile, fixed on desktop.

Auth (`login`/`register`/`forgot-password`/`reset-password`/`verify-email`/`confirm-password`): guest layout (brand panel + illustration), password visibility toggle (eye/eye-slash, aria-pressed), register confirm toggle + strength indicator (bar + text + req checklist client-only), server truth note, mobile responsive, focus ring, proper labels/aria.

Profile (`/profile`): dashboard shell, avatar (initials), human-readable role badge (description), verification badge, joined date + ID, stats (Created Jobs / Reviews / Audit Activity via models), Security section (email verification, password age, role, audit), password visibility toggles (current/new/confirm + delete modal), delete guard (blocks last system_admin).

Dashboard (`/dashboard`): KPIs, AI/DB/Camera/Queue status (text+color+icon, never color alone), System Health, Quick Actions, Event Trend Chart (Chart.js line, last 7 days grouped by DATE(created_at)), Live Monitoring placeholder, Recent Alerts (latest 5 + link to filtered Events). Data never invented; empty states shown.

Shell (`layouts/bootstrap`): design tokens (sidebar #0F172A, primary #2563EB, etc.), Inter + JetBrains Mono, sidebar offcanvas (transform translate on <992, backdrop blur), collapse toggle desktop, sticky topbar, skip-link, AI Notice, focus-visible outline, responsive breakpoints verified.

Other pages: Video Assets, Analysis Jobs, Events, Evidence, Reviews (show with Machine Observation / Evidence / Human Decision + audit), Reports (show + download), Metrics (KPIs + throughput canvas + per-job table with mobile cards), Audit Logs (filter + table + mobile cards). All use same tokens, accessible labels, pagination.

Validation: `php artisan test` 160 passed, `npm run build` (vite 7.3.6, 59 modules, manifest + css 45kB + js 107kB).

Screenshots: see `docs/screenshots/` (landing, login, register, profile, dashboard with trend chart, video-assets, analysis-jobs, events, evidence, reviews, reports, metrics, audit-logs) at 360x800 375x812 390x844 768x1024.

## Final Integration — 2026-12-09 (cleanup/production-readiness)
Consolidates the AI corrective pass (commit `484037b`: seat-departure/B4 separation, D3 individual person boxes, stale-track cleanup, temporal consistency, incident grouping, evidence quality/priority, best-evidence selection, Smart Review Queue, playback via `VideoAsset → AnalysisJob → DetectionEvent`) with integration fixes:
- LoginProtectionService cache normalization + numeric block checks + constructor-IP pair keys; SecurityController unblockPair request contract; security view real column names; dual-mode `layouts/app` ($slot + content section).
- Tailwind v4 build migration (`@tailwindcss/vite`, CSS-first theme/forms, autoprefixer-only PostCSS); Bootstrap dashboard shell unchanged.
- Test repairs: SecurityCenter/BulkDelete role assignment via custom `roles()->sync()`, BulkDelete fixtures under RefreshDatabase, EvidenceImport production submit flow mock.
- Verification (exact): Laravel `php artisan test` 231 passed / 0 failed; Python 180 passed (per-file; monolithic run >15 min); Ruff clean; Black clean; Pint clean; `composer validate` valid; `npm run build` passes (CSS 37.62 kB, JS 104.80 kB).
- Runtime (dev DB, authorized data only): job 16 completed with 35 events / 35 evidence / metrics / 20 incident groups (idempotent regroup verified); playback + incidents pages HTTP 200; AI service `/api/v1/health` OK with model loaded. Fresh re-analysis of video 4 is blocked because its upload file is absent from local storage (see KNOWN_LIMITATIONS); no measurements fabricated.

## Reports & Trash (2026-12-09)
- Reports sidebar now opens the dedicated Reports Index (GET /reports, reports.index) listing reportable analysis jobs with summary cards, search/filter/pagination; job-scoped Events/Evidence links; report detail gains Print/All Reports. See docs/REPORTS_MODULE_AUDIT.md and docs/REPORTS_DASHBOARD_DESIGN.md.
- Trash redesigned as a unified, searchable, paginated table with guarded restore (parent/linked/physical-file checks) and restricted permanent deletion (only unlinked rooms/cameras). See docs/TRASH_MODULE_AUDIT.md and docs/TRASH_MANAGEMENT_DESIGN.md.

## Dashboard UX Modernization, Help Site Map & Trash Workflow (2026-12-10)
- **Help Center**: interactive System Site Map (7 groups, `Route::has` + role/policy-gated links, current-module highlight with `aria-current="page"`, searchable accordion), Glossary, and per-role shortcut cards. Internal/health/playback-stream routes are intentionally unlisted.
- **Navigation**: sidebar/footer/dropdown hide modules the role cannot open (mirroring route `role:` middleware and VideoAsset/AnalysisJob policies); Incidents entry added; Users entry aligned to the `system_admin` middleware.
- **Trash**: restore blockers categorised (missing physical file / restore parent first / parent missing / linked records); permanent-deletion eligibility now derived from real live+trashed FK children per type (cascade-safe), executed in a transaction, system-admin-only with typed bulk confirmation; videos/jobs/evidence always retained.
- **Responsive**: browser-validated at 320–1920px (9 pages × 9 viewports, 0 overflow, 0 console errors) after fixing dashboard `col-6` status cards and help glossary/support-link overflow.
- **Docs**: `docs/FULL_DASHBOARD_UX_FUNCTIONAL_AUDIT.md`, `docs/HELP_SITEMAP_DESIGN.md`, `docs/RESPONSIVE_UI_VALIDATION.md`, `docs/TABLE_BUTTON_AUDIT.md`, `docs/TRASH_RESTRICTION_EXPLANATION.md`, `docs/TRASH_RESTORE_VALIDATION.md`, `docs/FINAL_DASHBOARD_QA_REPORT.md`. Exact test/build counts are recorded in the QA report (not duplicated here to avoid drift).

## Final Remaining-Work Audit (2026-12-10)

Classification: **Research Prototype — not production-ready.** Full evidence: `docs/FINAL_REMAINING_WORK_AUDIT.md`.

- **VideoAsset integrity:** dev assets 4 and 5 claim `valid` but physical files are missing; preserved (not fabricated/deleted) and blocked from new analysis/edit/retry with re-upload guidance. New uploads record SHA-256 checksums.
- **Recorded runtime:** local AnalysisJob 19 completed end-to-end at 8.55 FPS (2 S3 events, 2 low-priority incidents, 4 checksum-verified evidence items, metrics persisted). Simulated worker interruption resumed the same remote job with no duplicates.
- **Remote recovery:** already-submitted jobs resume polling/sync before local-file validation, preserve correlation IDs/terminal states, and never resubmit completed remote work.
- **Security:** all recorded-jobs AI endpoints now enforce Bearer auth; recorded/live APIs fail closed in production without a real token.
- **Reports:** genuine PDF verified by MIME type and `%PDF-` signature test; HTML fallback is never labelled PDF.
- **MediaPipe/research:** 0 faces on 20 sampled classroom frames — MediaPipe unvalidated on this footage, hybrid fallback required, no accuracy claimed. Real-data evaluation remains BLOCKED; no fabricated metrics.
- **Verification:** Laravel **266 passed (1061 assertions)** on current HEAD plus this change set; Python **224 passed** in change-set scope (batched; monolithic not claimed); Ruff/Black/Pint/Composer/PHP/Vite/routes/migrations/health pass.
- **Open production gates:** release-candidate browser UAT, EZVIZ hardware verification, approved labeled participant evaluation, production token/supervision/backup/monitoring configuration, and institutional approval.


## Unified Review Center (2026-12-10)
The Smart Incident Review Queue and per-event human review are unified in the **Review Center** (`GET /reviews`, `reviews.index`, `ReviewCenterController`), sidebar Detection & Review → Events / Review Center / Evidence. Tabs: Smart Review Queue (default; pending high+medium `IncidentGroup`s), Pending Reviews, Reviewed Incidents, Needs Further Review (incidents with a `needs_further_review` event), Review History (append-only `ReviewDecision` list) and All Incidents (incl. low-priority/D3 informational/S3 diagnostic). No incident records are duplicated and grouping (`EventGroupingService`) is unchanged; the legacy `GET /incidents` queue remains available. Decisions stay per-`DetectionEvent` (`POST /detection-events/{id}/review`): confirm suspicious / dismiss as normal / needs further review + reviewer notes, recorded from the incident-detail Human Review card or the event page; each decision appends a `ReviewDecision`, updates the event, re-syncs the parent incident derived `review_status`, and writes an `event_reviewed` audit entry (decision, review_decision_id, incident_group_id). Authorization: view for system_admin/exam_admin/reviewer/invigilator/auditor, record for reviewer/system_admin/exam_admin, enforced by `role:` middleware and `IncidentGroupPolicy`; read-only roles see no decision forms. Priority orders review workload only and is never a cheating probability. Full detail: `docs/UNIFIED_REVIEW_CENTER.md`. Verification 2026-12-10: Laravel 280 passed incl. `UnifiedReviewCenterTest` (14 tests), Pint/composer/Vite pass. Classification unchanged: Research Prototype, not production-ready.

## Live Monitoring Hotfix (2026-12-10)
Corrects the live pipeline end-to-end: webcam capture proves a real frame before reporting opened (Windows DSHOW/MSMF/ANY probing, safe codes camera_busy/camera_unavailable/camera_no_frames/camera_invalid_index); MJPEG emits only real JPEG parts with Content-Length and the Laravel proxy streams chunk-by-chunk instead of buffering; live health diagnostics expose camera_opened, capture_running, frames_captured/processed, last frame timestamp/age, processing/preview FPS, inference_status and safe_error_code with a derived display_status (Session Created, Camera Connecting, Camera Active, Frames Receiving, AI Processing, Preview Unavailable, Camera Busy/Disconnected, Monitoring Stopped); live_stream jobs display Monitoring instead of 0% progress (recorded jobs unchanged); LiveSessionSyncService persists measured live metrics/events on stop/sync; reports (HTML/PDF) are source-aware for live streams and state actual unavailable reasons; Responsible AI disclaimer corrected (observations require human review, decisions recorded with audit trail where they exist, no automatic misconduct determination, no claim that all decisions were reviewed when none exist). Runtime-verified on the All-in-One webcam (DSHOW #0): 50 captured/processed, ~6.1 FPS, ~74 ms, real 4247-byte JPEG part, stop releases camera, 0 events in empty-room view. Tests: Python hotfix 12 + live 16 + inputs/detector 8 + finally-fix 5 passed, Laravel full suite 293 passed. Evidence: docs/LIVE_MONITORING_REPORT_AUDIT.md, docs/LIVE_MONITORING_RUNTIME_VALIDATION.md.

