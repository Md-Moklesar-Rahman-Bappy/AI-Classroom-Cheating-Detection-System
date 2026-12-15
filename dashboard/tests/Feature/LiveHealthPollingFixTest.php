<?php

use App\Models\AnalysisJob;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->pollingAdmin = User::where('email', 'admin@example.com')->first();
    $this->pollingSession = ExamSession::create(['name' => 'PollingFixSession', 'status' => 'pending', 'created_by' => $this->pollingAdmin->id]);
    $this->pollingModel = ModelVersion::create(['name' => 'yolo-polling-fix.pt', 'version' => 'v1', 'weight_filename' => 'yolo-polling-fix.pt', 'checksum_sha256' => str_repeat('e', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
});

function makePollingFixJob($test, array $attrs = []): AnalysisJob
{
    return AnalysisJob::create(array_merge([
        'exam_session_id' => $test->pollingSession->id,
        'source_type' => 'live_stream',
        'model_version_id' => $test->pollingModel->id,
        'status' => 'processing',
        'remote_status' => 'monitoring',
        'remote_job_id' => (string) Str::uuid(),
        'correlation_id' => (string) Str::uuid(),
        'config' => ['source_type' => 'webcam', 'identifier' => '0'],
        'progress_percent' => 0,
        'started_at' => now()->subMinutes(2),
        'created_by' => $test->pollingAdmin->id,
    ], $attrs));
}

function pollingFixStoppedPayload(): array
{
    return [
        'session_id' => 'x',
        'state' => 'stopped',
        'health' => 'unknown',
        'last_frame_time' => now()->timestamp,
        'metrics' => [
            'fps' => 0, 'processing_fps' => 0, 'preview_fps' => 0,
            'latency_ms' => 0, 'alert_latency_ms' => 0,
            'frames_captured' => 10, 'frames_processed' => 10,
            'dropped_frames' => 0, 'reconnect_count' => 0,
        ],
        'diagnostics' => [
            'display_status' => 'monitoring_stopped',
            'camera_opened' => false, 'capture_running' => false, 'capture_loop_running' => false,
            'frames_captured' => 10, 'frames_processed' => 10,
            'processing_fps' => 0, 'preview_fps' => 0,
            'preview_frames_emitted' => 10,
            'stopped_at' => now()->timestamp,
            'inference_status' => 'stopped',
            'safe_error_code' => null, 'last_safe_error_code' => null,
        ],
        'error' => null, 'last_safe_error_code' => null,
    ];
}

test('live health rejects a non-uuid session id with 422 before calling the AI service', function () {
    Http::fake(['*' => Http::response(['should' => 'not be called'], 200)]);

    $this->actingAs($this->pollingAdmin)->get(route('live.health', 'not-a-uuid'))
        ->assertStatus(422)
        ->assertJsonPath('error', 'invalid session_id');

    Http::assertNothingSent();
});

test('live health passes through upstream 404 for unknown sessions', function () {
    $sessionId = (string) Str::uuid();
    Http::fake(['*/live/*/health' => Http::response(['detail' => 'session not found'], 404)]);

    $this->actingAs($this->pollingAdmin)->get(route('live.health', $sessionId))
        ->assertStatus(404);
});

test('live health passes through upstream 401', function () {
    $sessionId = (string) Str::uuid();
    Http::fake(['*/live/*/health' => Http::response(['detail' => 'Unauthorized'], 401)]);

    $this->actingAs($this->pollingAdmin)->get(route('live.health', $sessionId))
        ->assertStatus(401);
});

test('live health maps other upstream errors to 503', function () {
    $sessionId = (string) Str::uuid();
    Http::fake(['*/live/*/health' => Http::response(['detail' => 'boom'], 500)]);

    $this->actingAs($this->pollingAdmin)->get(route('live.health', $sessionId))
        ->assertStatus(503);
});

test('live events passes through upstream 404 for unknown sessions', function () {
    $sessionId = (string) Str::uuid();
    Http::fake(['*/live/*/events' => Http::response(['detail' => 'session not found'], 404)]);

    $this->actingAs($this->pollingAdmin)->get(route('live.events', $sessionId))
        ->assertStatus(404);
});

test('live stop upstream failure shows a real error and does not mark the session stopped', function () {
    $job = makePollingFixJob($this);
    Http::fake([
        '*/live/*/stop' => Http::response(['detail' => 'internal error'], 500),
    ]);

    $response = $this->actingAs($this->pollingAdmin)->post(route('live.stop', $job->remote_job_id));

    $response->assertRedirect(route('live.show', $job->remote_job_id))
        ->assertSessionHasErrors('live')
        ->assertSessionMissing('success');

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('processing')
        ->and($fresh->remote_status)->toBe('monitoring')
        ->and($fresh->completed_at)->toBeNull();
});

test('duplicate stop remains idempotent when the AI session is already gone', function () {
    $job = makePollingFixJob($this);
    Http::fake([
        '*/live/*/stop' => Http::sequence()
            ->push(['session_id' => $job->remote_job_id, 'status' => 'stopped'], 200)
            ->push(['detail' => 'session not found'], 404),
        '*/live/*/health' => Http::response(pollingFixStoppedPayload(), 200),
        '*/live/*/events' => Http::response(['total' => 0, 'events' => []], 200),
    ]);

    $this->actingAs($this->pollingAdmin)->post(route('live.stop', $job->remote_job_id))
        ->assertRedirect(route('live.index'))
        ->assertSessionHas('success');

    $this->actingAs($this->pollingAdmin)->post(route('live.stop', $job->remote_job_id))
        ->assertRedirect(route('live.index'))
        ->assertSessionHas('success');

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('cancelled')
        ->and($fresh->remote_status)->toBe('stopped');
});

test('live show page polls with a bounded timeout and protects the stop button', function () {
    $job = makePollingFixJob($this);

    $this->actingAs($this->pollingAdmin)->get(route('live.show', $job->remote_job_id))
        ->assertStatus(200)
        ->assertSee('fetchWithTimeout', false)
        ->assertSee('AbortController', false)
        ->assertSee('Health Unavailable', false)
        ->assertSee('id="stopMonitoringBtn"', false)
        ->assertSee('pollInFlight', false);
});

test('live evidence preview is forbidden without an authorized role', function () {
    $user = User::factory()->create();
    $sessionId = (string) Str::uuid();

    $this->actingAs($user)->get(route('live.evidence', [$sessionId, 'frame_000001.jpg']))
        ->assertStatus(403);
});

test('live evidence preview redirects guests to login', function () {
    $sessionId = (string) Str::uuid();

    $this->get(route('live.evidence', [$sessionId, 'frame_000001.jpg']))
        ->assertRedirect(route('login'));
});
