"""Durable SQLite job store, startup recovery, and async dispatch.

Covers the Phase 10/11 changes: job records (remote id, correlation id,
dashboard id, status) survive a repository reopen (service restart);
interrupted jobs are re-enqueued or failed honestly at recovery; and
POST /jobs/recorded acknowledges immediately while processing completes
in the background (Laravel polls GET /jobs/{id}).
"""

import tempfile
import time
import uuid
from pathlib import Path

import cv2
import numpy as np
from fastapi.testclient import TestClient

from app.jobs.models import AnalysisJob, JobStatus
from app.jobs.repository import SqliteJobRepository
from app.jobs.service import recover_interrupted_jobs
from app.main import app


def _make_tiny_video(path: Path, frames: int = 3) -> Path:
    fourcc = cv2.VideoWriter_fourcc(*"mp4v")
    writer = cv2.VideoWriter(str(path), fourcc, 10, (64, 48))
    for _ in range(frames):
        writer.write(np.zeros((48, 64, 3), dtype=np.uint8))
    writer.release()
    return path


def test_sqlite_repository_survives_reopen():
    with tempfile.TemporaryDirectory() as tmp:
        db = Path(tmp) / "jobs.db"
        corr = str(uuid.uuid4())
        repo = SqliteJobRepository(db)
        job = AnalysisJob(
            input_path="x.mp4",
            original_filename="x.mp4",
            status=JobStatus.queued,
            correlation_id=corr,
            dashboard_job_id="77",
            progress_percent=25.0,
        )
        repo.create(job)
        # Duplicate create must fail rather than overwrite idempotency keys.
        try:
            repo.create(job)
            raise AssertionError("duplicate create should raise")
        except ValueError:
            pass
        repo.close()

        reopened = SqliteJobRepository(db)
        found = reopened.get(job.job_id)
        assert found is not None
        assert found.correlation_id == corr
        assert found.dashboard_job_id == "77"
        assert found.status == JobStatus.queued
        assert found.progress_percent == 25.0
        assert reopened.get_by_correlation_id(corr).job_id == job.job_id
        assert reopened.get_by_dashboard_job_id("77").job_id == job.job_id

        found.transition(JobStatus.processing)
        found.frames_processed = 42
        reopened.update(found)
        reopened.close()

        again = SqliteJobRepository(db)
        final = again.get(job.job_id)
        assert final.status == JobStatus.processing
        assert final.frames_processed == 42
        assert final.started_at is not None
        again.close()


def test_recovery_reenqueues_interrupted_and_fails_missing_input():
    with tempfile.TemporaryDirectory() as tmp:
        tmp_path = Path(tmp)
        existing_video = _make_tiny_video(tmp_path / "input.mp4")
        repo = SqliteJobRepository(tmp_path / "jobs.db")

        queued = AnalysisJob(
            input_path=str(existing_video), original_filename="input.mp4", status=JobStatus.queued
        )
        repo.create(queued)

        processing = AnalysisJob(
            input_path=str(existing_video),
            original_filename="input.mp4",
            status=JobStatus.processing,
            frames_processed=99,
            event_count=3,
            progress_percent=55.0,
        )
        repo.create(processing)

        missing = AnalysisJob(
            input_path=str(tmp_path / "gone.mp4"),
            original_filename="gone.mp4",
            status=JobStatus.queued,
        )
        repo.create(missing)

        done = AnalysisJob(
            input_path=str(tmp_path / "gone-too.mp4"),
            original_filename="done.mp4",
            status=JobStatus.completed,
        )
        repo.create(done)

        calls: list[str] = []

        def fake_process(job_id: str) -> None:
            calls.append(job_id)

        recovered = recover_interrupted_jobs(repo, fake_process)
        # Recovery spawns threads; wait briefly for the fake processor.
        for _ in range(50):
            if len(calls) >= 2:
                break
            time.sleep(0.1)

        assert set(recovered) == {queued.job_id, processing.job_id}
        assert set(calls) == {queued.job_id, processing.job_id}

        reset = repo.get(processing.job_id)
        assert reset.status == JobStatus.queued
        assert reset.frames_processed == 0
        assert reset.event_count == 0
        assert reset.progress_percent == 0.0

        failed = repo.get(missing.job_id)
        assert failed.status == JobStatus.failed
        assert "missing when the AI service restarted" in failed.failure_reason

        assert repo.get(done.job_id).status == JobStatus.completed
        repo.close()


def test_recorded_post_acknowledges_and_completes_in_background():
    with tempfile.TemporaryDirectory() as tmp:
        video = _make_tiny_video(Path(tmp) / "async.mp4", frames=3)
        corr = str(uuid.uuid4())
        # Unique per run: a durable store may persist across suite runs, and
        # a fixed dashboard id would hit the idempotent-return path instead
        # of exercising fresh creation + correlation persistence.
        dash_id = f"dash-{uuid.uuid4().hex[:12]}"
        with TestClient(app) as client:
            with open(video, "rb") as f:
                resp = client.post(
                    "/api/v1/jobs/recorded",
                    files={"file": ("async.mp4", f, "video/mp4")},
                    data={"correlation_id": corr, "dashboard_job_id": dash_id},
                    headers={"X-Correlation-Id": corr},
                )
            assert resp.status_code == 200
            body = resp.json()
            job_id = body["job_id"]
            assert body["status"] in ("queued", "processing", "completed")
            assert body["correlation_id"] == corr

            # Poll like Laravel does; background processing must finish.
            final_status = None
            for _ in range(60):
                got = client.get(f"/api/v1/jobs/{job_id}")
                assert got.status_code == 200
                final_status = got.json()["status"]
                if final_status in ("completed", "failed", "cancelled"):
                    break
                time.sleep(0.5)
            assert final_status == "completed"

            events = client.get(f"/api/v1/jobs/{job_id}/events")
            assert events.status_code == 200
            metrics = client.get(f"/api/v1/jobs/{job_id}/metrics")
            assert metrics.status_code == 200

            by_corr = client.get(f"/api/v1/jobs/by-correlation/{corr}")
            assert by_corr.status_code == 200
            assert by_corr.json()["job_id"] == job_id
