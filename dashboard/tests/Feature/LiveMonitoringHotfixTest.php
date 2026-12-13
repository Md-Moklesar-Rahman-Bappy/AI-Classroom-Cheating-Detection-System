<?php

use App\Models\AnalysisJob;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\ProcessingMetric;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::where('email', 'admin@example.com')->first();
    $this->session = ExamSession::create(['name' => 'LiveHotfixSession', 'status' => 'pending', 'created_by' => $this->admin->id]);
    $this->model = ModelVersion::create(['name' => 'yolo-hotfix.pt', 'version' => 'v10', 'weight_filename' => 'yolo-hotfix.pt', 'checksum_sha256' => str_repeat('f', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
});

function makeLiveJob($test, array $attrs = []): AnalysisJob
{
    return AnalysisJob::create(array_merge([
        'exam_session_id' => $test->session->id,
        'source_type' => 'live_stream',
        'model_version_id' => $test->model->id,
        'status' => 'processing',
        'remote_status' => 'monitoring',
        'remote_job_id' => (string) Str::uuid(),
        'correlation_id' => (string) Str::uuid(),
        'config' => ['source_type' => 'webcam', 'identifier' => '0'],
        'progress_percent' => 0,
        'started_at' => now()->subMinutes(2),
        'created_by' => $test->admin->id,
    ], $attrs));
}

function liveHealthPayload(array $overrides = []): array
{
    return array_merge([
        'session_id' => 'x',
        'state' => 'monitoring',
        'health' => 'healthy',
        'last_frame_time' => now()->timestamp,
        'metrics' => [
            'fps' => 9.5, 'processing_fps' => 9.5, 'preview_fps' => 12.0,
            'latency_ms' => 42.0, 'alert_latency_ms' => 55.0,
            'frames_captured' => 120, 'frames_processed' => 100,
            'dropped_frames' => 3, 'reconnect_count' => 1,
        ],
        'diagnostics' => [
            'display_status' => 'ai_processing',
            'camera_opened' => true, 'capture_running' => true, 'capture_loop_running' => true,
            'camera_backend' => 'DSHOW', 'camera_index' => 0,
            'frames_captured' => 120, 'frames_processed' => 100,
            'processing_fps' => 9.5, 'preview_fps' => 12.0,
            'preview_frames_emitted' => 90,
            'last_frame_timestamp' => now()->timestamp,
            'last_frame_age_seconds' => 0.2,
            'inference_status' => 'running',
            'safe_error_code' => null, 'last_safe_error_code' => null,
        ],
        'error' => null, 'last_safe_error_code' => null,
    ], $overrides);
}

test('live job list shows Monitoring and never 0 percent progress', function () {
    $job = makeLiveJob($this);

    $this->actingAs($this->admin)->get(route('analysis-jobs.index'))
        ->assertStatus(200)
        ->assertSee('Monitoring')
        ->assertDontSee('>0%<', false)
        ->assertDontSee('width:0%');
});

test('live job detail shows Monitoring runtime indicators not percent', function () {
    $job = makeLiveJob($this);
    Http::fake([
        '*/live/*/health' => Http::response(liveHealthPayload(), 200),
        '*/live/*/events' => Http::response(['total' => 0, 'events' => []], 200),
    ]);

    $this->actingAs($this->admin)->get(route('analysis-jobs.show', $job))
        ->assertStatus(200)
        ->assertSee('Monitoring')
        ->assertDontSee('>0%<', false);

    $this->assertDatabaseHas('analysis_jobs', ['id' => $job->id, 'remote_status' => 'monitoring']);
    $meta = $job->fresh()->remote_output_metadata;
    expect($meta['frames_captured'])->toBe(120)
        ->and($meta['frames_processed'])->toBe(100)
        ->and($meta['processing_fps'])->toBe(9.5);
});

test('live sync stores real metrics without touching percent progress', function () {
    $job = makeLiveJob($this);
    Http::fake([
        '*/live/*/health' => Http::response(liveHealthPayload(), 200),
        '*/live/*/events' => Http::response(['total' => 1, 'events' => [
            ['event_id' => (string) Str::uuid(), 'track_id' => 4, 'event_type' => 'Looking Left', 'start_frame' => 10, 'end_frame' => 20, 'explanation' => 'test'],
        ]], 200),
    ]);

    $this->actingAs($this->admin)->post(route('analysis-jobs.sync', $job))->assertRedirect();

    $fresh = $job->fresh();
    expect($fresh->remote_output_metadata['frames_captured'])->toBe(120)
        ->and($fresh->events()->count())->toBe(1)
        ->and(ProcessingMetric::where('analysis_job_id', $job->id)->value('processing_fps'))->toBe(9.5);
});

test('live report shows synced metrics camera duration and disclaimer', function () {
    $job = makeLiveJob($this, [
        'status' => 'cancelled', 'remote_status' => 'stopped',
        'completed_at' => now()->subMinute(),
        'remote_output_metadata' => [
            'frames_captured' => 120, 'frames_processed' => 100,
            'processing_fps' => 9.5, 'preview_fps' => 12.0,
            'latency_ms' => 42.0, 'alert_latency_ms' => 55.0,
            'last_frame_timestamp' => now()->timestamp, 'last_frame_age_seconds' => 1.0,
            'duration_seconds' => 60.0, 'safe_error_code' => null,
            'synced_at' => now()->toIso8601String(),
        ],
    ]);
    ProcessingMetric::create(['analysis_job_id' => $job->id, 'processing_fps' => 9.5, 'detection_latency_ms' => 42.0]);

    $this->actingAs($this->admin)->get(route('reports.show', $job))
        ->assertStatus(200)
        ->assertSee('Frames Captured')
        ->assertSee('120')
        ->assertSee('Webcam #0')
        ->assertSee('Monitoring')
        ->assertSee('AI-generated observations require human review')
        ->assertSee('No academic misconduct determination is made automatically')
        ->assertDontSee('All decisions were made by authorized human reviewers')
        ->assertDontSee('>0%<', false);
});

test('live report without metrics shows actual unavailable reason', function () {
    $job = makeLiveJob($this, ['remote_output_metadata' => null]);

    $this->actingAs($this->admin)->get(route('reports.show', $job))
        ->assertStatus(200)
        ->assertSee('have not been synced from the AI service')
        ->assertSee('Unavailable')
        ->assertDontSee('All decisions were made by authorized human reviewers');
});

test('zero event live session report states no events and no review decisions', function () {
    $job = makeLiveJob($this, [
        'status' => 'cancelled', 'completed_at' => now(),
        'remote_output_metadata' => [
            'frames_captured' => 30, 'frames_processed' => 25, 'processing_fps' => 8.0,
            'preview_fps' => null, 'duration_seconds' => 5.0,
        ],
    ]);

    $this->actingAs($this->admin)->get(route('reports.show', $job))
        ->assertStatus(200)
        ->assertSee('No events were recorded during this live monitoring session')
        ->assertSee('No human review decisions are recorded for this report');
});

test('live stop syncs metrics marks stopped and completes cleanup fields', function () {
    $job = makeLiveJob($this);
    $stoppedPayload = liveHealthPayload(['state' => 'stopped']);
    $stoppedPayload['diagnostics']['stopped_at'] = now()->timestamp;
    Http::fake([
        '*/live/*/stop' => Http::response(['session_id' => $job->remote_job_id, 'status' => 'stopped'], 200),
        '*/live/*/health' => Http::response($stoppedPayload, 200),
        '*/live/*/events' => Http::response(['total' => 0, 'events' => []], 200),
    ]);

    $this->actingAs($this->admin)->post(route('live.stop', $job->remote_job_id))->assertRedirect(route('live.index'));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('cancelled')
        ->and($fresh->remote_status)->toBe('stopped')
        ->and($fresh->completed_at)->not->toBeNull()
        ->and($fresh->remote_output_metadata['frames_captured'])->toBe(120);
});

test('live preview is forbidden for unauthorized users', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('live.preview', (string) Str::uuid()))->assertStatus(403);
});

test('live preview proxies real mjpeg parts with correct content type', function () {
    $jpeg = "\xFF\xD8\xFF\xE0fake-jpeg-data\xFF\xD9";
    $body = "--frame\r\nContent-Type: image/jpeg\r\nContent-Length: ".strlen($jpeg)."\r\n\r\n{$jpeg}\r\n";
    Http::fake([
        '*/live/*/preview' => Http::response($body, 200, ['Content-Type' => 'multipart/x-mixed-replace; boundary=frame']),
    ]);

    $response = $this->actingAs($this->admin)->get(route('live.preview', (string) Str::uuid()));

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'multipart/x-mixed-replace; boundary=frame');
    $streamed = $response->streamedContent();
    expect($streamed)->toContain('--frame')
        ->and($streamed)->toContain('Content-Type: image/jpeg')
        ->and($streamed)->toContain($jpeg);
});

test('live preview maps upstream not monitoring to 409', function () {
    Http::fake([
        '*/live/*/preview' => Http::response(['detail' => 'not monitoring'], 409),
    ]);

    $this->actingAs($this->admin)->get(route('live.preview', (string) Str::uuid()))->assertStatus(409);
});

test('live health passthrough exposes diagnostics fields', function () {
    Http::fake([
        '*/live/*/health' => Http::response(liveHealthPayload(), 200),
    ]);

    $this->actingAs($this->admin)->get(route('live.health', (string) Str::uuid()))
        ->assertStatus(200)
        ->assertJsonPath('diagnostics.display_status', 'ai_processing')
        ->assertJsonPath('diagnostics.camera_opened', true)
        ->assertJsonPath('diagnostics.frames_captured', 120)
        ->assertJsonPath('diagnostics.frames_processed', 100)
        ->assertJsonPath('diagnostics.preview_frames_emitted', 90)
        ->assertJsonPath('diagnostics.inference_status', 'running')
        ->assertJsonPath('metrics.alert_latency_ms', 55);
});

test('live show page renders honest initial state and error state labels', function () {
    $job = makeLiveJob($this);

    $response = $this->actingAs($this->admin)->get(route('live.show', $job->remote_job_id));

    $response->assertStatus(200)
        ->assertSee('id="previewImg"', false)
        ->assertSee('id="connStatus"', false)
        ->assertSee('Checking…', false)
        ->assertSee('Camera Busy')
        ->assertSee('Preview Unavailable')
        ->assertSee('Camera Disconnected')
        ->assertSee('Monitoring Stopped')
        ->assertSee('id="liveAlertLatency"', false)
        ->assertSee('id="liveHint"', false)
        ->assertDontSee('> connected<', false);
});

test('recorded report regression keeps percent progress and metrics', function () {
    $job = AnalysisJob::create([
        'exam_session_id' => $this->session->id,
        'source_type' => 'recorded_video',
        'model_version_id' => $this->model->id,
        'status' => 'completed',
        'progress_percent' => 100,
        'remote_status' => 'COMPLETED',
        'correlation_id' => (string) Str::uuid(),
        'config' => [], 'created_by' => $this->admin->id,
        'started_at' => now()->subMinutes(5), 'completed_at' => now(),
    ]);
    ProcessingMetric::create(['analysis_job_id' => $job->id, 'source_fps' => 25.0, 'processing_fps' => 11.0, 'detection_latency_ms' => 30.0]);

    $this->actingAs($this->admin)->get(route('reports.show', $job))
        ->assertStatus(200)
        ->assertSee('100%')
        ->assertSee('11')
        ->assertDontSee('Webcam #0');
});

function stoppedLiveJobWithRealMetrics($test): AnalysisJob
{
    return makeLiveJob($test, [
        'status' => 'cancelled', 'remote_status' => 'stopped',
        'completed_at' => now(),
        'remote_output_metadata' => [
            'frames_captured' => 389, 'frames_processed' => 389,
            'processing_fps' => 12.453582177003526, 'preview_fps' => 2.5325460507764643,
            'preview_frames_emitted' => 4, 'preview_delivery_status' => 'ended',
            'latency_ms' => 64.80979919433594, 'alert_latency_ms' => null,
            'last_frame_timestamp' => now()->timestamp, 'last_frame_age_seconds' => 0.95,
            'duration_seconds' => 32.661, 'safe_error_code' => null,
            'inference_status' => 'stopped', 'display_status' => 'monitoring_stopped',
            'person_detections' => 0, 'phone_detections' => 0,
            'frames_with_person' => 0, 'frames_with_phone' => 0,
            'tracks_seen' => 0, 'orientation_method' => 'hybrid-v1',
            'synced_at' => now()->toIso8601String(),
        ],
    ]);
}

test('stopped live job detail shows Stopped and live sync fields not recorded submission', function () {
    $job = stoppedLiveJobWithRealMetrics($this);
    ProcessingMetric::create(['analysis_job_id' => $job->id, 'processing_fps' => 12.453582177003526, 'detection_latency_ms' => 64.80979919433594]);

    $this->actingAs($this->admin)->get(route('analysis-jobs.show', $job))
        ->assertStatus(200)
        ->assertSee('Stopped')
        ->assertSee('Start Acknowledgement')
        ->assertSee('Stop Acknowledgement')
        ->assertSee('Runtime Health')
        ->assertSee('Last Synchronization')
        ->assertSee('Not Applicable - Live Stream')
        ->assertSee('12.45')
        ->assertSee('2.53')
        ->assertDontSee('Never attempted')
        ->assertDontSee('>SUBMITTED<', false)
        ->assertDontSee('Attempts: 0')
        ->assertDontSee('12.453582177003526');
});

test('live report formats fps to two decimals and latency to one decimal', function () {
    $job = stoppedLiveJobWithRealMetrics($this);

    $this->actingAs($this->admin)->get(route('reports.show', $job))
        ->assertStatus(200)
        ->assertSee('12.45')
        ->assertSee('2.53')
        ->assertSee('64.8 ms')
        ->assertSee('32.7 seconds')
        ->assertDontSee('12.453582177003526')
        ->assertDontSee('64.80979919433594');
});

test('recorded job detail still shows submission status and attempts', function () {
    $job = AnalysisJob::create([
        'exam_session_id' => $this->session->id,
        'source_type' => 'recorded_video',
        'model_version_id' => $this->model->id,
        'status' => 'completed',
        'progress_percent' => 100,
        'remote_status' => 'COMPLETED',
        'remote_job_id' => (string) Str::uuid(),
        'correlation_id' => (string) Str::uuid(),
        'config' => [], 'created_by' => $this->admin->id,
        'started_at' => now()->subMinutes(5), 'completed_at' => now(),
        'submission_status' => AnalysisJob::SUBMISSION_SUBMITTED,
        'submission_attempts' => 2,
    ]);

    $this->actingAs($this->admin)->get(route('analysis-jobs.show', $job))
        ->assertStatus(200)
        ->assertSee('Submission Status')
        ->assertSee('SUBMITTED')
        ->assertSee('Attempts: 2')
        ->assertSee('Never attempted')
        ->assertDontSee('Not Applicable - Live Stream');
});

test('live sync stores detection counters and preview delivery status', function () {
    $job = makeLiveJob($this);
    $payload = liveHealthPayload();
    $payload['diagnostics']['preview_delivery_status'] = 'active';
    $payload['diagnostics']['last_preview_emit_age_seconds'] = 0.3;
    $payload['diagnostics']['person_detections'] = 42;
    $payload['diagnostics']['phone_detections'] = 3;
    $payload['diagnostics']['frames_with_person'] = 40;
    $payload['diagnostics']['frames_with_phone'] = 3;
    $payload['diagnostics']['tracks_seen'] = 2;
    $payload['diagnostics']['orientation_method'] = 'hybrid-v1';
    $payload['metrics']['person_detections'] = 42;
    Http::fake([
        '*/live/*/health' => Http::response($payload, 200),
        '*/live/*/events' => Http::response(['total' => 0, 'events' => []], 200),
    ]);

    $this->actingAs($this->admin)->post(route('analysis-jobs.sync', $job))->assertRedirect();

    $meta = $job->fresh()->remote_output_metadata;
    expect($meta['preview_delivery_status'])->toBe('active')
        ->and($meta['person_detections'])->toBe(42)
        ->and($meta['phone_detections'])->toBe(3)
        ->and($meta['frames_with_person'])->toBe(40)
        ->and($meta['tracks_seen'])->toBe(2)
        ->and($meta['orientation_method'])->toBe('hybrid-v1');
});
