"""Submission idempotency and correlation reconciliation regressions.

Root cause context: POST /jobs/recorded processed synchronously inside the
request, and its idempotency lookup used repo.get(dashboard_job_id) even
though the repository is keyed by remote job_id — so a retry after a lost
acknowledgement always created a duplicate remote job, and there was no way
to recover the remote id by correlation id.
"""

import tempfile
import uuid
from pathlib import Path

import cv2
import numpy as np
from fastapi.testclient import TestClient

import app.main as main_module
from app.jobs.models import AnalysisJob, JobStatus
from app.jobs.repository import InMemoryJobRepository
from app.main import app


def make_video(path, frames=4):
    fourcc = cv2.VideoWriter_fourcc(*"mp4v")
    vw = cv2.VideoWriter(str(path), fourcc, 10, (64, 48))
    for _ in range(frames):
        vw.write(np.zeros((48, 64, 3), dtype=np.uint8))
    vw.release()


def test_repository_lookup_by_correlation_and_dashboard_id():
    repo = InMemoryJobRepository()
    job = AnalysisJob(
        input_path="/tmp/x.mp4",
        original_filename="x.mp4",
        status=JobStatus.completed,
        correlation_id="corr-1",
        dashboard_job_id="42",
    )
    repo.create(job)
    assert repo.get_by_correlation_id("corr-1").job_id == job.job_id
    assert repo.get_by_dashboard_job_id("42").job_id == job.job_id
    assert repo.get_by_correlation_id("missing") is None
    # The old broken lookup keyed by remote job id could never match.
    assert repo.get("42") is None


def test_duplicate_submission_returns_existing_remote_job():
    corr = str(uuid.uuid4())
    # Unique per run: with a durable store persisting across suite runs, a
    # fixed dashboard id could resolve to a job from an earlier run.
    dash_id = f"dash-{uuid.uuid4().hex[:12]}"
    tmp = Path(tempfile.gettempdir()) / "idem_submission.mp4"
    make_video(tmp, 3)
    with TestClient(app) as client:

        def submit():
            with open(tmp, "rb") as f:
                return client.post(
                    "/api/v1/jobs/recorded",
                    files={"file": ("idem.mp4", f, "video/mp4")},
                    data={
                        "correlation_id": corr,
                        "dashboard_job_id": dash_id,
                        "file_size": str(tmp.stat().st_size),
                    },
                    headers={"X-Correlation-Id": corr},
                )

        first = submit()
        assert first.status_code == 200
        first_job = first.json()["job_id"]

        second = submit()
        assert second.status_code == 200
        assert second.json()["job_id"] == first_job

        jobs = [
            j
            for j in main_module._service.job_repo.list_all()
            if getattr(j, "correlation_id", None) == corr
        ]
        assert len(jobs) == 1


def test_by_correlation_lookup_recovers_remote_job_and_404s_for_unknown():
    corr = str(uuid.uuid4())
    dash_id = f"dash-{uuid.uuid4().hex[:12]}"
    tmp = Path(tempfile.gettempdir()) / "by_corr_lookup.mp4"
    make_video(tmp, 3)
    with TestClient(app) as client:
        with open(tmp, "rb") as f:
            resp = client.post(
                "/api/v1/jobs/recorded",
                files={"file": ("bycorr.mp4", f, "video/mp4")},
                data={"correlation_id": corr, "dashboard_job_id": dash_id},
                headers={"X-Correlation-Id": corr},
            )
        assert resp.status_code == 200
        job_id = resp.json()["job_id"]

        found = client.get(f"/api/v1/jobs/by-correlation/{corr}")
        assert found.status_code == 200
        assert found.json()["job_id"] == job_id
        assert found.json()["dashboard_job_id"] == dash_id

        missing = client.get(f"/api/v1/jobs/by-correlation/{uuid.uuid4()}")
        assert missing.status_code == 404
