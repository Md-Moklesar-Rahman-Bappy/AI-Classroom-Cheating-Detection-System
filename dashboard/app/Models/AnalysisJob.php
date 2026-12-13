<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class AnalysisJob extends Model
{
    use SoftDeletes;

    protected $fillable = ['exam_session_id', 'source_type', 'video_asset_id', 'camera_source_id', 'model_version_id', 'status', 'remote_job_id', 'remote_status', 'remote_progress', 'remote_output_metadata', 'correlation_id', 'config', 'progress_percent', 'started_at', 'completed_at', 'failed_at', 'failure_reason', 'created_by', 'submission_status', 'submission_attempts', 'last_submission_attempt_at', 'last_sync_attempt_at'];

    protected $casts = ['config' => 'array', 'remote_output_metadata' => 'array', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'failed_at' => 'datetime', 'last_submission_attempt_at' => 'datetime', 'last_sync_attempt_at' => 'datetime'];

    /**
     * A recorded-job submission POST may legitimately be in flight for up to
     * the upload timeout (300s in AiServiceClient::createRecordedJob) because
     * FastAPI processes synchronously inside the request. Only treat a
     * SUBMITTING row as abandoned/reconcilable after this grace period.
     */
    public const SUBMISSION_STALE_SECONDS = 360;

    public const SUBMISSION_PENDING = 'PENDING';

    public const SUBMISSION_QUEUED = 'QUEUED';

    public const SUBMISSION_SUBMITTING = 'SUBMITTING';

    public const SUBMISSION_SUBMITTED = 'SUBMITTED';

    public const SUBMISSION_FAILED = 'FAILED';

    public const SUBMISSION_UNKNOWN = 'SUBMISSION_UNKNOWN';

    /**
     * Effective submission state. Rows created before submission tracking
     * have submission_status = NULL; derive their state from the legacy
     * status/remote_status pair so they stay operable:
     * - a remote id proves submission was acknowledged (SUBMITTED);
     * - failed/FAILED with no remote id is a confirmed non-submission (FAILED);
     * - processing with a pre-ack remote marker (PROCESSING/SUBMITTED/
     *   SYNC_ERROR) and no remote id came from the old code path that set
     *   those values before the HTTP call, so the outcome is UNKNOWN and
     *   must be reconciled, never blindly resubmitted.
     */
    public function submissionStatus(): string
    {
        if (! empty($this->submission_status)) {
            return strtoupper((string) $this->submission_status);
        }
        if (! empty($this->remote_job_id)) {
            return self::SUBMISSION_SUBMITTED;
        }
        if ($this->status === 'failed' && strtoupper((string) $this->remote_status) === 'FAILED') {
            return self::SUBMISSION_FAILED;
        }
        if (strtoupper((string) $this->remote_status) === self::SUBMISSION_UNKNOWN
            || ($this->status === 'processing' && in_array(strtoupper((string) $this->remote_status), ['PROCESSING', 'SUBMITTED', 'SYNC_ERROR'], true))) {
            return self::SUBMISSION_UNKNOWN;
        }
        if ($this->status === 'queued') {
            return self::SUBMISSION_QUEUED;
        }

        return self::SUBMISSION_PENDING;
    }

    /** True when a submission attempt is past the in-flight grace period. */
    public function isSubmissionStale(): bool
    {
        return $this->submissionStatus() === self::SUBMISSION_SUBMITTING
            && $this->last_submission_attempt_at !== null
            && $this->last_submission_attempt_at->lt(now()->subSeconds(self::SUBMISSION_STALE_SECONDS));
    }

    /** Safe in-place retry: confirmed the AI service never accepted a job. */
    public function canRetrySubmission(): bool
    {
        return empty($this->remote_job_id)
            && $this->submissionStatus() === self::SUBMISSION_FAILED;
    }

    /** Safe to look the job up remotely by correlation id right now. */
    public function canReconcileSubmission(): bool
    {
        if (! empty($this->remote_job_id) || empty($this->correlation_id)) {
            return false;
        }
        $state = $this->submissionStatus();

        return $state === self::SUBMISSION_UNKNOWN || $this->isSubmissionStale();
    }

    public function session()
    {
        return $this->belongsTo(ExamSession::class, 'exam_session_id');
    }

    public function modelVersion()
    {
        return $this->belongsTo(ModelVersion::class, 'model_version_id');
    }

    public function videoAsset()
    {
        return $this->belongsTo(VideoAsset::class, 'video_asset_id');
    }

    public function events()
    {
        return $this->hasMany(DetectionEvent::class, 'analysis_job_id');
    }

    public function metrics()
    {
        return $this->hasOne(ProcessingMetric::class, 'analysis_job_id');
    }

    public function cameraSource()
    {
        return $this->belongsTo(CameraSource::class, 'camera_source_id');
    }

    public function isLiveStream(): bool
    {
        return $this->source_type === 'live_stream';
    }

    /** Display label for a live job. Live streams are indefinite: no percent progress. */
    public function monitoringStatusLabel(): string
    {
        if ($this->status === 'failed' || $this->remote_status === 'failed') {
            return 'Failed';
        }
        if (in_array($this->status, ['cancelled', 'completed'], true) || in_array($this->remote_status, ['stopped', 'cancelled'], true)) {
            return 'Stopped';
        }
        if (in_array($this->status, ['processing', 'queued', 'pending'], true) || $this->remote_status === 'monitoring') {
            return 'Monitoring';
        }

        return ucfirst((string) ($this->remote_status ?: $this->status));
    }

    public function liveCameraSourceLabel(): string
    {
        if ($this->relationLoaded('cameraSource') && $this->cameraSource) {
            return trim($this->cameraSource->name.' ('.$this->cameraSource->source_type.')');
        }
        $config = is_array($this->config) ? $this->config : [];
        $sourceType = $config['source_type'] ?? $this->camera_source_id ?? null;
        $identifier = $config['identifier'] ?? null;
        if ($identifier === null || $identifier === '') {
            return 'Not recorded';
        }
        if (in_array($sourceType, ['rtsp', 'http'], true) && is_string($identifier)) {
            $parts = parse_url($identifier);
            if ($parts && ! empty($parts['host'])) {
                return ($parts['scheme'] ?? $sourceType).'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').' [credentials redacted]';
            }

            return 'Stream source [redacted]';
        }
        if (($sourceType ?? null) === 'webcam' || ctype_digit((string) $identifier)) {
            return 'Webcam #'.trim((string) $identifier);
        }

        return (string) $identifier;
    }

    /**
     * Source-aware live metrics for reports. Values come only from a real
     * synced snapshot (remote_output_metadata) or ProcessingMetric rows;
     * frames_processed=0 yields null fps/latency rather than invented data.
     */
    public function liveReportData(): array
    {
        $meta = is_array($this->remote_output_metadata) ? $this->remote_output_metadata : [];
        $metrics = $this->relationLoaded('metrics') ? $this->metrics : $this->metrics()->first();
        $framesCaptured = isset($meta['frames_captured']) ? (int) $meta['frames_captured'] : null;
        $framesProcessed = isset($meta['frames_processed']) ? (int) $meta['frames_processed'] : null;
        $safeError = $meta['safe_error_code'] ?? null;

        $unavailableReason = null;
        if ($framesCaptured === null && $framesProcessed === null) {
            $unavailableReason = 'Live metrics have not been synced from the AI service yet. Open the live session or use Sync after stopping monitoring.';
            if ($this->failure_reason) {
                $unavailableReason .= ' Recorded reason: '.$this->failure_reason;
            }
        } elseif (($framesCaptured ?? 0) === 0) {
            $unavailableReason = 'No frames were captured during this live session.';
            if ($safeError) {
                $unavailableReason .= ' Safe error code: '.$safeError.'.';
            }
        } elseif (($framesProcessed ?? 0) === 0) {
            $unavailableReason = 'Frames were captured but none completed AI processing.';
            if ($safeError) {
                $unavailableReason .= ' Safe error code: '.$safeError.'.';
            }
        }

        $startedAt = $this->started_at;
        $stoppedAt = null;
        if (! empty($meta['stopped_at'])) {
            $stoppedAt = Carbon::parse($meta['stopped_at']);
        } elseif (in_array($this->status, ['cancelled', 'completed'], true)) {
            $stoppedAt = $this->completed_at;
        }
        $durationSeconds = $meta['duration_seconds'] ?? null;
        if ($durationSeconds === null && $startedAt && $stoppedAt) {
            $durationSeconds = round($startedAt->diffInSeconds($stoppedAt), 3);
        }

        return [
            'monitoring_status' => $this->monitoringStatusLabel(),
            'camera_source' => $this->liveCameraSourceLabel(),
            'started_at' => $startedAt,
            'stopped_at' => $stoppedAt,
            'duration_seconds' => $durationSeconds !== null ? (float) $durationSeconds : null,
            'frames_captured' => $framesCaptured,
            'frames_processed' => $framesProcessed,
            'processing_fps' => $meta['processing_fps'] ?? $metrics?->processing_fps,
            'preview_fps' => $meta['preview_fps'] ?? null,
            'preview_frames_emitted' => $meta['preview_frames_emitted'] ?? null,
            'preview_frames_generated' => $meta['preview_frames_generated'] ?? null,
            'preview_delivery_status' => $meta['preview_delivery_status'] ?? null,
            'last_preview_emit_age_seconds' => $meta['last_preview_emit_age_seconds'] ?? null,
            'person_detections' => $meta['person_detections'] ?? null,
            'phone_detections' => $meta['phone_detections'] ?? null,
            'frames_with_person' => $meta['frames_with_person'] ?? null,
            'frames_with_phone' => $meta['frames_with_phone'] ?? null,
            'tracks_seen' => $meta['tracks_seen'] ?? null,
            'orientation_method' => $meta['orientation_method'] ?? null,
            'latency_ms' => $meta['latency_ms'] ?? $metrics?->detection_latency_ms,
            'alert_latency_ms' => $meta['alert_latency_ms'] ?? $metrics?->end_to_end_alert_latency_ms,
            'last_frame_timestamp' => $meta['last_frame_timestamp'] ?? null,
            'last_frame_age_seconds' => $meta['last_frame_age_seconds'] ?? null,
            'dropped_frames' => $meta['dropped_frames'] ?? $metrics?->dropped_frames,
            'reconnect_count' => $meta['reconnect_count'] ?? $metrics?->reconnect_count,
            'inference_status' => $meta['inference_status'] ?? null,
            'safe_error_code' => $safeError,
            'unavailable_reason' => $unavailableReason,
            'synced_at' => $meta['synced_at'] ?? null,
        ];
    }
}
