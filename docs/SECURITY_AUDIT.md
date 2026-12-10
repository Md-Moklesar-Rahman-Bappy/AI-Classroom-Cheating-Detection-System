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
