# Release Checklist — 2026-12-10

Status: **Research Prototype — NOT production-ready.** Do not tag or deploy as production until every gate below is closed or explicitly waived by the institution.

## Verified in this audit

- [x] Recorded end-to-end runtime proof with real HTTP/YOLO processing (local VideoAsset 6 → AnalysisJob 19 completed; 2 S3 events, 4 verified evidence items, metrics persisted).
- [x] Remote-job recovery without duplicate submission, including live worker-interruption resume proof and 10 regression tests.
- [x] Missing-file prevention for new/edit/retry analysis paths, with re-upload guidance; pre-existing missing files were not fabricated or deleted.
- [x] AI-service recorded-jobs authentication wired to all endpoints; production fail-closed when token is missing/default; 4 auth regression tests pass.
- [x] Genuine PDF download verified by MIME type and `%PDF-` signature test.
- [x] Targeted Laravel rerun: RemoteJobRecovery + ReportsIndex = 20 passed (93 assertions).
- [x] Full Laravel suite on current HEAD (`310174a`) plus this change set: **266 passed (1061 assertions)**.
- [x] Python batched verification: 224 passed in this change-set scope (220 baseline + 4 new auth tests); 237 in dirty worktree including concurrent MediaPipe tests.
- [x] Ruff and Black clean for AI service (92 files); Pint passed; Composer strict validation passed; PHP syntax checks passed; Vite build passed; routes checked; all 18 migrations `Ran`; AI health OK with model loaded.
- [x] Security audit updated (`docs/SECURITY_AUDIT.md`); no secrets/private media intended for the staged commit (explicit-path staging + final scan required).
- [x] Human-review disclaimer preserved; no facial recognition, intention inference, or automatic cheating verdict.
- [x] CI/Dependabot configuration exists in `.github/`.

## Open gates — do not claim production readiness

- [ ] Monolithic Python suite completes, or the release evidence explicitly accepts batched runs per file/batch.
- [ ] Browser UAT performed on the exact release candidate (none claimed for this change set).
- [ ] Approved real-participant dataset with consent, labels, and ground truth; real-data evaluation unblocked. No precision/recall/F1 claimed until then.
- [ ] Head-pose/MediaPipe validated on representative approved classroom footage (local sample: 0 faces in 20 frames; hybrid fallback remains required).
- [ ] EZVIZ/device compatibility verified with actual hardware/credentials before any claim.
- [ ] Production configuration completed: non-default AI token + `environment=production`, queue worker supervision, storage link/capacity, backup/restore rehearsal, monitoring/alerting, log retention, rollback plan.
- [ ] Dev assets 4 and 5 (physical files missing) re-uploaded by an operator before any new analysis; never mark them valid by fiat.
- [ ] Institutional approval for any real-participant evaluation or operational deployment.
- [ ] Release tag authorized (not created by this audit).

## Classification

Research Prototype. A release tag, if later authorized, should be described as a research/release-candidate milestone only after the applicable gates above are closed.
