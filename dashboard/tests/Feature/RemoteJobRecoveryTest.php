<?php

use App\Jobs\ProcessAnalysisJob;
use App\Models\AnalysisJob;
use App\Models\AuditLog;
use App\Models\DetectionEvent;
use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\User;
use App\Models\VideoAsset;
use App\Services\AiServiceClient;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::whereHas('roles', fn ($q) => $q->where('name', 'system_admin'))->first();
    Storage::fake('local');
});

function rrMakeAsset($admin, $session, bool $withFile = true): VideoAsset
{
    $asset = VideoAsset::create([
        'exam_session_id' => $session->id,
        'original_filename' => 'rr-video.mp4',
        'stored_filename' => 'rr-'.uniqid().'.mp4',
        'mime_type' => 'video/mp4',
        'size_bytes' => 1000,
        'validation_status' => 'valid',
        'uploaded_by' => $admin->id,
    ]);
    if ($withFile) {
        Storage::disk('local')->put('video_assets/'.$asset->stored_filename, str_repeat('x', 1000));
    }

    return $asset;
}

function rrMakeJob($admin, string $status = 'processing', ?string $remoteJobId = 'remote-rr-1', bool $withFile = true, string $correlation = 'corr-rr-1'): array
{
    $room = ExamRoom::create(['name' => 'RR'.uniqid(), 'capacity' => 30]);
    $session = ExamSession::create(['name' => 'RR-'.uniqid(), 'status' => 'pending', 'created_by' => $admin->id, 'exam_room_id' => $room->id]);
    $model = ModelVersion::firstOrCreate(
        ['checksum_sha256' => str_repeat('a', 64)],
        ['name' => 'yolo11n.pt', 'version' => 'rr1', 'weight_filename' => 'yolo11n.pt', 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']
    );
    $asset = rrMakeAsset($admin, $session, $withFile);
    $job = AnalysisJob::create([
        'exam_session_id' => $session->id,
        'source_type' => 'recorded_video',
        'video_asset_id' => $asset->id,
        'model_version_id' => $model->id,
        'status' => $status,
        'remote_job_id' => $remoteJobId,
        'config' => [],
        'created_by' => $admin->id,
        'correlation_id' => $correlation,
    ]);

    return [$session, $model, $asset, $job];
}

function rrEventPayload(): array
{
    return [[
        'event_id' => 'rr-ev-1',
        'event_type' => 'D2',
        'event_code' => 'D2',
        'track_id' => 1,
        'frame_number' => 10,
        'start_frame' => 10,
        'end_frame' => 12,
        'start_time' => 1.0,
        'end_time' => 1.2,
        'timestamp_seconds' => 1.0,
        'confidence' => 0.8,
        'bbox' => ['x_min' => 10, 'y_min' => 10, 'x_max' => 100, 'y_max' => 100],
    ]];
}

test('recovery syncs a completed remote job without resubmitting and without the local file', function () {
    [, , $asset, $job] = rrMakeJob($this->admin, 'processing', 'remote-rr-1', withFile: false);
    expect($asset->isMissingPhysicalFile())->toBeTrue();

    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('getJob')->andReturn(['status' => 'completed', 'progress_percent' => 100, 'output_metadata' => []]);
        $mock->shouldReceive('getEvents')->andReturn(['data' => rrEventPayload()]);
        $mock->shouldReceive('getMetrics')->andReturn(['metrics' => []]);
        $mock->shouldReceive('getEvidence')->andReturn(['data' => []]);
        $mock->shouldNotReceive('createRecordedJob');
    });

    (new ProcessAnalysisJob($job->id, 'corr-rr-1'))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('completed')
        ->and($fresh->remote_job_id)->toBe('remote-rr-1')
        ->and(DetectionEvent::where('analysis_job_id', $job->id)->count())->toBe(1)
        ->and(AuditLog::where('action', 'job_recovery_resumed')->where('target_id', (string) $job->id)->exists())->toBeTrue();
});

test('recovery resumes polling until the remote job completes and stays idempotent', function () {
    [, , , $job] = rrMakeJob($this->admin, 'processing', 'remote-rr-2', withFile: false);

    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('getJob')->andReturn(
            ['status' => 'processing', 'progress_percent' => 40],
            ['status' => 'processing', 'progress_percent' => 70],
            ['status' => 'completed', 'progress_percent' => 100, 'output_metadata' => []]
        );
        $mock->shouldReceive('getEvents')->andReturn(['data' => rrEventPayload()]);
        $mock->shouldReceive('getMetrics')->andReturn(['metrics' => []]);
        $mock->shouldReceive('getEvidence')->andReturn(['data' => []]);
        $mock->shouldNotReceive('createRecordedJob');
    });

    $client = app(AiServiceClient::class);
    (new ProcessAnalysisJob($job->id, 'corr-rr-1'))->handle($client);
    expect($job->fresh()->status)->toBe('completed')
        ->and(DetectionEvent::where('analysis_job_id', $job->id)->count())->toBe(1);

    // Re-running recovery on the same completed remote result changes nothing.
    $job->update(['status' => 'processing']);
    (new ProcessAnalysisJob($job->id, 'corr-rr-1'))->handle($client);
    expect(DetectionEvent::where('analysis_job_id', $job->id)->count())->toBe(1);
});

test('recovery keeps a still-running remote job in processing instead of failing it', function () {
    [, , , $job] = rrMakeJob($this->admin, 'processing', 'remote-rr-3', withFile: false);

    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('getJob')->andReturn(['status' => 'processing', 'progress_percent' => 55]);
        $mock->shouldNotReceive('createRecordedJob');
        $mock->shouldNotReceive('getEvents');
    });

    (new ProcessAnalysisJob($job->id, 'corr-rr-1'))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('processing')
        ->and((int) $fresh->progress_percent)->toBe(55)
        ->and($fresh->failure_reason)->toBeNull()
        ->and(AuditLog::where('action', 'job_recovery_waiting')->where('target_id', (string) $job->id)->exists())->toBeTrue();
});

test('recovery preserves remote failure as a terminal local failure', function () {
    [, , , $job] = rrMakeJob($this->admin, 'processing', 'remote-rr-4', withFile: false);

    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('getJob')->andReturn(['status' => 'failed', 'progress_percent' => 100, 'failure_reason' => 'remote boom']);
        $mock->shouldNotReceive('createRecordedJob');
        $mock->shouldNotReceive('getEvents');
    });

    (new ProcessAnalysisJob($job->id, 'corr-rr-1'))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('failed')
        ->and($fresh->failure_reason)->toBe('remote boom')
        ->and(AuditLog::where('action', 'job_recovery_remote_failed')->where('target_id', (string) $job->id)->exists())->toBeTrue();
});

test('recovery preserves the original correlation id when none is passed', function () {
    [, , , $job] = rrMakeJob($this->admin, 'processing', 'remote-rr-5', withFile: false, correlation: 'corr-keep-me');

    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('getJob')->andReturn(['status' => 'completed', 'progress_percent' => 100, 'output_metadata' => []]);
        $mock->shouldReceive('getEvents')->andReturn(['data' => []]);
        $mock->shouldReceive('getMetrics')->andReturn(['metrics' => []]);
        $mock->shouldReceive('getEvidence')->andReturn(['data' => []]);
    });

    (new ProcessAnalysisJob($job->id))->handle(app(AiServiceClient::class));

    expect($job->fresh()->correlation_id)->toBe('corr-keep-me')
        ->and($job->fresh()->status)->toBe('completed');
});

test('recovery does not touch locally completed or cancelled jobs', function () {
    [, , , $done] = rrMakeJob($this->admin, 'completed', 'remote-rr-6');
    [, , , $cancelled] = rrMakeJob($this->admin, 'cancelled', 'remote-rr-7');

    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldNotReceive('getJob');
        $mock->shouldNotReceive('createRecordedJob');
    });

    $client = app(AiServiceClient::class);
    (new ProcessAnalysisJob($done->id, 'corr-rr-1'))->handle($client);
    (new ProcessAnalysisJob($cancelled->id, 'corr-rr-1'))->handle($client);

    expect($done->fresh()->status)->toBe('completed')
        ->and($cancelled->fresh()->status)->toBe('cancelled');
});

test('retry is blocked when the recorded video file is missing', function () {
    [, , , $failed] = rrMakeJob($this->admin, 'failed', null, withFile: false);
    $countBefore = AnalysisJob::count();

    $this->actingAs($this->admin)
        ->post(route('analysis-jobs.retry', $failed))
        ->assertSessionHasErrors('job');

    expect(AnalysisJob::count())->toBe($countBefore)
        ->and(AuditLog::where('action', 'job_retry_blocked_missing_file')->where('target_id', (string) $failed->id)->exists())->toBeTrue();
});

test('editing a job onto a missing-file video asset is blocked', function () {
    [$session, $model, $goodAsset, $job] = rrMakeJob($this->admin, 'pending', null, withFile: true);
    $missing = rrMakeAsset($this->admin, $session, withFile: false);

    $this->actingAs($this->admin)
        ->put(route('analysis-jobs.update', $job), [
            'exam_session_id' => $session->id,
            'source_type' => 'recorded_video',
            'model_version_id' => $model->id,
            'video_asset_id' => $missing->id,
        ])
        ->assertSessionHasErrors('video_asset_id');

    expect($job->fresh()->video_asset_id)->toBe($goodAsset->id);
});

test('creating a job with a missing-file video asset does not dispatch processing', function () {
    Queue::fake();
    [$session, $model] = rrMakeJob($this->admin, 'pending', null, withFile: true);
    $missing = rrMakeAsset($this->admin, $session, withFile: false);

    $this->actingAs($this->admin)
        ->post(route('analysis-jobs.store'), [
            'exam_session_id' => $session->id,
            'source_type' => 'recorded_video',
            'model_version_id' => $model->id,
            'video_asset_id' => $missing->id,
        ]);

    Queue::assertNotPushed(ProcessAnalysisJob::class);
    $created = AnalysisJob::where('video_asset_id', $missing->id)->latest('id')->first();
    expect($created)->not->toBeNull()
        ->and($created->status)->toBe('failed');
});

test('job creation form disables missing-file assets with re-upload guidance', function () {
    [$session] = rrMakeJob($this->admin, 'pending', null, withFile: true);
    $missing = rrMakeAsset($this->admin, $session, withFile: false);

    $response = $this->actingAs($this->admin)->get(route('analysis-jobs.create'));
    $response->assertStatus(200)
        ->assertSee($missing->original_filename)
        ->assertSee('(file missing - re-upload required)', false)
        ->assertSee('re-upload the video from Video Assets', false);
});
