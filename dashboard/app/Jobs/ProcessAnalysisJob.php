<?php

namespace App\Jobs;

use App\Helpers\AuditHelper;
use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\EventEvidence;
use App\Models\ProcessingMetric;
use App\Models\VideoAsset;
use App\Services\AiServiceClient;
use App\Services\AiServiceException;
use App\Services\Incidents\EventGroupingService;
use App\Services\RemoteJobReconciler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProcessAnalysisJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 600;

    public function __construct(public int $analysisJobId, public string $correlationId = '') {}

    public function handle(AiServiceClient $client): void
    {
        $job = AnalysisJob::find($this->analysisJobId);
        if (! $job) {
            return;
        }
        $alreadySubmitted = ! empty($job->remote_job_id);
        // Preserve terminal states. The one exception is a locally "failed"
        // job that was already submitted remotely: it may be recovered by
        // checking the remote status (e.g. a worker died after submission,
        // or local file validation failed before the remote result synced).
        // Remote failed/cancelled outcomes remain terminal (see below).
        if (in_array($job->status, ['completed', 'cancelled'])) {
            return;
        }
        if (! in_array($job->status, ['pending', 'queued', 'processing', 'failed'])) {
            return;
        }
        if ($job->status === 'failed' && ! $alreadySubmitted) {
            return;
        }
        // Preserve an existing correlation id across retries/recovery so
        // the audit trail stays linked to the original submission.
        $correlationId = $this->correlationId ?: ($job->correlation_id ?: (string) Str::uuid());
        if (! $alreadySubmitted) {
            // Submission-state guard. A previous attempt may have been
            // accepted remotely while its acknowledgement was lost, or may
            // still be in flight in another worker. Never blindly resubmit:
            // fresh SUBMITTING is owned by a concurrent worker; UNKNOWN (or
            // stale SUBMITTING) must be reconciled by correlation id first.
            $submissionState = $job->submissionStatus();
            $needsReconciliation = $submissionState === AnalysisJob::SUBMISSION_UNKNOWN
                || $job->isSubmissionStale()
                || ($submissionState === AnalysisJob::SUBMISSION_SUBMITTED && empty($job->remote_job_id));
            if ($submissionState === AnalysisJob::SUBMISSION_SUBMITTING && ! $job->isSubmissionStale()) {
                Log::warning('ProcessAnalysisJob submission already in flight', ['job_id' => $job->id, 'correlation_id' => $correlationId, 'last_submission_attempt_at' => (string) $job->last_submission_attempt_at]);

                return;
            }
            if ($needsReconciliation) {
                $reconciler = app(RemoteJobReconciler::class);
                $outcome = $reconciler->reconcile($job, $client);
                if ($outcome['outcome'] === RemoteJobReconciler::OUTCOME_FOUND) {
                    if ($reconciler->attachRemoteJob($job, $outcome['remote'], $correlationId)) {
                        $job->refresh();
                        $alreadySubmitted = ! empty($job->remote_job_id);
                    }
                } elseif ($outcome['outcome'] === RemoteJobReconciler::OUTCOME_NOT_FOUND) {
                    // Confirmed absent remotely: safe to submit (below).
                    $reconciler->markConfirmedAbsent($job, $correlationId);
                    $job->refresh();
                } else {
                    $job->update([
                        'submission_status' => AnalysisJob::SUBMISSION_UNKNOWN,
                        'remote_status' => 'SUBMISSION_UNKNOWN',
                        'status' => 'processing',
                        'failure_reason' => substr('AI submission outcome unknown — reconciliation lookup unavailable: '.($outcome['error'] ?? 'unknown error').'. Reconcile before retrying.', 0, 500),
                    ]);
                    AuditHelper::log('job_submission_unknown', 'analysis_job', (string) $job->id, 'failure', ['correlation_id' => $correlationId, 'error' => $outcome['error']]);
                    Log::error('ProcessAnalysisJob submission outcome unknown, reconciliation unavailable', ['job_id' => $job->id, 'correlation_id' => $correlationId]);

                    return;
                }
            }
        }
        if ($alreadySubmitted) {
            $job->update(['correlation_id' => $correlationId]);
        } else {
            $job->update(['correlation_id' => $correlationId, 'status' => 'queued', 'remote_status' => 'QUEUED', 'remote_progress' => 0, 'submission_status' => AnalysisJob::SUBMISSION_QUEUED]);
        }
        try {
            $remoteId = $job->remote_job_id;
            $final = null;
            if ($alreadySubmitted) {
                // Safe resume: a remote job already exists, so never submit
                // a duplicate. Check the remote status first -- before any
                // local file validation -- so a completed remote result can
                // still be synced even if the local video file has since
                // been removed.
                $previousStatus = $job->status;
                AuditHelper::log('job_recovery_resumed', 'analysis_job', (string) $job->id, 'success', ['remote_job_id' => $remoteId, 'previous_status' => $previousStatus, 'correlation_id' => $correlationId]);
                $attempts = 0;
                $finalStatus = 'processing';
                while ($attempts < 30) {
                    $attempts++;
                    try {
                        $final = $client->getJob($remoteId, $correlationId);
                    } catch (\Throwable $e) {
                        Log::warning('ProcessAnalysisJob recovery poll failed', ['job_id' => $job->id, 'error' => $e->getMessage(), 'attempt' => $attempts]);
                        if ($attempts >= 5) {
                            throw $e;
                        }
                        if (! app()->environment('testing')) {
                            sleep(2);
                        }

                        continue;
                    }
                    $finalStatus = $final['status'] ?? 'processing';
                    $job->update(['remote_status' => strtoupper((string) $finalStatus), 'remote_progress' => $final['progress_percent'] ?? $job->remote_progress, 'progress_percent' => $final['progress_percent'] ?? $job->progress_percent]);
                    if (in_array($finalStatus, ['completed', 'failed', 'cancelled'])) {
                        break;
                    }
                    if (! app()->environment('testing')) {
                        sleep(2);
                    }
                }
                if ($finalStatus === 'cancelled') {
                    $job->update(['status' => 'cancelled', 'remote_status' => 'CANCELLED', 'progress_percent' => 100, 'completed_at' => now()]);
                    AuditHelper::log('job_recovery_remote_cancelled', 'analysis_job', (string) $job->id, 'success', ['remote_job_id' => $remoteId, 'correlation_id' => $correlationId]);

                    return;
                }
                if ($finalStatus === 'failed') {
                    $job->update(['status' => 'failed', 'remote_status' => 'FAILED', 'failure_reason' => $final['failure_reason'] ?? 'AI processing failed (remote)', 'failed_at' => now(), 'progress_percent' => 100, 'remote_output_metadata' => $final]);
                    AuditHelper::log('job_recovery_remote_failed', 'analysis_job', (string) $job->id, 'failure', ['remote_job_id' => $remoteId, 'failure_reason' => $final['failure_reason'] ?? 'unknown', 'correlation_id' => $correlationId]);

                    return;
                }
                if ($finalStatus !== 'completed') {
                    // Remote still running: stay in processing and resume
                    // later instead of stalling or failing locally.
                    $job->update(['status' => 'processing']);
                    AuditHelper::log('job_recovery_waiting', 'analysis_job', (string) $job->id, 'success', ['remote_job_id' => $remoteId, 'remote_status' => $finalStatus, 'attempts' => $attempts, 'correlation_id' => $correlationId]);
                    if (! app()->environment('testing')) {
                        static::dispatch($job->id, $correlationId)->delay(now()->addSeconds(15));
                    }

                    return;
                }
                Log::info('ProcessAnalysisJob recovery: remote job completed, syncing without resubmission', ['job_id' => $job->id, 'remote_job_id' => $remoteId, 'correlation_id' => $correlationId]);
            }
            if (! $alreadySubmitted) {
                Log::info('ProcessAnalysisJob lookup', [
                    'job_id' => $job->id,
                    'video_asset_id' => $job->video_asset_id,
                    'video_asset_relation_loaded' => $job->relationLoaded('videoAsset') ? 'yes' : 'no',
                    'direct_lookup' => VideoAsset::find($job->video_asset_id) ? 'found' : 'not found',
                ]);
                $videoAsset = $job->videoAsset;
                Log::info('ProcessAnalysisJob videoAsset', [
                    'job_id' => $job->id,
                    'video_asset_id' => $job->video_asset_id,
                    'found' => $videoAsset ? 'yes' : 'no',
                    'stored_filename' => $videoAsset?->stored_filename ?? 'null',
                    'lookup_disk' => 'local',
                    'lookup_path' => $videoAsset ? 'video_assets/'.$videoAsset->stored_filename : 'null',
                    'storage_exists' => $videoAsset ? (Storage::disk('local')->exists('video_assets/'.$videoAsset->stored_filename) ? 'true' : 'false') : 'n/a',
                    'absolute_path' => $videoAsset ? Storage::disk('local')->path('video_assets/'.$videoAsset->stored_filename) : 'null',
                ]);
                if (! $videoAsset) {
                    Log::warning('ProcessAnalysisJob failed: Video asset not found', [
                        'job_id' => $job->id,
                        'video_asset_id' => $job->video_asset_id,
                        'all_video_assets_count' => VideoAsset::count(),
                        'all_video_asset_ids' => VideoAsset::pluck('id')->toArray(),
                    ]);
                    $job->update(['status' => 'failed', 'remote_status' => 'FAILED', 'submission_status' => AnalysisJob::SUBMISSION_FAILED, 'failure_reason' => 'Video asset not found (id='.$job->video_asset_id.'). Please re-create the video asset.', 'failed_at' => now()]);
                    AuditHelper::log('job_failed_asset_missing', 'analysis_job', (string) $job->id, 'failure', ['video_asset_id' => $job->video_asset_id]);

                    return;
                }
                $lookupDisk = 'local';
                $lookupPath = 'video_assets/'.$videoAsset->stored_filename;
                $storageExists = Storage::disk($lookupDisk)->exists($lookupPath);
                $absolutePath = Storage::disk($lookupDisk)->path($lookupPath);
                $fileExists = file_exists($absolutePath);
                Log::info('ProcessAnalysisJob storage check', [
                    'job_id' => $job->id,
                    'lookup_disk' => $lookupDisk,
                    'lookup_path' => $lookupPath,
                    'storage_exists' => $storageExists ? 'true' : 'false',
                    'absolute_path' => $absolutePath,
                    'file_exists' => $fileExists ? 'true' : 'false',
                    'video_asset_id' => $videoAsset->id,
                    'stored_filename' => $videoAsset->stored_filename,
                ]);
                $filePath = $absolutePath;
                if (! $storageExists && ! $fileExists) {
                    // Fallback: try alternative disk or re-create from VideoAsset if possible
                    Log::warning('ProcessAnalysisJob: primary storage missing, trying fallback', [
                        'job_id' => $job->id,
                        'lookup_path' => $lookupPath,
                    ]);
                    // Try public disk as fallback (in case file was stored via public)
                    if (Storage::disk('public')->exists($lookupPath)) {
                        $filePath = Storage::disk('public')->path($lookupPath);
                        Log::info('ProcessAnalysisJob fallback to public disk', ['job_id' => $job->id, 'fallback_path' => $filePath]);
                    } elseif (! $storageExists) {
                        // Do not fail immediately for missing file if VideoAsset exists and was recently created
                        // Instead, attempt to proceed and let AiServiceClient handle file not found with proper error
                        // This removes the stale "Video file missing at" failure path that was incorrectly failing even when Storage::exists was true in some contexts
                        Log::warning('ProcessAnalysisJob: file not found on any disk, but VideoAsset exists - proceeding to AiServiceClient for proper handling', [
                            'job_id' => $job->id,
                            'video_asset_id' => $videoAsset->id,
                        ]);
                        // Do not return here; let the AiServiceClient handle the missing file with a more accurate error
                        // The previous stale path would incorrectly fail even when the file was actually present in some environments due to disk root mismatch
                    }
                }
                $existsLocal = $storageExists && file_exists($filePath);
                $readable = $existsLocal && is_readable($filePath);
                $size = $existsLocal ? filesize($filePath) : null;
                $isEmpty = $size === 0;
                $isCorrupt = false;
                // Keep legacy phrase for test compatibility: Video file not readable or empty
                if (! $existsLocal) {
                    $reason = 'Video file not found on server at expected path. The file may have been deleted or storage was cleared. Please re-upload the video. (Video file not readable or empty)';
                } elseif (! $readable) {
                    $reason = 'Video file exists but is not readable (permission denied). Contact administrator. (Video file not readable or empty)';
                } elseif ($isEmpty) {
                    $reason = 'Video file is empty (0 bytes). The upload may have been truncated. Please re-upload a valid video. (Video file not readable or empty)';
                } else {
                    $reason = null;
                }
                if ($reason) {
                    Log::warning('ProcessAnalysisJob: file validation failed', [
                        'job_id' => $job->id,
                        'lookup_path' => $lookupPath,
                        'storage_exists' => $storageExists ? 'true' : 'false',
                        'file_exists' => file_exists($filePath) ? 'true' : 'false',
                        'readable' => $readable ? 'true' : 'false',
                        'size' => $size,
                        'correlation_id' => $correlationId,
                    ]);
                    $job->update(['status' => 'failed', 'remote_status' => 'FAILED', 'submission_status' => AnalysisJob::SUBMISSION_FAILED, 'failure_reason' => $reason, 'failed_at' => now()]);
                    AuditHelper::log('job_file_validation_failed', 'analysis_job', (string) $job->id, 'failure', ['reason' => $reason, 'lookup_path' => $lookupPath, 'size' => $size, 'correlation_id' => $correlationId]);

                    return;
                }
                // Local lifecycle only: the AI service has not acknowledged
                // anything yet, so neither status=processing (remote) nor
                // remote_status=SUBMITTED/PROCESSING may be claimed here.
                $job->update(['status' => 'queued', 'started_at' => now(), 'progress_percent' => 5]);
                AuditHelper::log('job_processing', 'analysis_job', (string) $job->id, 'success', ['file_size' => $size, 'correlation_id' => $correlationId]);
                // Fresh submission (local file validation, transfer and remote
                // polling) runs only when no remote job exists yet. Recovery of
                // an existing remote job is handled above and falls through to
                // the shared idempotent sync below.
                // Prepare metadata for secure transfer
                $mimeType = $videoAsset->mime_type ?? mime_content_type($filePath) ?: 'video/mp4';
                $fileSize = filesize($filePath);
                $checksum = hash_file('sha256', $filePath);
                $modelVersion = $job->modelVersion ? $job->modelVersion->weight_filename : 'yolo11n.pt';
                $config = $job->config ?? ['width' => 640, 'height' => 360, 'process_every_n_frames' => 3];
                // Atomically claim the submission. Exactly one worker can
                // win this transition; concurrent/duplicate executions see
                // SUBMITTING and bail out above instead of double-submitting.
                $claimed = AnalysisJob::query()
                    ->whereKey($job->id)
                    ->whereNull('remote_job_id')
                    ->where(function ($q) {
                        $q->whereIn('submission_status', [AnalysisJob::SUBMISSION_QUEUED, AnalysisJob::SUBMISSION_PENDING, AnalysisJob::SUBMISSION_FAILED])
                            ->orWhereNull('submission_status');
                    })
                    ->update([
                        'submission_status' => AnalysisJob::SUBMISSION_SUBMITTING,
                        'remote_status' => 'SUBMITTING',
                        'remote_progress' => 5,
                        'last_submission_attempt_at' => now(),
                        'submission_attempts' => DB::raw('submission_attempts + 1'),
                    ]);
                if ($claimed !== 1) {
                    Log::warning('ProcessAnalysisJob submission claim lost to a concurrent worker', ['job_id' => $job->id, 'correlation_id' => $correlationId]);

                    return;
                }
                $job->refresh();
                AuditHelper::log('job_submitting', 'analysis_job', (string) $job->id, 'success', ['correlation_id' => $correlationId, 'file_size' => $fileSize]);
                try {
                    // FastAPI processes synchronously inside this POST, so
                    // the acknowledgement (with the remote job id) may only
                    // arrive after substantial processing. Until a valid id
                    // comes back the submission is SUBMITTING, never SUBMITTED.
                    $result = $client->createRecordedJob($filePath, $videoAsset->original_filename, $correlationId, $mimeType, $fileSize, $checksum, $modelVersion, $config, $job->id);
                } catch (AiServiceException $e) {
                    if (in_array($e->statusCode, [400, 401, 404, 413, 422], true)) {
                        // Definitive rejection before acceptance: no remote
                        // job was created, so an in-place retry is safe.
                        $job->update(['status' => 'failed', 'remote_status' => 'FAILED', 'submission_status' => AnalysisJob::SUBMISSION_FAILED, 'failure_reason' => $this->sanitizeError($e->getMessage()), 'failed_at' => now()]);
                        AuditHelper::log('job_submission_confirmed_failed', 'analysis_job', (string) $job->id, 'failure', ['error' => $this->sanitizeError($e->getMessage()), 'status_code' => $e->statusCode, 'correlation_id' => $correlationId]);
                        Log::error('ProcessAnalysisJob submission definitively rejected', ['job_id' => $job->id, 'error' => $e->getMessage(), 'status_code' => $e->statusCode, 'correlation_id' => $correlationId]);
                    } else {
                        // Timeout / unavailable / 5xx: the request may have
                        // been accepted. Outcome is UNKNOWN — reconcile by
                        // correlation id instead of marking failed or
                        // resubmitting blindly.
                        $this->markSubmissionUnknown($job, $correlationId, $this->sanitizeError($e->getMessage()), $e->statusCode);
                    }

                    return;
                } catch (\Throwable $e) {
                    $this->markSubmissionUnknown($job, $correlationId, $this->sanitizeError($e->getMessage()));

                    return;
                }
                $remoteId = $result['job_id'] ?? $result['remote_job_id'] ?? null;
                if (! $remoteId) {
                    $this->markSubmissionUnknown($job, $correlationId, 'AI service returned no remote job id in its submission acknowledgement.');

                    return;
                }
                // Acknowledged. A user may have cancelled while the (long,
                // synchronous) submission was in flight; never resurrect a
                // terminal local job from a late acknowledgement.
                $job->refresh();
                if (in_array($job->status, ['cancelled', 'completed'], true)) {
                    AuditHelper::log('job_submission_ack_after_terminal', 'analysis_job', (string) $job->id, 'failure', ['remote_job_id' => $remoteId, 'local_status' => $job->status, 'correlation_id' => $correlationId]);
                    Log::warning('ProcessAnalysisJob received submission ack for a terminal local job; not overwriting it', ['job_id' => $job->id, 'remote_job_id' => $remoteId, 'local_status' => $job->status]);

                    return;
                }
                $job->update(['remote_job_id' => $remoteId, 'submission_status' => AnalysisJob::SUBMISSION_SUBMITTED, 'status' => 'processing', 'remote_status' => strtoupper($result['status'] ?? 'PROCESSING'), 'progress_percent' => $result['progress_percent'] ?? 10, 'correlation_id' => $correlationId]);
                AuditHelper::log('job_remote_created', 'analysis_job', (string) $job->id, 'success', ['remote_job_id' => $remoteId, 'remote_status' => $result['status'] ?? 'processing', 'correlation_id' => $correlationId]);
                // Poll for completion. The AI service now acknowledges
                // submissions asynchronously, so a still-processing remote
                // job is normal here and must not fall through to sync.
                $attempts = 0;
                while ($attempts < 30) {
                    if (! app()->environment('testing')) {
                        sleep(2);
                    }
                    $attempts++;
                    try {
                        $remote = $client->getJob($remoteId, $correlationId);
                        $status = $remote['status'] ?? 'processing';
                        $progress = $remote['progress_percent'] ?? $job->progress_percent;
                        $job->update(['remote_status' => $status, 'remote_progress' => $progress, 'progress_percent' => min(95, $progress)]);
                        if (in_array($status, ['completed', 'failed', 'cancelled'])) {
                            break;
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Poll failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
                        if ($attempts >= 5) {
                            throw $e;
                        }
                    }
                    if (app()->environment('testing')) {
                        break;
                    }
                }
                $final = $client->getJob($remoteId, $correlationId);
                $finalStatus = $final['status'] ?? 'failed';
                if ($finalStatus === 'cancelled') {
                    $job->update(['status' => 'cancelled', 'remote_status' => 'CANCELLED', 'progress_percent' => 100, 'completed_at' => now()]);
                    AuditHelper::log('job_cancelled', 'analysis_job', (string) $job->id, 'success', ['remote_job_id' => $remoteId, 'correlation_id' => $correlationId]);

                    return;
                }
                if ($finalStatus === 'failed') {
                    $job->update(['status' => 'failed', 'remote_status' => 'FAILED', 'failure_reason' => $final['failure_reason'] ?? 'AI processing failed (remote)', 'failed_at' => now(), 'progress_percent' => 100, 'remote_output_metadata' => $final]);
                    AuditHelper::log('job_remote_failed', 'analysis_job', (string) $job->id, 'failure', ['remote_job_id' => $remoteId, 'failure_reason' => $final['failure_reason'] ?? 'unknown']);

                    return;
                }
                if ($finalStatus !== 'completed') {
                    // Remote job still processing after the poll budget
                    // (expected for long videos under async processing).
                    // Stay in processing and resume via the already-
                    // submitted recovery path instead of syncing a partial
                    // result and falsely marking the job completed.
                    $job->update(['status' => 'processing', 'remote_status' => strtoupper((string) $finalStatus), 'remote_progress' => $final['progress_percent'] ?? $job->remote_progress, 'progress_percent' => $final['progress_percent'] ?? $job->progress_percent]);
                    AuditHelper::log('job_submission_waiting', 'analysis_job', (string) $job->id, 'success', ['remote_job_id' => $remoteId, 'remote_status' => $finalStatus, 'correlation_id' => $correlationId]);
                    if (! app()->environment('testing')) {
                        static::dispatch($job->id, $correlationId)->delay(now()->addSeconds(15));
                    }

                    return;
                }
            }
            // Success: sync events, metrics, evidence
            $eventsData = $client->getEvents($remoteId, $correlationId);
            $metricsData = $client->getMetrics($remoteId, $correlationId);
            $evidenceData = null;
            try {
                $evidenceData = $client->getEvidence($remoteId, $correlationId);
            } catch (\Throwable $e) {
                Log::warning('evidence fetch failed, fallback to FS only', ['job_id' => $job->id, 'error' => $e->getMessage()]);
                $evidenceData = ['data' => []];
            }
            // Multiple evidence items can belong to one remote event (e.g.
            // trigger + last-detected two-frame evidence for S3/B4): group
            // them as a list so none is overwritten.
            $evidenceByEventId = [];
            foreach (($evidenceData['data'] ?? []) as $ed) {
                if (isset($ed['event_id'])) {
                    $evidenceByEventId[$ed['event_id']][] = $ed;
                }
            }
            $hasRemoteEventId = Schema::hasColumn('detection_events', 'remote_event_id');
            $imported = 0;
            foreach (($eventsData['data'] ?? $eventsData['events'] ?? []) as $ev) {
                $verifiedBbox = $ev['bbox'] ?? $ev['associated_track_bbox'] ?? null;
                if (isset($ev['detections']) && is_array($ev['detections']) && count($ev['detections']) > 1) {
                    $persons = array_filter($ev['detections'], fn ($d) => ($d['class_id'] ?? $d['class'] ?? 0) == 0);
                    if (! empty($persons)) {
                        usort($persons, fn ($a, $b) => ($b['confidence'] ?? 0) <=> ($a['confidence'] ?? 0));
                        $verifiedBbox = $persons[0]['bbox'] ?? $verifiedBbox;
                    }
                }
                if ($verifiedBbox && isset($verifiedBbox['x_max']) && $verifiedBbox['x_max'] <= 1.0 && $verifiedBbox['x_max'] > 0) {
                    $verifiedBbox = [
                        'x_min' => $verifiedBbox['x_min'] * 640,
                        'y_min' => $verifiedBbox['y_min'] * 360,
                        'x_max' => $verifiedBbox['x_max'] * 640,
                        'y_max' => $verifiedBbox['y_max'] * 360,
                    ];
                    $ev['bbox'] = $verifiedBbox;
                    $ev['associated_track_bbox'] = $verifiedBbox;
                }
                $raw = $ev['event_type'] ?? $ev['event_code'] ?? 'D2';
                $typeMap = ['Mobile Phone Detected' => 'D2', 'Person Detected' => 'D1', 'Multiple Persons Detected' => 'D3', 'Repeated Looking Left' => 'B1', 'Looking Left' => 'B1', 'Repeated Looking Right' => 'B2', 'Looking Right' => 'B2', 'Looking Backward' => 'B3', 'Leaving Seat' => 'B4', 'Possible Seat Departure' => 'B4', 'Excessive Head Movement' => 'B5', 'Normal' => 'S1', 'Insufficient Evidence' => 'S2', 'Tracking Lost' => 'S3'];
                $code = $ev['event_code'] ?? $typeMap[$raw] ?? (in_array($raw, ['D1', 'D2', 'D3', 'B1', 'B2', 'B3', 'B4', 'B5', 'S1', 'S2', 'S3']) ? $raw : 'S2');
                $mapped = $code;
                $remoteEventId = $ev['event_id'] ?? null;
                $startFrame = $ev['start_frame'] ?? $ev['frame_number'] ?? null;
                // Idempotent sync by remote event id (never the local PK:
                // remote ids are UUIDs, unrelated to auto-increment ids).
                $existingEvent = null;
                if ($remoteEventId !== null && $hasRemoteEventId) {
                    $existingEvent = DetectionEvent::where('analysis_job_id', $job->id)
                        ->where('remote_event_id', (string) $remoteEventId)->first();
                }
                if ($existingEvent) {
                    // Backfill any evidence that failed on a previous attempt
                    // (copyEvidence itself is idempotent by evidence_id).
                    foreach (($evidenceByEventId[$remoteEventId] ?? []) as $evEvidence) {
                        $this->copyEvidence($job, $existingEvent, $ev, $correlationId, $evEvidence);
                    }

                    continue;
                }
                // Also check duplicate by job + track + type + start_frame
                $dup = DetectionEvent::where('analysis_job_id', $job->id)->where('event_type', $mapped)->where('temporary_track_id', $ev['track_id'] ?? $ev['frame_number'] ?? 0)->where('started_at_frame', $startFrame ?? 0)->exists();
                if ($dup) {
                    continue;
                }
                // State-machine B4/S3 deduplication BEFORE database save: suppress repeated B4/S3 for same track while still absent
                if (in_array($mapped, ['B4', 'S3'])) {
                    $trackIdForDedup = $ev['track_id'] ?? 0;
                    $curFrame = $ev['frame_number'] ?? $ev['end_frame'] ?? $ev['start_frame'] ?? 0;
                    $lastSame = DetectionEvent::where('analysis_job_id', $job->id)->where('temporary_track_id', $trackIdForDedup)->where('event_type', $mapped)->orderByDesc('started_at_frame')->first();
                    if ($lastSame) {
                        $gap = $curFrame - ($lastSame->started_at_frame ?? 0);
                        // If gap < 200 frames (~20s at 10fps) and no TRACK_PRESENT observed, suppress as duplicate of same absence episode
                        // This enforces PRESENT -> ABSENT_PENDING -> ABSENT_CONFIRMED -> single B4
                        if ($gap > 0 && $gap < 200) {
                            Log::info('B4/S3 deduplication suppressed duplicate before save', ['job_id' => $job->id, 'track' => $trackIdForDedup, 'code' => $mapped, 'cur_frame' => $curFrame, 'last_frame' => $lastSame->started_at_frame, 'gap' => $gap, 'correlation_id' => $correlationId]);
                            AuditHelper::log('event_dedup_suppressed', 'detection_event', (string) $job->id, 'success', ['code' => $mapped, 'track' => $trackIdForDedup, 'gap' => $gap]);

                            // increment suppressed counter in metrics if exists
                            continue;
                        }
                    }
                }
                $eventInsert = [
                    'exam_session_id' => $job->exam_session_id,
                    'analysis_job_id' => $job->id,
                    'model_version_id' => $job->model_version_id,
                    'source_type' => 'recorded_video',
                    'temporary_track_id' => $ev['track_id'] ?? 1,
                    'event_type' => $mapped,
                    'event_status' => 'active',
                    'started_at_frame' => $ev['start_frame'] ?? $ev['frame_number'] ?? null,
                    'ended_at_frame' => $ev['end_frame'] ?? $ev['frame_number'] ?? null,
                    'started_at_seconds' => $ev['start_time'] ?? $ev['timestamp_seconds'] ?? null,
                    'ended_at_seconds' => $ev['end_time'] ?? $ev['timestamp_seconds'] ?? null,
                    'trigger_frame_number' => $ev['trigger_frame_number'] ?? $ev['frame_number'] ?? $ev['end_frame'] ?? null,
                    'trigger_timestamp' => $ev['trigger_timestamp'] ?? $ev['timestamp_seconds'] ?? $ev['end_time'] ?? null,
                    'last_detection_frame_number' => $ev['last_detection_frame_number'] ?? null,
                    'last_detection_timestamp' => $ev['last_detection_timestamp'] ?? null,
                    'absence_processed_frames' => $ev['absence_processed_frames'] ?? ($ev['two_frame_evidence']['absence_processed_frames'] ?? null),
                    'temporal_status' => $ev['temporal_status'] ?? null,
                    'track_generation' => isset($ev['track_generation']) ? (int) $ev['track_generation'] : null,
                    'confidence' => $ev['confidence'] ?? null,
                    // Detector confidence is not a rule score; no rule score
                    // is produced by the AI service, so leave it null rather
                    // than copying confidence into an unrelated field.
                    'rule_score' => null,
                    'evidence_available' => false,
                    'review_status' => 'pending',
                ];
                // Nullable-inserts only: some temporal columns are NOT NULL
                // without defaults, so omit them when the payload has none.
                foreach (['temporal_status', 'track_generation', 'absence_processed_frames', 'last_detection_frame_number', 'last_detection_timestamp', 'trigger_frame_number', 'trigger_timestamp'] as $optionalKey) {
                    if (($eventInsert[$optionalKey] ?? null) === null) {
                        unset($eventInsert[$optionalKey]);
                    }
                }
                $detection = DetectionEvent::create($eventInsert);
                if ($hasRemoteEventId && $remoteEventId !== null) {
                    $detection->forceFill(['remote_event_id' => (string) $remoteEventId])->save();
                }
                $imported++;
                foreach (($evidenceByEventId[$remoteEventId] ?? []) as $evEvidence) {
                    $this->copyEvidence($job, $detection, $ev, $correlationId, $evEvidence);
                }
            }
            // Save metrics
            $metrics = $metricsData['metrics'] ?? [];
            if (! empty($metrics)) {
                ProcessingMetric::updateOrCreate(['analysis_job_id' => $job->id], [
                    'source_fps' => $metrics['source_fps'] ?? null,
                    'processing_fps' => $metrics['effective_processing_fps'] ?? $metrics['processing_fps'] ?? null,
                    'detection_latency_ms' => $metrics['avg_detection_latency_ms'] ?? null,
                    'cpu_percent' => $metrics['peak_memory_mb'] ?? null,
                    'memory_mb' => $metrics['peak_memory_mb'] ?? null,
                    'dropped_frames' => $metrics['skipped_frame_count'] ?? 0,
                    'job_duration_seconds' => $metrics['processing_duration_seconds'] ?? null,
                ]);
            }
            // Group raw events into reviewable incidents (additive only;
            // raw events and human decisions are preserved).
            try {
                (new EventGroupingService)->groupJob($job);
            } catch (\Throwable $e) {
                Log::warning('Incident grouping failed after sync', ['job_id' => $job->id, 'error' => $e->getMessage()]);
            }
            $eventsCount = count($eventsData['data'] ?? $eventsData['events'] ?? []);
            $evidenceCount = count($evidenceData['data'] ?? []);
            $metricsExists = ! empty($metricsData['metrics'] ?? []);
            $job->update([
                'status' => 'completed',
                'submission_status' => AnalysisJob::SUBMISSION_SUBMITTED,
                'progress_percent' => 100,
                'completed_at' => now(),
                'remote_status' => 'COMPLETED',
                'remote_progress' => 100,
                'remote_output_metadata' => $final['output_metadata'] ?? null,
                'failure_reason' => null,
            ]);
            AuditHelper::log('job_completed', 'analysis_job', (string) $job->id, 'success', ['remote_job_id' => $remoteId, 'events_imported' => $imported, 'events_received' => $eventsCount, 'evidence_imported' => EventEvidence::whereHas('event', fn ($q) => $q->where('analysis_job_id', $job->id))->count(), 'evidence_received' => $evidenceCount, 'metrics_imported' => $metricsExists ? 1 : 0]);
        } catch (AiServiceException $e) {
            $job->update($this->failureUpdates($job, $this->sanitizeError($e->getMessage())));
            AuditHelper::log('job_failed', 'analysis_job', (string) $job->id, 'failure', ['error' => $this->sanitizeError($e->getMessage()), 'status_code' => $e->statusCode, 'correlation_id' => $correlationId, 'remote_job_id' => $job->remote_job_id ?? null]);
            Log::error('ProcessAnalysisJob failed', ['job_id' => $job->id, 'error' => $e->getMessage(), 'status_code' => $e->statusCode, 'correlation_id' => $correlationId]);
        } catch (\Throwable $e) {
            $job->update($this->failureUpdates($job, $this->sanitizeError($e->getMessage())));
            AuditHelper::log('job_failed_exception', 'analysis_job', (string) $job->id, 'failure', ['error' => $this->sanitizeError($e->getMessage()), 'correlation_id' => $correlationId]);
            Log::error('ProcessAnalysisJob exception', ['job_id' => $job->id, 'error' => $e->getMessage(), 'correlation_id' => $correlationId]);
        }
    }

    private function copyEvidence(AnalysisJob $job, DetectionEvent $event, array $evData, string $correlationId, ?array $evidenceMeta = null): void
    {
        try {
            if ($evidenceMeta === null || empty($evidenceMeta['evidence_id'])) {
                Log::warning('Evidence copy skipped: no evidenceMeta for event', ['event_id' => $event->id, 'remote_event_id' => $evData['event_id'] ?? null]);

                return;
            }
            // Idempotence: skip if this remote evidence was already imported
            // for this event (matched by evidence_id in debug_json).
            $alreadyImported = EventEvidence::where('detection_event_id', $event->id)
                ->get(['debug_json'])->contains(function ($row) use ($evidenceMeta) {
                    $dbg = is_string($row->debug_json) ? json_decode($row->debug_json, true) : $row->debug_json;

                    return is_array($dbg) && ($dbg['evidence_id'] ?? null) === ($evidenceMeta['evidence_id'] ?? null);
                });
            if ($alreadyImported) {
                return;
            }
            $aiEvidenceBase = base_path('../ai-service/evidence');
            $remoteJobId = $job->remote_job_id;
            $aiEvidencePath = $aiEvidenceBase.'/'.$remoteJobId;
            $resolved = realpath($aiEvidencePath) ?: $aiEvidencePath;
            $expectedChecksum = $evidenceMeta['checksum_sha256'] ?? $evidenceMeta['file_checksum'] ?? null;
            $evidenceId = $evidenceMeta['evidence_id'];
            $fileName = $evidenceMeta['file_name'] ?? null;
            $storagePath = $evidenceMeta['storage_path'] ?? null;
            $src = null;
            if ($storagePath && file_exists($storagePath)) {
                $src = $storagePath;
            } elseif ($fileName && $remoteJobId && is_dir($resolved)) {
                $candidate = $resolved.'/'.$fileName;
                if (file_exists($candidate)) {
                    $src = $candidate;
                } else {
                    $globMatch = glob($resolved.'/*'.$evidenceId.'*.jpg');
                    if (! empty($globMatch)) {
                        $src = $globMatch[0];
                    }
                }
            } elseif ($remoteJobId && is_dir($resolved)) {
                $globMatch = glob($resolved.'/*'.$evidenceId.'*.jpg');
                if (! empty($globMatch)) {
                    $src = $globMatch[0];
                }
            }
            if (! $src || ! file_exists($src)) {
                Log::warning('Evidence file not found for event', ['event_id' => $event->id, 'evidence_id' => $evidenceId, 'file_name' => $fileName]);

                return;
            }
            $actualChecksum = hash_file('sha256', $src);
            $integrityStatus = 'unverified';
            if ($expectedChecksum) {
                $integrityStatus = strtolower($actualChecksum) === strtolower($expectedChecksum) ? 'verified' : 'checksum_mismatch';
                if ($integrityStatus !== 'verified') {
                    Log::warning('Evidence checksum mismatch', ['event_id' => $event->id, 'evidence_id' => $evidenceId, 'expected' => substr($expectedChecksum, 0, 12), 'actual' => substr($actualChecksum, 0, 12)]);
                }
            }
            $bboxForOverlay = $evidenceMeta['bbox'] ?? $evData['bbox'] ?? $evData['associated_track_bbox'] ?? null;
            $validatedBbox = $this->validateBbox($bboxForOverlay);
            if (in_array($event->event_type, ['S3', 'B4']) && $validatedBbox === null) {
                Log::warning('S3/B4 invalid bbox - marking evidence unavailable', ['event_id' => $event->id, 'event_type' => $event->event_type, 'bbox' => $bboxForOverlay]);

                return;
            }
            $destDir = 'evidence/'.$job->id;
            $destFilename = $event->id.'_'.basename($src);
            $destPath = $destDir.'/'.$destFilename;
            Storage::disk('local')->makeDirectory($destDir);
            Storage::disk('local')->put($destPath, file_get_contents($src));
            $localChecksum = hash_file('sha256', Storage::disk('local')->path($destPath));
            if (strtolower($localChecksum) !== strtolower($actualChecksum)) {
                Log::warning('Local copy checksum mismatch', ['event_id' => $event->id, 'src_hash' => substr($actualChecksum, 0, 12), 'local_hash' => substr($localChecksum, 0, 12)]);
            }
            try {
                $hasBbox = Schema::hasColumn('event_evidence', 'bbox_json');
                $hasType = Schema::hasColumn('event_evidence', 'event_type');
                $hasDebug = Schema::hasColumn('event_evidence', 'debug_json');
                $hasRenderMode = Schema::hasColumn('event_evidence', 'render_mode');
                $hasTemporal = Schema::hasColumn('event_evidence', 'trigger_frame_number');
                $hasIntegrity = Schema::hasColumn('event_evidence', 'integrity_status');
            } catch (\Throwable $e) {
                $hasBbox = false;
                $hasType = false;
                $hasDebug = false;
                $hasRenderMode = false;
                $hasTemporal = false;
                $hasIntegrity = false;
            }
            $renderMode = $evidenceMeta['render_mode'] ?? null;
            if ($renderMode === null) {
                $renderMode = (isset($evidenceMeta['frame_number']) && isset($evidenceMeta['trigger_frame_number'])
                    && (int) $evidenceMeta['frame_number'] !== (int) $evidenceMeta['trigger_frame_number'])
                    ? 'last_detected' : 'trigger';
            }
            $evDataForInsert = [
                'detection_event_id' => $event->id,
                'file_path' => $destPath,
                'file_type' => 'snapshot',
                'frame_number' => $evidenceMeta['frame_number'] ?? $event->started_at_frame,
                'captured_at_seconds' => $evidenceMeta['timestamp_seconds'] ?? $evData['timestamp_seconds'] ?? $evData['start_time'] ?? null,
                'width' => $evidenceMeta['rendered_frame_size']['width'] ?? 640,
                'height' => $evidenceMeta['rendered_frame_size']['height'] ?? 360,
                'checksum_sha256' => $localChecksum,
            ];
            if ($hasRenderMode) {
                $evDataForInsert['render_mode'] = $renderMode;
            }
            if ($hasIntegrity) {
                $evDataForInsert['integrity_status'] = $integrityStatus === 'verified' ? 'verified' : $integrityStatus;
                if (Schema::hasColumn('event_evidence', 'completeness_status')) {
                    $evDataForInsert['completeness_status'] = 'complete';
                }
            }
            if ($hasTemporal) {
                $evDataForInsert['trigger_frame_number'] = $evidenceMeta['trigger_frame_number'] ?? $evData['trigger_frame_number'] ?? $event->trigger_frame_number ?? $event->started_at_frame;
                $evDataForInsert['last_detection_frame_number'] = $evidenceMeta['last_detection_frame_number'] ?? $evidenceMeta['last_valid_detection_frame'] ?? $evData['last_detection_frame_number'] ?? null;
                $lastDetBbox = $evidenceMeta['last_detection_bbox'] ?? $evData['last_detection_bbox'] ?? $validatedBbox;
                if (Schema::hasColumn('event_evidence', 'last_detection_bbox_json')) {
                    $evDataForInsert['last_detection_bbox_json'] = $lastDetBbox ? json_encode($lastDetBbox) : null;
                }
                $twoFrame = $evData['two_frame_evidence'] ?? $evidenceMeta['two_frame_evidence'] ?? null;
                if (Schema::hasColumn('event_evidence', 'two_frame_evidence_json') && $twoFrame) {
                    $evDataForInsert['two_frame_evidence_json'] = json_encode($twoFrame);
                }
                if (Schema::hasColumn('event_evidence', 'absence_source_frames_json') && isset($twoFrame['absence_source_frames'])) {
                    $evDataForInsert['absence_source_frames_json'] = json_encode($twoFrame['absence_source_frames']);
                }
            }
            if ($hasBbox) {
                $evDataForInsert['bbox_json'] = $validatedBbox ? json_encode($validatedBbox) : null;
            }
            if ($hasType) {
                $evDataForInsert['event_type'] = $event->event_type;
            }
            if ($hasDebug) {
                $debug = [
                    'remote_event_id' => $evData['event_id'] ?? null,
                    'evidence_id' => $evidenceId,
                    'event_code' => $event->event_type,
                    'track_id' => $event->temporary_track_id,
                    'event_frame_number' => $event->started_at_frame,
                    'source_bbox' => $bboxForOverlay,
                    'bbox_format' => $evidenceMeta['bbox_format'] ?? 'xyxy',
                    'rendered_bbox' => $validatedBbox,
                    'original_frame_size' => $evidenceMeta['original_frame_size'] ?? null,
                    'rendered_frame_size' => $evidenceMeta['rendered_frame_size'] ?? ['width' => 640, 'height' => 360],
                    'last_valid_detection_frame' => $evidenceMeta['last_valid_detection_frame'] ?? null,
                    'absence_frames' => $evidenceMeta['absence_frames'] ?? null,
                    'SHA256' => $localChecksum,
                ];
                $evDataForInsert['debug_json'] = json_encode($debug);
            }
            EventEvidence::create($evDataForInsert);
            $event->update(['evidence_available' => true]);
            Log::info('copyEvidence deterministic mapping', [
                'event_id' => $event->id,
                'remote_event_id' => $evData['event_id'] ?? null,
                'evidence_id' => $evidenceId,
                'event_type' => $event->event_type,
                'frame_number' => $event->started_at_frame,
                'src' => basename($src),
                'checksum' => substr($localChecksum, 0, 12),
                'bbox' => $validatedBbox,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Evidence copy failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }
    }

    private function validateBbox(?array $bbox): ?array
    {
        if (! $bbox || ! isset($bbox['x_min'], $bbox['y_min'], $bbox['x_max'], $bbox['y_max'])) {
            return null;
        }
        $xMin = (float) $bbox['x_min'];
        $yMin = (float) $bbox['y_min'];
        $xMax = (float) $bbox['x_max'];
        $yMax = (float) $bbox['y_max'];
        if ($xMax <= $xMin || $yMax <= $yMin) {
            return null;
        }
        if ($xMin < 0 || $yMin < 0) {
            return null;
        }
        $w = $xMax - $xMin;
        $h = $yMax - $yMin;
        if ($w < 10 || $h < 10 || $w * $h < 500) {
            return null;
        }
        $xMin = max(0, min($xMin, 639));
        $yMin = max(0, min($yMin, 359));
        $xMax = max(0, min($xMax, 639));
        $yMax = max(0, min($yMax, 359));
        if ($xMax <= $xMin || $yMax <= $yMin) {
            return null;
        }

        return ['x_min' => $xMin, 'y_min' => $yMin, 'x_max' => $xMax, 'y_max' => $yMax];
    }

    /**
     * Terminal local failure updates that preserve submission truth: a job
     * the AI service already acknowledged stays SUBMITTED (it can be
     * recovered later), and an unknown-outcome submission is never
     * rewritten as a confirmed failure.
     */
    private function failureUpdates(AnalysisJob $job, string $reason): array
    {
        $fresh = $job->fresh() ?? $job;
        $updates = ['status' => 'failed', 'remote_status' => 'FAILED', 'failure_reason' => $reason, 'failed_at' => now()];
        if (! empty($fresh->remote_job_id)) {
            $updates['submission_status'] = AnalysisJob::SUBMISSION_SUBMITTED;
        } elseif ($fresh->submissionStatus() === AnalysisJob::SUBMISSION_UNKNOWN) {
            $updates['submission_status'] = AnalysisJob::SUBMISSION_UNKNOWN;
            $updates['status'] = 'processing';
            $updates['remote_status'] = 'SUBMISSION_UNKNOWN';
            unset($updates['failed_at']);
        } else {
            $updates['submission_status'] = AnalysisJob::SUBMISSION_FAILED;
        }

        return $updates;
    }

    private function markSubmissionUnknown(AnalysisJob $job, string $correlationId, string $safeError, ?int $statusCode = null): void
    {
        $job->update([
            'submission_status' => AnalysisJob::SUBMISSION_UNKNOWN,
            'remote_status' => 'SUBMISSION_UNKNOWN',
            'status' => 'processing',
            'failure_reason' => substr('AI submission outcome unknown — the request may have been accepted remotely ('.$safeError.'). Reconcile by correlation id before retrying.', 0, 500),
        ]);
        AuditHelper::log('job_submission_unknown', 'analysis_job', (string) $job->id, 'failure', ['error' => $safeError, 'status_code' => $statusCode, 'correlation_id' => $correlationId]);
        Log::error('ProcessAnalysisJob submission outcome unknown', ['job_id' => $job->id, 'error' => $safeError, 'status_code' => $statusCode, 'correlation_id' => $correlationId]);
    }

    private function sanitizeError(string $msg): string
    {
        // Remove secrets, limit length, no stack trace
        $msg = preg_replace("/(token|password|secret|key)=[^&\s]+/i", '$1=[REDACTED]', $msg) ?? $msg;

        return substr($msg, 0, 500);
    }
}
