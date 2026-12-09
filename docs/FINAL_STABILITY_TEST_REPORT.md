# Final Stability Test Report — 2026-12-09

Exact results observed in this resume pass (branch
`cleanup/production-readiness`, starting HEAD `5d2e8d1`). Re-run after all
preserved previous-session files settled.

## Python (ai-service)

Run in five batches (a single monolithic `pytest tests/` exceeds the tool
timeout on this host, as previously recorded); every test file included,
all batches exit 0, no skips:

| Batch | Files | Passed |
|---|---|---|
| 1 | test_final_stability, test_head_orientation_hotfix, test_tracking_orientation, test_b4_state_machine, test_corrective_regression | 70 |
| 2 | test_taxonomy_v2, test_dedup, test_bbox_subject_association, test_evidence_annotation, test_evidence_immutability, test_render_metrics, test_jobs_api, test_api, test_config, test_logging, test_inputs, test_detector, test_regression_fixtures | 79 |
| 3 | test_cli, test_benchmark, test_live_finally_fix | 16 |
| 4 | test_live | 16 |
| 5 | test_cross_service_transfer, test_recorded_pipeline | 39 |
| **Total** | 24 files | **220 passed, 0 failed** |

`test_final_stability.py` alone: 11 passed (after removing the unused
`last_frame` assignment flagged by Ruff F841).

## Laravel (dashboard)

- `php artisan test --filter=FinalStabilityTest`: **4 passed (27 assertions)**.
- `php artisan test` (full suite): **247 passed (919 assertions), 0 failed**,
  including FinalStabilityTest, IncidentGroupingTest, PlaybackTest,
  TrashReviewDecisionRelationshipTest, and EvidenceImportDeterministicTest.

## Lint / format / build

- Ruff: `python -m ruff check ai-service/` → **all checks passed**
  (repo-root `scripts/` has pre-existing unrelated errors, out of scope).
- Black: applied to `ai-service/app/jobs/service.py` (and the other
  previously-unformatted changed files); `python -m black --check ai-service/`
  → **88 files would be left unchanged**.
- Pint: applied to the 7 changed PHP files (2 reformatted:
  `ProcessAnalysisJob.php`, `FinalStabilityTest.php`);
  `pint --test` on the same set → **passed**.
- Composer: `composer validate --no-check-publish` → `./composer.json is valid`.
- Frontend: `npm run build` → **built successfully** (Vite; app CSS
  37.72 kB, app JS 104.80 kB).

## Runtime verification (available)

- AI service (already running on :8001): `GET /api/v1/health` →
  `{"status":"ok","model_loaded":true,...}`; `GET /` → HTTP 200.
- Dashboard (already running on :8000): `GET /` → HTTP 200,
  `GET /login` → HTTP 200 (unauthenticated checks only in this pass).
- Head-pose probe (`scripts/head_pose_runtime_probe.py --frames 60`):
  **blocked** — no usable real video exists on this host (all stored
  videos are 0–12 byte fixtures); the probe correctly returns
  `{"status":"blocked:video_unopenable"}` instead of inventing metrics.
- Authenticated page checks and a fresh end-to-end analysis require
  credentials / a real uploaded video and remain open (see
  `docs/KNOWN_LIMITATIONS.md`).

## Warnings (pre-existing, non-blocking)

Pydantic v2 class-based `config` deprecations, FastAPI `on_event`
deprecation, and the torch `pynvml` FutureWarning appear in test output;
they do not fail any test.
