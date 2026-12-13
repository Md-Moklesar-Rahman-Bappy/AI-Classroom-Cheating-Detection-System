import json
import sqlite3
import threading
import time
from abc import ABC, abstractmethod
from dataclasses import asdict
from pathlib import Path

from .models import AnalysisJob, JobStatus


class JobRepository(ABC):
    @abstractmethod
    def create(self, job: AnalysisJob) -> AnalysisJob: ...

    @abstractmethod
    def get(self, job_id: str) -> AnalysisJob | None: ...

    @abstractmethod
    def update(self, job: AnalysisJob) -> AnalysisJob: ...

    @abstractmethod
    def list_all(self) -> list[AnalysisJob]: ...

    def get_by_correlation_id(self, correlation_id: str) -> AnalysisJob | None:
        if not correlation_id:
            return None
        for job in self.list_all():
            if correlation_id and getattr(job, "correlation_id", None) == correlation_id:
                return job
        return None

    def get_by_dashboard_job_id(self, dashboard_job_id: str) -> AnalysisJob | None:
        if not dashboard_job_id:
            return None
        for job in self.list_all():
            existing = getattr(job, "dashboard_job_id", None)
            if existing is not None and str(existing) == str(dashboard_job_id):
                return job
        return None


class InMemoryJobRepository(JobRepository):
    def __init__(self) -> None:
        self._store: dict[str, AnalysisJob] = {}
        self._lock = threading.RLock()

    def create(self, job: AnalysisJob) -> AnalysisJob:
        with self._lock:
            self._store[job.job_id] = job
            return job

    def get(self, job_id: str) -> AnalysisJob | None:
        with self._lock:
            return self._store.get(job_id)

    def update(self, job: AnalysisJob) -> AnalysisJob:
        with self._lock:
            self._store[job.job_id] = job
            return job

    def list_all(self) -> list[AnalysisJob]:
        with self._lock:
            return list(self._store.values())


def _serialize_job(job: AnalysisJob) -> str:
    data = asdict(job)
    data["status"] = job.status.value if isinstance(job.status, JobStatus) else str(job.status)
    return json.dumps(data, default=str)


def _deserialize_job(payload: str) -> AnalysisJob:
    data = json.loads(payload)
    raw_status = data.pop("status", JobStatus.pending.value)
    try:
        data["status"] = JobStatus(raw_status)
    except ValueError:
        data["status"] = JobStatus.pending
    # Drop unknown keys defensively so older/newer payloads still load.
    known = set(AnalysisJob.__dataclass_fields__)
    data = {k: v for k, v in data.items() if k in known}
    return AnalysisJob(**data)


class SqliteJobRepository(JobRepository):
    """Durable job store backed by a single SQLite file (stdlib only).

    Semantics intentionally match ``InMemoryJobRepository`` for in-process
    callers: ``get`` returns the canonical object identity, so in-place
    mutation followed by ``update()`` behaves exactly as before (including
    the processing loop observing ``cancel_requested``). Every
    ``create``/``update`` is additionally written through to SQLite under a
    lock, so job ids, correlation/dashboard ids, statuses, progress and
    metrics survive a process restart. Reads on startup load all rows into
    the identity cache.
    """

    # Process-wide singleton registry keyed by absolute path. The app
    # lifespan (and TestClient in tests) may run startup() repeatedly in one
    # process; without this, each startup leaked another SQLite connection
    # to the same file and concurrent writers failed with "database is
    # locked". Direct construction (unit tests that CLOSE before reopening)
    # bypasses the registry; close() unregisters.
    _instances: dict[str, "SqliteJobRepository"] = {}
    _instances_lock = threading.Lock()

    @classmethod
    def for_path(cls, path: str | Path) -> "SqliteJobRepository":
        key = str(Path(path).resolve())
        with cls._instances_lock:
            existing = cls._instances.get(key)
            if existing is not None:
                return existing
            instance = cls(path)
            cls._instances[key] = instance
            return instance

    def __init__(self, path: str | Path) -> None:
        self._path = Path(path)
        self._path.parent.mkdir(parents=True, exist_ok=True)
        self._lock = threading.RLock()
        self._cache: dict[str, AnalysisJob] = {}
        self._conn = sqlite3.connect(str(self._path), check_same_thread=False, timeout=30)
        with self._lock:
            self._conn.execute("PRAGMA busy_timeout=30000")
            self._conn.execute("PRAGMA journal_mode=WAL")
            self._conn.execute("PRAGMA synchronous=FULL")
            self._conn.execute("""
                CREATE TABLE IF NOT EXISTS jobs (
                    job_id TEXT PRIMARY KEY,
                    correlation_id TEXT,
                    dashboard_job_id TEXT,
                    status TEXT NOT NULL,
                    payload TEXT NOT NULL,
                    updated_at REAL NOT NULL
                )
                """)
            self._conn.execute(
                "CREATE INDEX IF NOT EXISTS idx_jobs_correlation ON jobs (correlation_id)"
            )
            self._conn.execute(
                "CREATE INDEX IF NOT EXISTS idx_jobs_dashboard ON jobs (dashboard_job_id)"
            )
            self._conn.commit()
            rows = self._conn.execute("SELECT job_id, payload FROM jobs").fetchall()
            for job_id, payload in rows:
                try:
                    self._cache[job_id] = _deserialize_job(payload)
                except Exception:
                    continue

    def _write(self, job: AnalysisJob) -> None:
        self._conn.execute(
            """
            INSERT INTO jobs (job_id, correlation_id, dashboard_job_id, status, payload, updated_at)
            VALUES (?, ?, ?, ?, ?, ?)
            ON CONFLICT(job_id) DO UPDATE SET
                correlation_id=excluded.correlation_id,
                dashboard_job_id=excluded.dashboard_job_id,
                status=excluded.status,
                payload=excluded.payload,
                updated_at=excluded.updated_at
            """,
            (
                job.job_id,
                getattr(job, "correlation_id", None),
                getattr(job, "dashboard_job_id", None),
                job.status.value if isinstance(job.status, JobStatus) else str(job.status),
                _serialize_job(job),
                time.time(),
            ),
        )
        self._conn.commit()

    def create(self, job: AnalysisJob) -> AnalysisJob:
        with self._lock:
            if job.job_id in self._cache:
                raise ValueError(f"Job already exists: {job.job_id}")
            self._write(job)
            self._cache[job.job_id] = job
            return job

    def get(self, job_id: str) -> AnalysisJob | None:
        with self._lock:
            return self._cache.get(job_id)

    def update(self, job: AnalysisJob) -> AnalysisJob:
        with self._lock:
            self._write(job)
            self._cache[job.job_id] = job
            return job

    def list_all(self) -> list[AnalysisJob]:
        with self._lock:
            return list(self._cache.values())

    def close(self) -> None:
        key = str(self._path.resolve())
        with SqliteJobRepository._instances_lock:
            if SqliteJobRepository._instances.get(key) is self:
                del SqliteJobRepository._instances[key]
        with self._lock:
            self._conn.close()
