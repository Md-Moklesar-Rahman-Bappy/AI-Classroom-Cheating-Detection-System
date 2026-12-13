# Final Security Audit

## Status
- Audit completed; no production release declared.
- Real secret detected: none (only default dev-token-change-me in `dashboard/config/ai.php`; no real API token, password, or key in tracked files).

## Secret Scan
- `dashboard/config/ai.php`: `dev-token-change-me` (default placeholder) — not a secret.
- `dashboard/.env`: `APP_KEY` is public test key; not tracked in git (local only).
- Git object scan: no embedded secrets.
- No `.env` committed.

## Remediation (completed)
- Default token is placeholder; production must set `AI_SERVICE_TOKEN` via env.
- No automatic history rewrite performed (no authorization requested).

## Evidence Protection
- Evidence directory excluded from Git (`.gitignore`).
- Raw videos not in repository.
- Identifiable frames excluded.

## Authorization / Access
- `AnalysisJobPolicy` and `VideoAssetPolicy` registered.
- `RoleMiddleware` present.
- Audit logs (`AuditHelper`) record actions.

## Retention
- `DATA_RETENTION_POLICY.md` documented.
- `retention_actions` table referenced.

## Dependency Check
- Python requirements: `requirements-dev.txt` exists; `benchmark.py` verified.
- Composer: `composer.json` present.
- npm: `node_modules` exists; `package.json` verified.
- No automated vulnerability scanner result available (not configured).

## Model Security
- `yolo11n.pt` checksum verified (`benchmark_manifest.json`).
- Model weights not in Git (`.gitignore` covers `*.pt`).
- No unsafe loading patterns found.

## Addendum — 2026-12-10 remaining-work audit

- **Fixed:** the AI-service recorded-jobs API defined a Bearer-token helper but did not wire it to any route. All seven recorded-job endpoints now depend on `require_token`.
- **Hardened:** live API auth and recorded-jobs auth fail closed in `production` when the configured token is missing or still the development sentinel (HTTP 503). Development may use the sentinel locally only.
- **Regression coverage:** `ai-service/tests/test_jobs_auth.py` (4 tests) covers configured-token enforcement on recorded endpoints, wrong-token rejection, correct-token access, development-sentinel behavior, and production fail-closed behavior for live APIs.
- **Production requirement:** set a strong non-default `AI_SERVICE_TOKEN` and `environment=production` on the AI service, and the matching token on Laravel. The committed/default sentinel is not a secret and must never protect a deployed service.
- **Evidence/media boundary:** videos, evidence, datasets, and model weights remain outside Git. The final commit for this audit must be staged by explicit paths and secret-scanned; concurrent-session files are excluded.
- **Residual risk:** no penetration test, production network review, EZVIZ device verification, or real-participant privacy review was performed in this pass. Status remains Research Prototype, not production-ready.

## Addendum — 2026-12-13 master audit

**Fixed — write-authorization gap:** `exam-rooms`, `exam-sessions`, `camera-sources`, and `model-versions` had no policies and no controller authorization; any verified user (including a self-registered role-less account) could create/update/delete/restore them. Mutating verbs + restore are now guarded by `role:` middleware (rooms/cameras/model-versions: `system_admin,exam_admin`; sessions: `system_admin,exam_admin,invigilator`; `video-assets` restore — previously unauthorised in the controller — `system_admin,exam_admin`, matching `VideoAssetPolicy::delete`). Reads unchanged. Regression coverage: `ResourceWriteAuthorizationTest` (4 tests).

**Fixed — error-page secondary 500:** the bootstrap layout dereferenced `Auth::user()->roles` without a null check, so branded error pages threw a 500 for guests (also a debug-surface risk with `APP_DEBUG=true` locally). Now null-safe; regression-tested (`ErrorPageRenderingTest`, proven fail-before).

**Re-verified this pass:**
- AI-service token guards fail closed in production on both recorded-jobs and live APIs when the token is missing/default (503); the `dev-token-change-me` sentinel is development-only (`ai-service/.env` contains only `MEDIAPIPE_FACE_MODEL_PATH`; the token falls back to the settings default).
- No service token, `dd()`/`dump()` output, or secrets found in Blade views. Tracked files contain no `.env`, model weights (`.pt`), or MediaPipe bundle (`.task`) — all gitignored (re-checked with `git ls-files` at audit start).
- Login throttling present (`LoginRequest` RateLimiter, 5 attempts). Passwords hashed via `Hash::make`. Video upload validated (`mimes:mp4,avi,mov,mkv|max:512000` KB) plus AI-side content probing.
- Evidence download/show are authorized (`authorizeAccess`) and role-middleware gated; deletion additionally requires `system_admin,exam_admin`.
- Raw SQL usages are constant strings only (priority `CASE` ordering, `COALESCE` ordering, `submission_attempts + 1`) — no user input interpolation found.
- No CORS middleware on the AI service (cross-origin denied by default). Live preview never exposes credentials (identifier-only; upstream token stays server-side in the Laravel proxy).
- Debug endpoint `/api/v1/debug/analyze-local`: disabled outside development (403) and path-restricted to the project tree, but it has **no token check** — acceptable only because the service is run bound to `127.0.0.1` in development. Never expose a development instance on a network.

**Residual risks / deployment requirements:**
- Dev `.env` runs `APP_ENV=local`, `APP_DEBUG=true` (Ignition pages). Production must set `APP_ENV=production`, `APP_DEBUG=false`, a strong non-default `AI_SERVICE_TOKEN` + `environment=production` on the AI service, and bind services appropriately. `.env.example` already models this.
- Public self-registration remains enabled and creates **role-less** accounts. Writes are now role-guarded, but verified role-less users can still read room/session/camera/model lists. Before any non-localhost deployment, disable registration or add admin approval (see `docs/REGISTRATION_ACCESS_DECISION.md`), or restrict read routes to the five staff roles.
- MJPEG client disconnects log Guzzle `Unable to read from stream` at ERROR level (noise; handled path). Consider downgrading that specific case.
- No penetration test, dependency vulnerability scan, or production network review was performed. Status remains **Research Prototype, not production-ready**.
