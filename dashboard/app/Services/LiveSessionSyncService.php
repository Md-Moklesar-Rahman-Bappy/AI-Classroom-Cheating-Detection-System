<?php

namespace App\Services;

use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\EventEvidence;
use App\Models\ProcessingMetric;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class LiveSessionSyncService
{
    private const TYPE_MAP = [
        'Mobile Phone Detected' => 'D2',
        'Person Detected' => 'D1',
        'Multiple Persons Detected' => 'D3',
        'Repeated Looking Left' => 'B1',
        'Looking Left' => 'B1',
        'Repeated Looking Right' => 'B2',
        'Looking Right' => 'B2',
        'Looking Backward' => 'B3',
        'Leaving Seat' => 'B4',
        'Possible Seat Departure' => 'B4',
        'Excessive Head Movement' => 'B5',
        'Normal' => 'S1',
        'Insufficient Evidence' => 'S2',
        'Tracking Lost' => 'S3',
    ];

    private const VALID_CODES = ['D1', 'D2', 'D3', 'B1', 'B2', 'B3', 'B4', 'B5', 'S1', 'S2', 'S3'];

    /**
     * Sync a live_stream job from the AI live health/events endpoints.
     * Only real values returned by the AI service are stored; nothing is
     * invented when the remote session reports no frames/metrics.
     *
     * @return array{synced: bool, events_imported: int, metadata: array|null}
     */
    public function syncLiveJob(AnalysisJob $job, ?AiServiceClient $client = null): array
    {
        if (! $job->isLiveStream() || ! $job->remote_job_id) {
            return ['synced' => false, 'events_imported' => 0, 'metadata' => null];
        }
        $client = $client ?: app(AiServiceClient::class);
        $health = $client->getLiveHealth($job->remote_job_id, $job->correlation_id);
        $diagnostics = is_array($health['diagnostics'] ?? null) ? $health['diagnostics'] : [];
        $metrics = is_array($health['metrics'] ?? null) ? $health['metrics'] : [];

        $framesCaptured = (int) ($diagnostics['frames_captured'] ?? $metrics['frames_captured'] ?? 0);
        $framesProcessed = (int) ($diagnostics['frames_processed'] ?? $metrics['frames_processed'] ?? 0);
        $processingFps = (float) ($diagnostics['processing_fps'] ?? $metrics['processing_fps'] ?? $metrics['fps'] ?? 0);
        $previewFps = (float) ($diagnostics['preview_fps'] ?? $metrics['preview_fps'] ?? 0);
        $latencyMs = (float) ($metrics['latency_ms'] ?? 0);
        $alertLatencyMs = (float) ($metrics['alert_latency_ms'] ?? 0);

        $startedAt = $job->started_at;
        $stoppedAt = null;
        if (! empty($diagnostics['stopped_at'])) {
            $stoppedAt = now()->createFromTimestamp((float) $diagnostics['stopped_at']);
        } elseif (in_array($job->status, ['cancelled', 'completed', 'failed'], true) && $job->completed_at) {
            $stoppedAt = $job->completed_at;
        } elseif (! empty($diagnostics['started_at']) && ($health['state'] ?? null) === 'stopped') {
            $stoppedAt = now();
        }
        $durationSeconds = ($startedAt && $stoppedAt && $stoppedAt->gt($startedAt))
            ? round($startedAt->diffInSeconds($stoppedAt), 3)
            : null;
        if ($durationSeconds === null && ! empty($diagnostics['started_at']) && $stoppedAt) {
            $durationSeconds = round($stoppedAt->timestamp - (float) $diagnostics['started_at'], 3);
        }

        $eventsImported = 0;
        try {
            $eventsPayload = $client->getLiveEvents($job->remote_job_id, $job->correlation_id);
            $eventsImported = $this->importEvents($job, is_array($eventsPayload['events'] ?? null) ? $eventsPayload['events'] : [], $client);
            $remoteEventsTotal = (int) ($eventsPayload['total'] ?? $eventsImported);
        } catch (\Throwable $e) {
            Log::warning('Live event sync failed', ['job_id' => $job->id, 'error' => $e->getMessage()]);
            $remoteEventsTotal = null;
        }

        $metadata = [
            'source' => 'live_stream',
            'live_session_id' => $job->remote_job_id,
            'state' => $health['state'] ?? null,
            'health' => $health['health'] ?? null,
            'display_status' => $diagnostics['display_status'] ?? null,
            'camera_opened' => (bool) ($diagnostics['camera_opened'] ?? false),
            'capture_running' => (bool) ($diagnostics['capture_running'] ?? $diagnostics['capture_loop_running'] ?? false),
            'camera_backend' => $diagnostics['camera_backend'] ?? null,
            'camera_index' => $diagnostics['camera_index'] ?? null,
            'frames_captured' => $framesCaptured,
            'frames_processed' => $framesProcessed,
            'processing_fps' => $framesProcessed > 0 ? $processingFps : null,
            'preview_fps' => $previewFps > 0 ? $previewFps : null,
            'preview_frames_emitted' => (int) ($diagnostics['preview_frames_emitted'] ?? 0),
            'preview_frames_generated' => isset($diagnostics['preview_frames_generated']) ? (int) $diagnostics['preview_frames_generated'] : null,
            'preview_frame_sequence' => isset($diagnostics['preview_frame_sequence']) ? (int) $diagnostics['preview_frame_sequence'] : null,
            'preview_delivery_status' => $diagnostics['preview_delivery_status'] ?? null,
            'preview_profile' => $diagnostics['preview_profile'] ?? $metrics['preview_profile'] ?? null,
            'preview_width' => isset($diagnostics['preview_width']) ? (int) $diagnostics['preview_width'] : (isset($metrics['preview_width']) ? (int) $metrics['preview_width'] : null),
            'preview_height' => isset($diagnostics['preview_height']) ? (int) $diagnostics['preview_height'] : (isset($metrics['preview_height']) ? (int) $metrics['preview_height'] : null),
            'actual_preview_width' => isset($diagnostics['actual_preview_width']) ? (int) $diagnostics['actual_preview_width'] : null,
            'actual_preview_height' => isset($diagnostics['actual_preview_height']) ? (int) $diagnostics['actual_preview_height'] : null,
            'preview_jpeg_quality' => isset($diagnostics['preview_jpeg_quality']) ? (int) $diagnostics['preview_jpeg_quality'] : null,
            'preview_encode_latency_avg_ms' => isset($diagnostics['preview_encode_latency_avg_ms']) ? (float) $diagnostics['preview_encode_latency_avg_ms'] : null,
            'capture_width' => isset($diagnostics['capture_width']) ? (int) $diagnostics['capture_width'] : null,
            'capture_height' => isset($diagnostics['capture_height']) ? (int) $diagnostics['capture_height'] : null,
            'last_preview_emit_age_seconds' => $diagnostics['last_preview_emit_age_seconds'] ?? null,
            'last_preview_frame_timestamp' => $diagnostics['last_preview_frame_timestamp'] ?? null,
            'preview_frame_age_seconds' => $diagnostics['preview_frame_age_seconds'] ?? null,
            'active_preview_clients' => isset($diagnostics['active_preview_clients']) ? (int) $diagnostics['active_preview_clients'] : null,
            'preview_disconnect_count' => isset($diagnostics['preview_disconnect_count']) ? (int) $diagnostics['preview_disconnect_count'] : null,
            'person_detections' => isset($diagnostics['person_detections']) ? (int) $diagnostics['person_detections'] : ($metrics['person_detections'] ?? null),
            'phone_detections' => isset($diagnostics['phone_detections']) ? (int) $diagnostics['phone_detections'] : ($metrics['phone_detections'] ?? null),
            'frames_with_person' => isset($diagnostics['frames_with_person']) ? (int) $diagnostics['frames_with_person'] : ($metrics['frames_with_person'] ?? null),
            'frames_with_phone' => isset($diagnostics['frames_with_phone']) ? (int) $diagnostics['frames_with_phone'] : ($metrics['frames_with_phone'] ?? null),
            'last_detection_at' => $diagnostics['last_detection_at'] ?? null,
            'tracks_seen' => isset($diagnostics['tracks_seen']) ? (int) $diagnostics['tracks_seen'] : null,
            'orientation_method' => $diagnostics['orientation_method'] ?? null,
            'latency_ms' => $framesProcessed > 0 && $latencyMs > 0 ? $latencyMs : null,
            'alert_latency_ms' => $alertLatencyMs > 0 ? $alertLatencyMs : null,
            'dropped_frames' => (int) ($metrics['dropped_frames'] ?? 0),
            'reconnect_count' => (int) ($metrics['reconnect_count'] ?? 0),
            'last_frame_timestamp' => $diagnostics['last_frame_timestamp'] ?? ($health['last_frame_time'] ?? null),
            'last_frame_age_seconds' => $diagnostics['last_frame_age_seconds'] ?? null,
            'inference_status' => $diagnostics['inference_status'] ?? null,
            'safe_error_code' => $diagnostics['safe_error_code'] ?? $diagnostics['last_safe_error_code'] ?? $health['last_safe_error_code'] ?? null,
            'started_at' => $startedAt?->toIso8601String(),
            'stopped_at' => $stoppedAt?->toIso8601String(),
            'duration_seconds' => $durationSeconds,
            'events_total_remote' => $remoteEventsTotal,
            'events_imported' => $eventsImported,
            'synced_at' => now()->toIso8601String(),
        ];

        ProcessingMetric::updateOrCreate(
            ['analysis_job_id' => $job->id],
            [
                'source_fps' => null,
                'processing_fps' => $metadata['processing_fps'],
                'detection_latency_ms' => $metadata['latency_ms'],
                'end_to_end_alert_latency_ms' => $metadata['alert_latency_ms'],
                'dropped_frames' => $metadata['dropped_frames'],
                'reconnect_count' => $metadata['reconnect_count'],
                'job_duration_seconds' => $durationSeconds,
            ]
        );

        $update = [
            'remote_output_metadata' => $metadata,
            'remote_status' => $health['state'] ?? $job->remote_status,
        ];
        if (($health['state'] ?? null) === 'monitoring' || ($health['state'] ?? null) === 'connected') {
            $update['remote_status'] = 'monitoring';
        }
        $job->update($update);
        $job->setRelation('metrics', $job->metrics()->first());
        $job->remote_output_metadata = $metadata;

        return ['synced' => true, 'events_imported' => $eventsImported, 'metadata' => $metadata];
    }

    private function importEvents(AnalysisJob $job, array $events, AiServiceClient $client): int
    {
        $hasRemoteEventId = Schema::hasColumn('detection_events', 'remote_event_id');
        $imported = 0;
        foreach ($events as $ev) {
            if (! is_array($ev)) {
                continue;
            }
            $codeValue = $ev['event_code'] ?? null;
            if (is_string($codeValue) && in_array($codeValue, self::VALID_CODES, true)) {
                $code = $codeValue;
            } else {
                $raw = (string) ($ev['event_type'] ?? 'S2');
                $code = self::TYPE_MAP[$raw] ?? (in_array($raw, self::VALID_CODES, true) ? $raw : 'S2');
            }
            $remoteEventId = $ev['event_id'] ?? null;
            $existing = null;
            if ($remoteEventId !== null && $hasRemoteEventId) {
                $existing = DetectionEvent::where('analysis_job_id', $job->id)
                    ->where('remote_event_id', (string) $remoteEventId)->first();
            }
            if (! $existing) {
                $existing = DetectionEvent::where('analysis_job_id', $job->id)
                    ->where('event_type', $code)
                    ->where('temporary_track_id', (int) ($ev['track_id'] ?? 0))
                    ->where('started_at_frame', $ev['start_frame'] ?? null)
                    ->first();
            }
            if ($existing) {
                $this->importEvidence($job, $existing, $ev, $client);

                continue;
            }
            $event = DetectionEvent::create([
                'exam_session_id' => $job->exam_session_id,
                'analysis_job_id' => $job->id,
                'model_version_id' => $job->model_version_id,
                'source_type' => 'live_stream',
                'temporary_track_id' => (int) ($ev['track_id'] ?? 0),
                'event_type' => $code,
                'event_status' => 'ended',
                'started_at_frame' => $ev['start_frame'] ?? null,
                'ended_at_frame' => $ev['end_frame'] ?? null,
                'evidence_available' => false,
                'review_status' => 'pending',
            ]);
            if ($remoteEventId !== null && $hasRemoteEventId) {
                $event->forceFill(['remote_event_id' => (string) $remoteEventId])->save();
            }
            $this->importEvidence($job, $event, $ev, $client);
            $imported++;
        }

        return $imported;
    }

    private function importEvidence(AnalysisJob $job, DetectionEvent $event, array $ev, AiServiceClient $client): void
    {
        $file = $ev['evidence_file'] ?? null;
        if (! is_string($file) || $file === '' || $file !== basename($file)) {
            return;
        }
        try {
            $already = EventEvidence::where('detection_event_id', $event->id)
                ->get(['debug_json'])->contains(function ($row) use ($file) {
                    $dbg = is_string($row->debug_json) ? json_decode($row->debug_json, true) : $row->debug_json;

                    return is_array($dbg) && ($dbg['evidence_file'] ?? null) === $file;
                });
            if ($already) {
                if (! $event->evidence_available) {
                    $event->update(['evidence_available' => true]);
                }

                return;
            }
            $bytes = null;
            $shared = base_path('../ai-service/evidence/'.$job->remote_job_id.'/'.$file);
            if ($job->remote_job_id && is_file($shared)) {
                $bytes = file_get_contents($shared);
            }
            if ($bytes === false || $bytes === null || $bytes === '') {
                $bytes = $client->getLiveEvidenceFile((string) $job->remote_job_id, $file, $job->correlation_id);
            }
            if ($bytes === false || $bytes === null || $bytes === '') {
                return;
            }
            $checksum = hash('sha256', $bytes);
            $size = @getimagesizefromstring($bytes);
            $destDir = 'evidence/'.$job->id;
            $destPath = $destDir.'/'.$event->id.'_'.basename($file);
            Storage::disk('local')->makeDirectory($destDir);
            Storage::disk('local')->put($destPath, $bytes);
            $data = [
                'detection_event_id' => $event->id,
                'file_path' => $destPath,
                'file_type' => 'snapshot',
                'frame_number' => $event->started_at_frame ?? ($ev['start_frame'] ?? null),
                'captured_at_seconds' => $ev['timestamp_seconds'] ?? null,
                'width' => $size[0] ?? null,
                'height' => $size[1] ?? null,
                'checksum_sha256' => $checksum,
            ];
            if (Schema::hasColumn('event_evidence', 'event_type')) {
                $data['event_type'] = $event->event_type;
            }
            if (Schema::hasColumn('event_evidence', 'bbox_json') && is_array($ev['bbox'] ?? null)) {
                $data['bbox_json'] = json_encode($ev['bbox']);
            }
            if (Schema::hasColumn('event_evidence', 'debug_json')) {
                $data['debug_json'] = json_encode([
                    'evidence_file' => $file,
                    'remote_event_id' => $ev['event_id'] ?? null,
                    'source' => 'live_stream',
                    'SHA256' => $checksum,
                ]);
            }
            if (Schema::hasColumn('event_evidence', 'integrity_status')) {
                $data['integrity_status'] = 'unverified';
                if (Schema::hasColumn('event_evidence', 'completeness_status')) {
                    $data['completeness_status'] = 'complete';
                }
            }
            EventEvidence::create($data);
            $event->update(['evidence_available' => true]);
        } catch (\Throwable $e) {
            Log::warning('Live evidence import failed', ['job_id' => $job->id, 'event_id' => $event->id, 'error' => $e->getMessage()]);
        }
    }
}
