"""Recorded-job API must enforce the configured bearer token.

Regression: app/api/jobs.py defined _require_token but never called it, so
every recorded-job endpoint was unauthenticated even with a real token
configured (the live API already enforced auth via Depends(require_auth)).
"""

import uuid

from fastapi.testclient import TestClient

from app.config.settings import settings
from app.main import app

FAKE_ID = "00000000-0000-0000-0000-000000000000"


def test_recorded_job_endpoints_require_configured_token(monkeypatch):
    monkeypatch.setattr(settings, "ai_service_token", "test-secret-token-123")
    with TestClient(app) as client:
        # No header -> 401 on read endpoints.
        assert client.get(f"/api/v1/jobs/{FAKE_ID}").status_code == 401
        assert client.get(f"/api/v1/jobs/{FAKE_ID}/events").status_code == 401
        assert client.get(f"/api/v1/jobs/{FAKE_ID}/evidence").status_code == 401
        assert client.get(f"/api/v1/jobs/{FAKE_ID}/metrics").status_code == 401
        # No header -> 401 on mutating endpoints (before any job lookup).
        assert client.post(f"/api/v1/jobs/{FAKE_ID}/cancel").status_code == 401
        assert client.post(f"/api/v1/jobs/{FAKE_ID}/retry").status_code == 401
        assert client.post("/api/v1/jobs/recorded").status_code == 401
        # Wrong token -> 401.
        wrong = {"Authorization": "Bearer wrong-token"}
        assert client.get(f"/api/v1/jobs/{FAKE_ID}", headers=wrong).status_code == 401
        # Correct token -> auth passes (404 for unknown job proves it).
        good = {"Authorization": "Bearer test-secret-token-123"}
        assert client.get(f"/api/v1/jobs/{FAKE_ID}", headers=good).status_code == 404


def test_dev_sentinel_token_bypasses_auth_in_development(monkeypatch):
    monkeypatch.setattr(settings, "ai_service_token", "dev-token-change-me")
    monkeypatch.setattr(settings, "environment", "development")
    with TestClient(app) as client:
        assert client.get(f"/api/v1/jobs/{FAKE_ID}").status_code == 404


def test_production_fails_closed_with_default_token(monkeypatch):
    monkeypatch.setattr(settings, "ai_service_token", "dev-token-change-me")
    monkeypatch.setattr(settings, "environment", "production")
    with TestClient(app) as client:
        resp = client.get(f"/api/v1/jobs/{FAKE_ID}")
        assert resp.status_code == 503


def test_live_endpoints_fail_closed_in_production(monkeypatch):
    monkeypatch.setattr(settings, "ai_service_token", "dev-token-change-me")
    monkeypatch.setattr(settings, "environment", "production")
    with TestClient(app) as client:
        session_id = str(uuid.uuid4())
        resp = client.get(f"/api/v1/live/{session_id}/health")
        assert resp.status_code == 503
