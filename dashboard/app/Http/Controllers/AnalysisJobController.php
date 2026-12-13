<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Jobs\ProcessAnalysisJob;
use App\Jobs\SyncAnalysisJob;
use App\Models\AnalysisJob;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\VideoAsset;
use App\Services\AiServiceClient;
use App\Services\LiveSessionSyncService;
use App\Services\RemoteJobReconciler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AnalysisJobController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', AnalysisJob::class);
        $query = AnalysisJob::with(['session.room', 'modelVersion']);
        if ($request->boolean('trashed')) {
            $query = AnalysisJob::onlyTrashed()->with(['session.room', 'modelVersion']);
        }
        $jobs = $query->latest()->paginate(10)->withQueryString();
        $canViewPlayback = auth()->user()->hasAnyRole(['system_admin', 'exam_admin', 'invigilator', 'reviewer']);

        return view('analysis-jobs.index', compact('jobs', 'canViewPlayback'));
    }

    public function create()
    {
        $this->authorize('create', AnalysisJob::class);
        $sessions = ExamSession::all();
        $models = ModelVersion::active()->get();
        $videoAssets = VideoAsset::with('session')->latest()->get();

        return view('analysis-jobs.create', compact('sessions', 'models', 'videoAssets'));
    }

    public function edit(AnalysisJob $analysisJob)
    {
        $this->authorize('update', $analysisJob);
        $sessions = ExamSession::all();
        $models = ModelVersion::active()->get();
        $videoAssets = VideoAsset::with('session')->latest()->get();

        return view('analysis-jobs.edit', compact('analysisJob', 'sessions', 'models', 'videoAssets'));
    }

    public function update(Request $request, AnalysisJob $analysisJob)
    {
        $this->authorize('update', $analysisJob);
        $request->validate([
            'exam_session_id' => 'required|exists:exam_sessions,id',
            'source_type' => 'required|in:recorded_video,live_stream,webcam,test_source',
            'model_version_id' => 'required|exists:model_versions,id',
            'video_asset_id' => 'required_if:source_type,recorded_video|nullable|exists:video_assets,id',
        ]);
        if ($request->source_type === 'recorded_video' && $request->video_asset_id) {
            $asset = VideoAsset::find($request->video_asset_id);
            if (! $asset || $asset->isMissingPhysicalFile()) {
                $reason = $asset
                    ? $asset->missingFileReason()
                    : 'Selected video asset no longer exists. Please re-upload the video and select the new asset.';
                AuditHelper::log('job_edit_validation_failed', 'analysis_job', (string) $analysisJob->id, 'failure', ['reason' => $reason, 'video_asset_id' => $request->video_asset_id]);

                return back()->withErrors(['video_asset_id' => $reason])->withInput();
            }
        }
        $analysisJob->update($request->only(['exam_session_id', 'source_type', 'model_version_id', 'video_asset_id']));
        AuditHelper::log('job_edited', 'analysis_job', (string) $analysisJob->id, 'success', ['changes' => $request->only(['exam_session_id', 'source_type'])]);
        Log::info('Analysis job edited', ['job_id' => $analysisJob->id, 'user_id' => auth()->id()]);

        return redirect()->route('analysis-jobs.show', $analysisJob)->with('success', 'Job updated');
    }

    public function store(Request $request, AiServiceClient $client)
    {
        $this->authorize('create', AnalysisJob::class);
        $request->validate([
            'exam_session_id' => 'required|exists:exam_sessions,id',
            'source_type' => 'required|in:recorded_video,live_stream,webcam,test_source',
            'model_version_id' => 'required|exists:model_versions,id',
            'video_asset_id' => 'required_if:source_type,recorded_video|nullable|exists:video_assets,id',
        ]);
        // Prevent duplicate submission: same session + video + model within 5 minutes
        $recent = AnalysisJob::where('exam_session_id', $request->exam_session_id)
            ->where('video_asset_id', $request->video_asset_id)
            ->where('model_version_id', $request->model_version_id)
            ->where('created_at', '>', now()->subMinutes(5))
            ->whereIn('status', ['pending', 'queued', 'processing'])
            ->first();
        if ($recent) {
            return back()->withErrors(['video_asset_id' => 'Duplicate job submission detected (job '.$recent->id.' is '.$recent->status.')'])->withInput();
        }
        $job = AnalysisJob::create([
            'exam_session_id' => $request->exam_session_id,
            'source_type' => $request->source_type,
            'video_asset_id' => $request->video_asset_id,
            'model_version_id' => $request->model_version_id,
            'status' => 'pending',
            'submission_status' => AnalysisJob::SUBMISSION_QUEUED,
            'remote_status' => 'QUEUED',
            'remote_progress' => 0,
            'config' => ['width' => 640, 'height' => 360, 'process_every_n_frames' => 3, 'confidence' => 0.25],
            'progress_percent' => 0,
            'correlation_id' => (string) Str::uuid(),
            'created_by' => auth()->id(),
        ]);
        if ($request->source_type === 'recorded_video' && $request->video_asset_id) {
            $asset = VideoAsset::find($request->video_asset_id);
            if ($asset) {
                $path = 'video_assets/'.$asset->stored_filename;
                $exists = Storage::disk('local')->exists($path);
                $abs = Storage::disk('local')->path($path);
                $readable = $exists && file_exists($abs) && is_readable($abs) && filesize($abs) > 0;
                if (! $readable) {
                    $reason = ! $exists ? 'Video file not found on server (missing storage). Please re-upload.' : (! file_exists($abs) ? 'Video file path mismatch on server.' : (! is_readable($abs) ? 'Video file not readable (permission denied).' : 'Video file is empty (0 bytes). Please re-upload.'));
                    $job->update(['status' => 'failed', 'remote_status' => 'FAILED', 'submission_status' => AnalysisJob::SUBMISSION_FAILED, 'failure_reason' => $reason, 'failed_at' => now()]);
                    AuditHelper::log('job_validation_failed', 'analysis_job', (string) $job->id, 'failure', ['reason' => $reason, 'asset_id' => $asset->id, 'path' => $path, 'exists' => $exists, 'file_exists' => file_exists($abs) ? 'yes' : 'no', 'size' => file_exists($abs) ? filesize($abs) : null]);
                    Log::warning('Analysis job validation failed before dispatch', ['job_id' => $job->id, 'reason' => $reason, 'path' => $path]);

                    return redirect()->route('analysis-jobs.show', $job)->withErrors(['video' => $reason]);
                }
            }
        }
        AuditHelper::log('job_created', 'analysis_job', (string) $job->id, 'success', ['source_type' => $job->source_type, 'correlation_id' => $job->correlation_id, 'remote_status' => 'QUEUED']);
        // Dispatch async processing - do not block controller
        ProcessAnalysisJob::dispatch($job->id, $job->correlation_id);

        return redirect()->route('analysis-jobs.show', $job)->with('success', 'Job queued (ID '.$job->id.'). Processing in background. Refresh to see progress.');
    }

    public function show(AnalysisJob $analysisJob)
    {
        $this->authorize('view', $analysisJob);
        $analysisJob->load(['session', 'videoAsset', 'modelVersion', 'events.evidences', 'metrics', 'cameraSource']);
        // Auto-sync if remote job exists and not completed. Live streams use
        // the live health/events endpoints, never recorded-job progress.
        if ($analysisJob->remote_job_id && ! in_array($analysisJob->status, ['completed', 'failed', 'cancelled'])) {
            try {
                $client = app(AiServiceClient::class);
                if ($analysisJob->isLiveStream()) {
                    app(LiveSessionSyncService::class)->syncLiveJob($analysisJob, $client);
                    $analysisJob->load(['events.evidences', 'metrics']);
                } else {
                    $remote = $client->getJob($analysisJob->remote_job_id, $analysisJob->correlation_id);
                    $analysisJob->update(['remote_status' => $remote['status'] ?? null, 'remote_progress' => $remote['progress_percent'] ?? null]);
                    if (isset($remote['progress_percent']) && $remote['progress_percent'] != $analysisJob->progress_percent) {
                        $analysisJob->update(['progress_percent' => $remote['progress_percent']]);
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return view('analysis-jobs.show', compact('analysisJob'));
    }

    public function sync(AnalysisJob $analysisJob, AiServiceClient $client)
    {
        $this->authorize('view', $analysisJob);
        $analysisJob->update(['last_sync_attempt_at' => now()]);
        if (! $analysisJob->remote_job_id) {
            // Never overwrite the submission state with a generic SYNC_ERROR:
            // during the (synchronous, potentially long) FastAPI submission
            // the remote id is legitimately absent, and after a lost
            // acknowledgement the outcome must be reconciled, not guessed.
            $submissionStatus = $analysisJob->submissionStatus();
            Log::warning('Sync no remote job', ['job_id' => $analysisJob->id, 'status' => $analysisJob->status, 'remote_status' => $analysisJob->remote_status, 'submission_status' => $submissionStatus]);
            if ($submissionStatus === AnalysisJob::SUBMISSION_SUBMITTING && ! $analysisJob->isSubmissionStale()) {
                $reason = 'Submission still in progress — the AI service has not yet acknowledged this job, so there is no remote job to sync yet. Refresh shortly; do not resubmit (status: '.$analysisJob->status.', submission: '.$submissionStatus.', correlation: '.($analysisJob->correlation_id ?? 'none').').';
                AuditHelper::log('job_sync_no_remote', 'analysis_job', (string) $analysisJob->id, 'failure', ['reason' => $reason, 'status' => $analysisJob->status, 'remote_status' => $analysisJob->remote_status, 'submission_status' => $submissionStatus]);

                return back()->withErrors(['job' => $reason]);
            }
            if ($submissionStatus === AnalysisJob::SUBMISSION_UNKNOWN || $analysisJob->isSubmissionStale() || $submissionStatus === AnalysisJob::SUBMISSION_SUBMITTED) {
                return $this->reconcileWithoutRemoteJob($analysisJob, $client);
            }
            if ($submissionStatus === AnalysisJob::SUBMISSION_FAILED) {
                $reason = 'Remote job was never created: '.($analysisJob->failure_reason ?: 'submission failed before the AI service accepted the job').' (status: '.$analysisJob->status.', submission: '.$submissionStatus.', correlation: '.($analysisJob->correlation_id ?? 'none').'). Use “Retry Submission” to submit this same job again.';
            } else {
                $reason = 'Job not yet submitted to the AI service (status: '.$analysisJob->status.', submission: '.$submissionStatus.', correlation: '.($analysisJob->correlation_id ?? 'none').'). It is queued locally; submission has not been attempted or acknowledged yet.';
            }
            AuditHelper::log('job_sync_no_remote', 'analysis_job', (string) $analysisJob->id, 'failure', ['reason' => $reason, 'status' => $analysisJob->status, 'remote_status' => $analysisJob->remote_status, 'submission_status' => $submissionStatus]);

            return back()->withErrors(['job' => $reason]);
        }
        if ($analysisJob->isLiveStream()) {
            try {
                $result = app(LiveSessionSyncService::class)->syncLiveJob($analysisJob, $client);
                $meta = $result['metadata'] ?? [];
                AuditHelper::log('live_job_synced', 'analysis_job', (string) $analysisJob->id, 'success', ['frames_captured' => $meta['frames_captured'] ?? null, 'frames_processed' => $meta['frames_processed'] ?? null, 'events_imported' => $result['events_imported'] ?? 0]);

                return back()->with('success', 'Synced live monitoring: '.($meta['frames_captured'] ?? 0).' captured, '.($meta['frames_processed'] ?? 0).' processed, '.($result['events_imported'] ?? 0).' new events.');
            } catch (\Throwable $e) {
                return back()->withErrors(['sync' => $e->getMessage()]);
            }
        }
        try {
            $remote = $client->getJob($analysisJob->remote_job_id, $analysisJob->correlation_id);
            $analysisJob->update(['remote_status' => $remote['status'] ?? null, 'remote_progress' => $remote['progress_percent'] ?? $analysisJob->remote_progress, 'progress_percent' => $remote['progress_percent'] ?? $analysisJob->progress_percent]);
            // If completed remotely but not synced locally, resume the
            // idempotent sync job. This also covers partially synced jobs
            // (some events imported, evidence/metrics not yet synced):
            // ProcessAnalysisJob deduplicates by remote event/evidence id.
            if (($remote['status'] ?? '') === 'completed' && $analysisJob->status !== 'completed') {
                SyncAnalysisJob::dispatch($analysisJob->id);
            }

            return back()->with('success', 'Synced: '.$remote['status']);
        } catch (\Throwable $e) {
            return back()->withErrors(['sync' => $e->getMessage()]);
        }
    }

    /**
     * Recover the remote job by correlation id for a local job whose
     * submission outcome is unknown. Found: attach the remote id and resume
     * synchronization via the idempotent processing job. Confirmed absent:
     * record the confirmed submission failure so a safe in-place retry is
     * offered. Unavailable: keep SUBMISSION_UNKNOWN — never guess.
     */
    private function reconcileWithoutRemoteJob(AnalysisJob $analysisJob, AiServiceClient $client)
    {
        $reconciler = app(RemoteJobReconciler::class);
        $result = $reconciler->reconcile($analysisJob, $client);
        if ($result['outcome'] === RemoteJobReconciler::OUTCOME_FOUND) {
            if ($reconciler->attachRemoteJob($analysisJob, $result['remote'], $analysisJob->correlation_id ?? '')) {
                ProcessAnalysisJob::dispatch($analysisJob->id, $analysisJob->correlation_id);

                return back()->with('success', 'Recovered remote job '.($result['remote']['job_id'] ?? $result['remote']['remote_job_id'] ?? '').' by correlation id; synchronization resumed in the background. Refresh shortly.');
            }
            $analysisJob->refresh();
            if ($analysisJob->remote_job_id) {
                return back()->with('success', 'Remote job '.$analysisJob->remote_job_id.' is already linked; synchronization resumed.');
            }

            return back()->withErrors(['job' => 'Remote job lookup found a job, but it could not be linked to this local job. Check diagnostics; do not resubmit.']);
        }
        if ($result['outcome'] === RemoteJobReconciler::OUTCOME_NOT_FOUND) {
            $reconciler->markConfirmedAbsent($analysisJob, $analysisJob->correlation_id ?? '');
            AuditHelper::log('job_sync_no_remote', 'analysis_job', (string) $analysisJob->id, 'failure', ['reason' => 'AI service confirmed no remote job for correlation; submission did not land.', 'submission_status' => AnalysisJob::SUBMISSION_FAILED]);

            return back()->withErrors(['job' => 'AI service confirmed no remote job exists for this correlation — the submission never landed. Use “Retry Submission” to submit this same job safely.']);
        }
        $reason = 'Submission outcome is still unknown and the AI service could not be checked ('.($result['error'] ?? 'unavailable').'). The job was reconciled against correlation '.($analysisJob->correlation_id ?? 'none').'; do not resubmit blindly — file this correlation with the error.';
        AuditHelper::log('job_sync_no_remote', 'analysis_job', (string) $analysisJob->id, 'failure', ['reason' => $reason, 'submission_status' => AnalysisJob::SUBMISSION_UNKNOWN]);

        return back()->withErrors(['job' => $reason]);
    }

    public function reconcile(AnalysisJob $analysisJob, AiServiceClient $client)
    {
        $this->authorize('reconcile', $analysisJob);
        $analysisJob->update(['last_sync_attempt_at' => now()]);
        if ($analysisJob->remote_job_id) {
            return back()->withErrors(['job' => 'Remote job '.$analysisJob->remote_job_id.' is already linked to this job; use Refresh Status instead.']);
        }
        if ($analysisJob->submissionStatus() === AnalysisJob::SUBMISSION_SUBMITTING && ! $analysisJob->isSubmissionStale()) {
            return back()->withErrors(['job' => 'Submission is still in progress; reconciliation is only safe once the attempt is stale or its outcome is known unknown. Refresh shortly.']);
        }

        return $this->reconcileWithoutRemoteJob($analysisJob, $client);
    }

    /**
     * Resubmit THIS local job (same correlation id) after the AI service
     * definitively confirmed no remote job exists. Unlike retry(), no new
     * local job is created. The reset is an atomic conditional update so
     * concurrent clicks cannot queue duplicate submissions.
     */
    public function retrySubmission(AnalysisJob $analysisJob)
    {
        $this->authorize('retrySubmission', $analysisJob);
        if ($analysisJob->source_type === 'recorded_video' && $analysisJob->video_asset_id) {
            $asset = VideoAsset::find($analysisJob->video_asset_id);
            if (! $asset || $asset->isMissingPhysicalFile()) {
                $reason = $asset
                    ? $asset->missingFileReason()
                    : 'Video asset no longer exists. Please re-upload the video and create a new analysis job.';
                AuditHelper::log('job_submission_retry_blocked_missing_file', 'analysis_job', (string) $analysisJob->id, 'failure', ['reason' => $reason, 'video_asset_id' => $analysisJob->video_asset_id]);

                return back()->withErrors(['job' => 'Cannot retry submission: '.$reason]);
            }
        }
        $reset = AnalysisJob::query()
            ->whereKey($analysisJob->id)
            ->whereNull('remote_job_id')
            ->where(function ($q) {
                $q->where('submission_status', AnalysisJob::SUBMISSION_FAILED)
                    ->orWhere(function ($legacy) {
                        $legacy->whereNull('submission_status')
                            ->where('status', 'failed');
                    });
            })
            ->update([
                'status' => 'pending',
                'submission_status' => AnalysisJob::SUBMISSION_QUEUED,
                'remote_status' => 'QUEUED',
                'remote_progress' => 0,
                'progress_percent' => 0,
                'failure_reason' => null,
                'failed_at' => null,
            ]);
        if ($reset !== 1) {
            return back()->withErrors(['job' => 'This job is already being submitted or can no longer be safely retried. Refresh the job details.']);
        }
        $analysisJob->refresh();
        AuditHelper::log('job_submission_retry', 'analysis_job', (string) $analysisJob->id, 'success', ['correlation_id' => $analysisJob->correlation_id]);
        ProcessAnalysisJob::dispatch($analysisJob->id, $analysisJob->correlation_id);

        return redirect()->route('analysis-jobs.show', $analysisJob)->with('success', 'Submission retry queued for this job (same correlation id). Processing in background.');
    }

    public function cancel(AnalysisJob $analysisJob, AiServiceClient $client)
    {
        $this->authorize('cancel', $analysisJob);
        if (in_array($analysisJob->status, ['completed', 'failed', 'cancelled'])) {
            return back()->withErrors(['job' => 'Cannot cancel '.$analysisJob->status]);
        }
        try {
            if ($analysisJob->remote_job_id) {
                try {
                    if ($analysisJob->isLiveStream()) {
                        $client->stopLiveSession($analysisJob->remote_job_id, $analysisJob->correlation_id);
                    } else {
                        $client->cancelJob($analysisJob->remote_job_id, $analysisJob->correlation_id);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Remote cancel failed, still cancelling locally', ['job_id' => $analysisJob->id, 'error' => $e->getMessage()]);
                }
            }
            if ($analysisJob->isLiveStream()) {
                $analysisJob->update(['completed_at' => $analysisJob->completed_at ?? now()]);
                try {
                    app(LiveSessionSyncService::class)->syncLiveJob($analysisJob, $client);
                } catch (\Throwable $e) {
                    Log::warning('Live sync on cancel failed', ['job_id' => $analysisJob->id, 'error' => $e->getMessage()]);
                }
                $analysisJob->update(['status' => 'cancelled', 'remote_status' => 'stopped', 'completed_at' => $analysisJob->completed_at ?? now()]);
            } else {
                $analysisJob->update(['status' => 'cancelled', 'progress_percent' => 100]);
            }
            AuditHelper::log('job_cancelled', 'analysis_job', (string) $analysisJob->id);

            return back()->with('success', 'Job cancelled');
        } catch (\Throwable $e) {
            return back()->withErrors(['cancel' => $e->getMessage()]);
        }
    }

    public function retry(AnalysisJob $analysisJob)
    {
        $this->authorize('retry', $analysisJob);
        if (! in_array($analysisJob->status, ['failed', 'cancelled'])) {
            return back()->withErrors(['job' => 'Can only retry failed/cancelled']);
        }
        if ($analysisJob->source_type === 'recorded_video' && $analysisJob->video_asset_id) {
            $asset = VideoAsset::find($analysisJob->video_asset_id);
            if (! $asset || $asset->isMissingPhysicalFile()) {
                $reason = $asset
                    ? $asset->missingFileReason()
                    : 'Video asset no longer exists. Please re-upload the video and create a new analysis job.';
                AuditHelper::log('job_retry_blocked_missing_file', 'analysis_job', (string) $analysisJob->id, 'failure', ['reason' => $reason, 'video_asset_id' => $analysisJob->video_asset_id]);

                return back()->withErrors(['job' => 'Cannot retry: '.$reason]);
            }
        }
        $newJob = AnalysisJob::create([
            'exam_session_id' => $analysisJob->exam_session_id,
            'source_type' => $analysisJob->source_type,
            'video_asset_id' => $analysisJob->video_asset_id,
            'model_version_id' => $analysisJob->model_version_id,
            'status' => 'pending',
            'submission_status' => AnalysisJob::SUBMISSION_QUEUED,
            'remote_status' => 'QUEUED',
            'config' => $analysisJob->config,
            'correlation_id' => (string) Str::uuid(),
            'created_by' => auth()->id(),
        ]);
        AuditHelper::log('job_retry', 'analysis_job', (string) $newJob->id, 'success', ['from_job' => $analysisJob->id]);
        ProcessAnalysisJob::dispatch($newJob->id, $newJob->correlation_id);

        return redirect()->route('analysis-jobs.show', $newJob)->with('success', 'Retry queued as job '.$newJob->id);
    }

    public function destroy(AnalysisJob $analysisJob)
    {
        $this->authorize('delete', $analysisJob);
        $id = $analysisJob->id;
        $analysisJob->delete();
        AuditHelper::log('job_deleted', 'analysis_job', (string) $id, 'success', ['soft_deleted' => true]);
        Log::info('Analysis job soft deleted', ['job_id' => $id, 'user_id' => auth()->id()]);

        return redirect()->route('analysis-jobs.index')->with('success', 'Job deleted (soft)');
    }

    public function restore($id)
    {
        $j = AnalysisJob::onlyTrashed()->findOrFail($id);
        $this->authorize('delete', $j);
        $j->restore();
        AuditHelper::log('job_restored', 'analysis_job', (string) $id);

        return back()->with('success', 'Job restored');
    }
}
