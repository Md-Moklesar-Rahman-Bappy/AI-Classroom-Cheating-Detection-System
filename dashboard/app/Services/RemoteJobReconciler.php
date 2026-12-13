<?php

namespace App\Services;

use App\Helpers\AuditHelper;
use App\Models\AnalysisJob;
use Illuminate\Support\Facades\Log;

/**
 * Recovers the remote job for a local AnalysisJob whose submission outcome
 * is unknown (timeout / lost response / killed worker after the request may
 * have been accepted). Lookup is by the stable correlation id, which
 * FastAPI also indexes, so reconciliation never creates a duplicate remote
 * job: it either attaches the existing remote id, confirms absence, or
 * reports that the outcome still cannot be determined.
 */
class RemoteJobReconciler
{
    public const OUTCOME_FOUND = 'found';

    public const OUTCOME_NOT_FOUND = 'not_found';

    public const OUTCOME_UNAVAILABLE = 'unavailable';

    /**
     * @return array{outcome: string, remote: ?array, error: ?string}
     */
    public function reconcile(AnalysisJob $job, AiServiceClient $client): array
    {
        $correlationId = $job->correlation_id ?: null;
        if (! $correlationId) {
            return ['outcome' => self::OUTCOME_UNAVAILABLE, 'remote' => null, 'error' => 'No correlation id recorded for this job.'];
        }
        try {
            $remote = $client->getJobByCorrelation($correlationId, $correlationId);
        } catch (AiServiceException $e) {
            if ($e->statusCode === 404) {
                return ['outcome' => self::OUTCOME_NOT_FOUND, 'remote' => null, 'error' => null];
            }
            Log::warning('Remote job reconciliation lookup failed', ['job_id' => $job->id, 'correlation_id' => $correlationId, 'status_code' => $e->statusCode]);

            return ['outcome' => self::OUTCOME_UNAVAILABLE, 'remote' => null, 'error' => $e->getMessage()];
        } catch (\Throwable $e) {
            Log::warning('Remote job reconciliation lookup exception', ['job_id' => $job->id, 'correlation_id' => $correlationId, 'error' => $e->getMessage()]);

            return ['outcome' => self::OUTCOME_UNAVAILABLE, 'remote' => null, 'error' => 'AI service unavailable during reconciliation lookup.'];
        }
        $remoteId = $remote['job_id'] ?? $remote['remote_job_id'] ?? null;
        if (! $remoteId) {
            // An acknowledgement without a job id proves nothing; treating it
            // as "absent" could trigger a duplicate submission.
            return ['outcome' => self::OUTCOME_UNAVAILABLE, 'remote' => null, 'error' => 'AI service lookup returned no remote job id.'];
        }

        return ['outcome' => self::OUTCOME_FOUND, 'remote' => $remote, 'error' => null];
    }

    /**
     * Attach a recovered remote id exactly once (conditional update, so a
     * concurrent worker that already saved an id always wins), mark the
     * submission acknowledged, and audit the recovery.
     */
    public function attachRemoteJob(AnalysisJob $job, array $remote, string $correlationId): bool
    {
        $remoteId = $remote['job_id'] ?? $remote['remote_job_id'] ?? null;
        if (! $remoteId) {
            return false;
        }
        $updated = AnalysisJob::query()
            ->whereKey($job->id)
            ->whereNull('remote_job_id')
            ->whereNotIn('status', ['cancelled'])
            ->update([
                'remote_job_id' => $remoteId,
                'submission_status' => AnalysisJob::SUBMISSION_SUBMITTED,
                'remote_status' => strtoupper((string) ($remote['status'] ?? 'processing')),
                'remote_progress' => $remote['progress_percent'] ?? $job->remote_progress,
                'correlation_id' => $correlationId,
            ]);
        if ($updated === 1) {
            $job->refresh();
            AuditHelper::log('job_submission_reconciled', 'analysis_job', (string) $job->id, 'success', ['remote_job_id' => $remoteId, 'remote_status' => $remote['status'] ?? null, 'correlation_id' => $correlationId]);
            Log::info('Remote job reconciled by correlation id', ['job_id' => $job->id, 'remote_job_id' => $remoteId, 'correlation_id' => $correlationId]);

            return true;
        }
        $job->refresh();

        return ! empty($job->remote_job_id);
    }

    /**
     * Record that the AI service confirmed it has no job for this
     * correlation id: the submission definitively did not land, so an
     * in-place retry is safe. The original failure reason is preserved.
     */
    public function markConfirmedAbsent(AnalysisJob $job, string $correlationId): void
    {
        $reason = $job->failure_reason
            ? 'AI service confirmed no remote job exists for this correlation; submission did not land. Previous error: '.$job->failure_reason
            : 'AI service confirmed no remote job exists for this correlation; submission did not land.';
        $job->update([
            'submission_status' => AnalysisJob::SUBMISSION_FAILED,
            'status' => 'failed',
            'remote_status' => 'FAILED',
            'failure_reason' => substr($reason, 0, 500),
            'failed_at' => $job->failed_at ?? now(),
        ]);
        AuditHelper::log('job_submission_confirmed_absent', 'analysis_job', (string) $job->id, 'failure', ['correlation_id' => $correlationId, 'failure_reason' => $job->failure_reason]);
    }
}
