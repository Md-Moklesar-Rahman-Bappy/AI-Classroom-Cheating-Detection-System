# AI Corrective Test Report (2026-12-09)

## Python (pytest, ai-service)
Targeted corrective suites **passed**: `test_b4_state_machine.py`,
`test_tracking_orientation.py`, `test_evidence_annotation.py`,
`test_taxonomy_v2.py`, `test_bbox_subject_association.py`, `test_dedup.py`,
`test_corrective_regression.py` (81 tests), plus `test_recorded_pipeline.py`
(17 tests) and `test_live_finally_fix.py`.
Updated tests formerly asserted the buggy semantics (B4 from absence alone,
D3 re-emission each cooldown, union-era colors, sub-filter phone fixtures);
they now assert the corrected contracts. New `test_corrective_regression.py`
covers: bbox validity/clipping/oversize rejection, label-chip clamping,
dashed stale rendering, active-vs-stale tracks, deletion archival,
reappearance, renderer stale-skip, temporal gap reset, engine cleanup,
MediaPipe unavailable-without-model, rotation decomposition, D3 individual boxes.
Full-suite note: `test_live.py` (16 tests) did not complete in this
environment within the session timeout (webcam/live harness); it is **not**
reported as passed. Live code path change is limited to active-track feeding
+ state cleanup, covered by `test_live_finally_fix.py`.

## Laravel (Pest, sqlite :memory:)
New `IncidentGroupingTest` (5 tests, 28 assertions) **passed**: grouping
merge/separation, D3/S3 low + B4 medium caps, idempotency + decision
preservation, playback latest-completed-job scoping, smart-queue default
filter, auth redirect. `PlaybackTest` (7 tests) **passed**: authorized
playback, latest-completed default without mixing jobs, foreign `job_id`
ignored, empty/no-job handling, 404, auth/role enforcement.

Full Laravel suite (2026-12-09, after Pint): **185 passed, 13 failed**.
All 13 failures are pre-existing in untouched areas and unrelated to this
change set: `LoginProtectionTest` (6; cache `count` key bug in
`LoginProtectionService`), `SecurityCenterTest` (4; factory writes a
non-existent `users.role` column), `BulkDeleteReproTest` (1; missing
`RefreshDatabase`), `DashboardFoundationTest` rate-limiting (1; same
login-protection cascade returning 500), and
`EvidenceImportDeterministicTest` (1; its fixture sets `remote_job_id`,
which the pre-existing duplicate-submission guard in
`ProcessAnalysisJob::handle` rejects before sync — the fixture predates
that guard). None of these files were modified by the corrective change set.

Full Python suite excluding `test_live.py`: 164 collected, exit 0
(all passed), run twice. Ruff: all checks passed.
