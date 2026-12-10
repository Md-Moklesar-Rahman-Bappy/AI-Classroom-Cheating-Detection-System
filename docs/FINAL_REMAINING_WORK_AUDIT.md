# Final Remaining-Work Audit — 2026-12-10

## Executive conclusion

The system is a functioning **Research Prototype**, not production-ready. The recorded-video path, remote-job recovery, AI-service authentication, genuine PDF report download, and event/evidence import were verified with real local runtime evidence. Release Candidate gates remain: approved real-participant evaluation, validated head-pose performance on representative classroom footage, production deployment/supervision/backup configuration, release-candidate browser UAT, and institutional approval for any real-participant use.

No facial recognition, biometric identification, intention inference, or automatic cheating verdict is implemented or claimed. Review priority is an explainable human-review ordering aid, not a probability of cheating.

## Baseline and Git state

- Branch at audit start: `cleanup/production-readiness`.
- Mission-reported baseline: `e1fb2e866944d1e306bac17eb5b5618566debc83`.
- First verified state in this session: `da76a7b37a4d9bf5ac03a3b04b2fb5ab5f82b5d4`, clean working tree.
- During the session a concurrent local session committed `178878d` and `8ef3a42` and left disjoint uncommitted changes. Those files are not part of this change set and must not be staged with it.
- No `migrate:fresh`, reset, force checkout, video deletion, evidence deletion, review-decision deletion, or audit-record deletion was performed by this audit.

## Phase evidence

### Phase 1 — Git audit

Done. The initial tree was clean at `da76a7b`. Later HEAD movement and dirty files were traced to a concurrent session/server process. Final staging must use explicit paths only.

### Phase 2 — Project health

Done on the local Windows/XAMPP host:

- PHP 8.2.12; Composer 2.8.9; Laravel 12.68.0.
- Python 3.14.0; FastAPI 0.136.1; Ultralytics 8.4.135; PyTorch 2.13.0+cpu.
- Node v22.20.0; npm 10.9.3 via `C:\Program Files\nodejs\npm.cmd` (bare `npm` is shadowed on this host).
- MySQL via XAMPP; queue/cache/session use the database driver.
- All 18 migrations report `Ran`.
- AI health endpoint returned `status=ok`, `model_loaded=true`, version `0.4.0` during verification.

### Phase 3 — VideoAsset integrity

Finding: pre-existing dev-database assets 4 and 5 are marked `valid` but their physical files are missing from private storage. They were not fabricated, modified, re-validated, or deleted. Historical linked records remain preserved; assets with missing files must be re-uploaded before new analysis.

Implemented prevention and guidance:

- `VideoAsset::physicalPath()`, `hasPhysicalFile()`, `isMissingPhysicalFile()`, and `missingFileReason()` provide exception-safe physical-file checks and clear re-upload instructions.
- Analysis-job creation already failed closed without dispatch; edit and retry paths now also block missing-file assets, with audit entries.
- Create/edit forms disable missing-file assets and label them as requiring re-upload.
- Video asset listings/details show a missing-file state and hide analysis actions until re-upload.
- New uploads now store a SHA-256 checksum.

### Phase 4 — Recorded end-to-end runtime test

Done with real HTTP/YOLO processing, not mock-only evidence:

- A newly created local-only reference asset (VideoAsset 6) was used; the source video and storage filename are not committed.
- AnalysisJob 19 completed: 16 s processing span, 10.53 s AI duration, 8.55 FPS processing rate, 96.0 ms average latency, 180 skipped frames.
- Result: 2 events (both diagnostic S3), 2 low-priority incident groups, 4 evidence items (trigger + last-detected for each event), all evidence integrity checks matched local files, metrics persisted, and the audit trail recorded processing → submission → remote creation → completion.
- Recovery proof: the local job was deliberately reset to `processing` to simulate worker interruption. Re-dispatch resumed the same remote job/correlation, returned to `completed`, and produced no duplicate events, evidence, or incidents.

### Phase 5 — Remote job recovery

Fixed in `ProcessAnalysisJob` and covered by `RemoteJobRecoveryTest` (10 tests):

- Existing remote IDs are preserved; completed remote work is never resubmitted.
- Already-submitted jobs resume polling/sync before local-file validation, so a remotely completed result can be recovered even if the local source file later disappears.
- Still-processing remote jobs remain `processing` and reschedule bounded polling outside tests instead of stalling or failing.
- Remote failed/cancelled states remain terminal; locally completed/cancelled jobs are untouched.
- Correlation IDs are preserved.
- Sync dispatch from the controller now resumes whenever the remote job is completed and the local job is not, including partial-sync recovery.

### Phase 6 — Event/evidence integrity

Verified on Job 19 and by idempotency tests: `remote_event_id` import remains stable, multiple evidence items per event are preserved, checksums verify, `rule_score` is not copied from detector confidence, and repeated sync/recovery does not duplicate records.

### Phase 7 — AI classification regression

Existing B1–B5/D1–D3/S1–S3 regression suites pass in batches. No thresholds were tuned to inflate counts. Preserved semantics include: B4 cannot result from tracking loss alone, D3 is informational, S3 is diagnostic, and B3 requires usable evidence quality. MediaPipe remains experimental/unvalidated for representative classroom footage (see Phase 14).

### Phase 8 — Smart Incident Review

Existing grouping/priority/best-evidence behavior remains intact. Job 19 produced two low-priority diagnostic incidents. Human decisions and raw events are preserved. No automatic misconduct decision is made.

### Phase 9 — Dashboard verification

Automated feature tests cover authenticated modules. In this continuation, `RemoteJobRecoveryTest` and `ReportsIndexTest` were rerun: **20 passed (93 assertions)**, and the full Laravel suite on current HEAD plus this change set passes (**266 passed, 1061 assertions**). No browser UAT is claimed for this recovery/security change set. A concurrent session separately reported browser responsive validation for its dashboard/Help work and committed it as `310174a` during this audit; its feature tests are included in the 266.

### Phase 10 — Reports/PDF

Done. The dedicated `/reports` index exists. A regression test now asserts the download is a genuine PDF by checking `application/pdf` MIME type and `%PDF-` signature bytes. The controller uses DomPDF when available and otherwise falls back to an honestly labelled HTML download; HTML is never represented as PDF.

### Phase 11 — Trash

Preserved. This pass did not permanently delete real research records. Guarded restore/permanent-deletion behavior passes in the full suite. Evidence-based Trash categorization committed separately by the concurrent session (`310174a`) is included in current HEAD and its tests pass; this pass adds no Trash controller changes.

### Phase 12 — Help Center

Preserved. This pass edited no Help Center files. Two transient `HelpCenterTest` failures occurred while a concurrent session’s Help expansion was still uncommitted; that session committed its Help/site-map work as `310174a`, after which `HelpCenterTest` and the full suite pass. Those Help files remain outside this commit’s explicit path scope.

### Phase 13 — Live monitoring

Live API/unit suites pass (`test_live.py`: 16; `test_live_finally_fix.py`: 5). A local webcam device was previously observed to open on this host, but no claim of a completed live webcam monitoring session is made here. EZVIZ compatibility remains **unverified** because no device/credentials were available.

### Phase 14 — MediaPipe evaluation

Measured, not marketed:

- MediaPipe 1.0.1 initialized locally with a provisioned model file (model weights are ignored by Git and not committed).
- Estimator initialization succeeded and sampled-frame processing was fast (~2.6 ms/frame at 640×360 in the local probe).
- However, **0 faces were detected on 20 sampled real classroom frames**, reflecting distance/small faces in that footage. Therefore MediaPipe head pose is **unvalidated on this footage**; `hybrid-v1` fallback behavior remains the safe production path.
- No accuracy, precision, recall, or F1 is claimed. No biometric identification is used.

### Phase 15 — Research evaluation

Blocked honestly. Repository research artifacts explicitly mark real-data evaluation as blocked and contain synthetic-only results. No precision/recall/F1/confusion matrix was fabricated without approved labeled participant data and ground truth.

### Phase 16 — Full test suites

Laravel:

- Pre-change baseline at `e1fb2e8`: **247 passed**. Current HEAD (`310174a`, after the concurrent dashboard/Help/Trash commit) plus this change set: **266 passed (1061 assertions)**.
- Targeted rerun after fixes: **RemoteJobRecovery + ReportsIndex = 20 passed (93 assertions)**.
- An earlier dirty-worktree run showed 256 passed / 2 failed in `HelpCenterTest` while the concurrent Help expansion was uncommitted. After that work was committed as `310174a`, the full suite reran clean at **266 passed**. The final committed tree should be rechecked with at least the targeted tests after staging/commit.

Python (batched; monolithic run is not claimed):

- Prior batches after fixes: b1 **32**, b2 **68**, b3a **44**.
- Individual reruns in this continuation: `test_jobs_api.py` **6**, `test_jobs_auth.py` **4**, `test_live.py` **16**, `test_live_finally_fix.py` **5**, logging/regression/render/taxonomy/tracking **32**, `test_recorded_pipeline.py` **17**, concurrent-session `test_mediapipe_runtime_validation.py` **13**.
- Worktree total including the concurrent untracked MediaPipe test file: **237 passed**. Excluding that concurrent file, this change set’s Python scope is **224 passed** (220 baseline + 4 new auth tests).
- A single monolithic `pytest` completion is not claimed because combined recorded/live processing batches previously timed out on this CPU-only host under concurrent load.

### Phase 17 — Lint, build, and compile checks

Verified in this continuation:

- Ruff: all checks passed for `ai-service/app`, `ai-service/tests`, and `ai-service/scripts`.
- Black: **92 files would be left unchanged**.
- Pint: passed.
- `composer validate --strict`: valid.
- PHP syntax checks pass on changed PHP/test files.
- Frontend build passes via explicit `npm.cmd` (Vite 8.3.0; 62 modules).
- Pydantic/FastAPI deprecation migrations completed (`SettingsConfigDict`, `ConfigDict`, lifespan); import under `-W error::DeprecationWarning` succeeds.
- Routes for reports/incidents resolve; all migrations are `Ran`.
- Pre-existing Ruff debt in loose repository-root debug scripts remains outside the AI-service CI scope and was not churned.

### Phase 18 — Security verification

Critical fix: `ai-service/app/api/jobs.py` defined a token helper but never wired it to the recorded-job endpoints. All seven recorded endpoints now require the configured Bearer token through a dependency. Live endpoints already required auth and were hardened consistently.

Production fail-closed behavior:

- In `production`, a missing/default AI-service token returns HTTP 503 for both recorded-job and live APIs.
- In development, the documented sentinel may bypass enforcement locally.
- New `test_jobs_auth.py` covers configured-token enforcement, wrong-token rejection, correct-token access, development-sentinel behavior, and production fail-closed behavior for recorded and live APIs (**4 passed**).

Staging must still be secret-scanned before commit; no `.env`, tokens, passwords, camera credentials, videos, evidence, datasets, or model weights belong in the commit.

### Phase 19 — Production readiness

Classification: **Research Prototype — not Production Ready**.

Remaining Release Candidate/production gates:

- Browser UAT for the exact release candidate (automated full Laravel suite now passes at 266 on current HEAD plus this change set).
- Approved real-participant dataset, consent, labels, and evaluation before any accuracy/performance claim.
- Representative head-pose validation (including MediaPipe face-detection rate) on approved classroom footage.
- EZVIZ/device verification before any EZVIZ compatibility claim.
- Production environment configuration: non-default AI token, queue supervision/worker management, storage linking/capacity, backup/restore rehearsal, monitoring/alerting, log retention, and deployment rollback.
- Pre-existing missing physical files for dev assets 4 and 5 require operator re-upload; they must not be marked valid by fiat.

### Phase 20 — Documentation

Updated in this pass: this audit, README status/test notes, CHANGELOG, known limitations, final project status, security audit, release checklist, and complete-documentation source. The DOCX generator now appends the final-audit section; the DOCX is regenerated and parsed to verify it opens. Private media, secrets, and local storage filenames are excluded.

### Phase 21 — Final QA

Final QA is recorded in the delivery report rather than overstated here. Checks that remain blocked by concurrent worktree activity or missing approvals are reported as blockers, not successes.
