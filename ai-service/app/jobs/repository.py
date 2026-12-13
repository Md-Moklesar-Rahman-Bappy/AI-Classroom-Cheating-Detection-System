from abc import ABC, abstractmethod

from .models import AnalysisJob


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

    def create(self, job: AnalysisJob) -> AnalysisJob:
        self._store[job.job_id] = job
        return job

    def get(self, job_id: str) -> AnalysisJob | None:
        return self._store.get(job_id)

    def update(self, job: AnalysisJob) -> AnalysisJob:
        self._store[job.job_id] = job
        return job

    def list_all(self) -> list[AnalysisJob]:
        return list(self._store.values())
