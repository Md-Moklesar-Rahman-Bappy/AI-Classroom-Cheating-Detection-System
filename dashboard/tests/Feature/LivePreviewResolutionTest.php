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
    $this->admin = User::where('email', 'admin@example.com')->first();
    $this->examSession = ExamSession::create(['name' => 'PreviewResSession', 'status' => 'pending', 'created_by' => $this->admin->id]);
    $this->modelVersion = ModelVersion::create(['name' => 'yolo-preview.pt', 'version' => 'vp1', 'weight_filename' => 'yolo-preview.pt', 'checksum_sha256' => str_repeat('e', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
});

function makePreviewProfileJob($test, array $attrs = []): AnalysisJob
{
    return AnalysisJob::create(array_merge([
        'exam_session_id' => $test->examSession->id,
        'source_type' => 'live_stream',
        'model_version_id' => $test->modelVersion->id,
        'status' => 'processing',
        'remote_status' => 'monitoring',
        'remote_job_id' => (string) Str::uuid(),
        'correlation_id' => (string) Str::uuid(),
        'config' => ['source_type' => 'webcam', 'identifier' => '0', 'preview_profile' => 'medium'],
        'progress_percent' => 0,
        'started_at' => now()->subMinutes(2),
        'created_by' => $test->admin->id,
    ], $attrs));
}

test('live index shows preview quality selector with all profiles', function () {
    $this->actingAs($this->admin)->get(route('live.index'))
        ->assertStatus(200)
        ->assertSee('Preview Quality')
        ->assertSee('Low — 320×180')
        ->assertSee('Medium — 480×360')
        ->assertSee('High — 640×480');
});

test('live show renders selector selected from job config and stats placeholders', function () {
    $job = makePreviewProfileJob($this);

    $this->actingAs($this->admin)->get(route('live.show', $job->remote_job_id))
        ->assertStatus(200)
        ->assertSee('id="previewQualitySelect"', false)
        ->assertSee('id="livePreviewSelected"', false)
        ->assertSee('id="livePreviewActual"', false)
        ->assertSee('id="livePreviewHealth"', false)
        ->assertSee('id="previewImg"', false)
        ->assertSee('value="medium" selected', false);
});

test('starting monitoring passes chosen preview profile to AI service', function () {
    $aiSessionId = (string) Str::uuid();
    Http::fake([
        '*/live/start' => Http::response(['session_id' => $aiSessionId, 'status' => 'monitoring'], 200),
    ]);

    $this->actingAs($this->admin)->post(route('live.start'), [
        'exam_session_id' => $this->examSession->id,
        'source_type' => 'webcam',
        'identifier' => '0',
        'preview_profile' => 'high',
    ])->assertRedirect(route('live.show', $aiSessionId));

    Http::assertSent(fn ($request) => str_contains($request->url(), '/live/start')
        && ($request['preview_profile'] ?? null) === 'high');
    $this->assertDatabaseHas('analysis_jobs', ['remote_job_id' => $aiSessionId]);
    expect(AnalysisJob::where('remote_job_id', $aiSessionId)->first()->config['preview_profile'])->toBe('high');
});

test('preview quality endpoint proxies profile to AI service', function () {
    $sessionId = (string) Str::uuid();
    Http::fake([
        '*/live/*/preview-quality' => Http::response([
            'session_id' => $sessionId,
            'preview_profile' => 'medium',
            'preview_width' => 480,
            'preview_height' => 360,
            'preview_resolution' => '480x360',
        ], 200),
    ]);

    $this->actingAs($this->admin)->postJson(route('live.preview-quality', $sessionId), [
        'preview_profile' => 'medium',
    ])->assertStatus(200)
        ->assertJsonPath('preview_profile', 'medium')
        ->assertJsonPath('preview_resolution', '480x360');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/preview-quality')
        && ($request['preview_profile'] ?? null) === 'medium');
});

test('preview quality endpoint rejects invalid profile and forbids unauthorized users', function () {
    $sessionId = (string) Str::uuid();
    $this->actingAs($this->admin)->postJson(route('live.preview-quality', $sessionId), [
        'preview_profile' => 'ultra',
    ])->assertStatus(422);

    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('live.preview-quality', $sessionId), [
        'preview_profile' => 'high',
    ])->assertStatus(403);
});

test('preview proxy forwards preview profile headers', function () {
    $jpeg = "\xFF\xD8\xFF\xE0fake\xFF\xD9";
    $body = "--frame\r\nContent-Type: image/jpeg\r\nContent-Length: ".strlen($jpeg)."\r\n\r\n{$jpeg}\r\n";
    Http::fake([
        '*/live/*/preview' => Http::response($body, 200, [
            'Content-Type' => 'multipart/x-mixed-replace; boundary=frame',
            'X-Preview-Profile' => 'high',
            'X-Preview-Width' => '640',
            'X-Preview-Height' => '480',
        ]),
    ]);

    $response = $this->actingAs($this->admin)->get(route('live.preview', (string) Str::uuid()));
    $response->assertStatus(200)
        ->assertHeader('X-Preview-Profile', 'high')
        ->assertHeader('X-Preview-Width', '640');
    expect($response->streamedContent())->toContain($jpeg);
});

test('live sync stores preview resolution diagnostics', function () {
    $job = makePreviewProfileJob($this);
    Http::fake([
        '*/live/*/health' => Http::response([
            'session_id' => $job->remote_job_id,
            'state' => 'monitoring',
            'health' => 'healthy',
            'last_frame_time' => now()->timestamp,
            'metrics' => ['fps' => 9.5, 'processing_fps' => 9.5, 'preview_fps' => 11.0, 'frames_captured' => 10, 'frames_processed' => 9],
            'diagnostics' => [
                'display_status' => 'ai_processing',
                'frames_captured' => 10, 'frames_processed' => 9,
                'processing_fps' => 9.5, 'preview_fps' => 11.0,
                'preview_frames_emitted' => 8, 'preview_delivery_status' => 'active',
                'preview_profile' => 'medium', 'preview_width' => 480, 'preview_height' => 360,
                'actual_preview_width' => 480, 'actual_preview_height' => 360,
                'preview_jpeg_quality' => 82, 'preview_encode_latency_avg_ms' => 3.5,
                'capture_width' => 1280, 'capture_height' => 720,
                'camera_opened' => true, 'capture_loop_running' => true,
            ],
            'error' => null, 'last_safe_error_code' => null,
        ], 200),
        '*/live/*/events' => Http::response(['total' => 0, 'events' => []], 200),
    ]);

    $this->actingAs($this->admin)->post(route('analysis-jobs.sync', $job))->assertRedirect();

    $meta = $job->fresh()->remote_output_metadata;
    expect($meta['preview_profile'])->toBe('medium')
        ->and($meta['preview_width'])->toBe(480)
        ->and($meta['actual_preview_height'])->toBe(360)
        ->and($meta['preview_encode_latency_avg_ms'])->toBe(3.5)
        ->and($meta['capture_width'])->toBe(1280);
});
