<?php

use App\Jobs\ProcessAnalysisJob;
use App\Models\AnalysisJob;
use App\Models\AuditLog;
use App\Models\DetectionEvent;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\User;
use App\Models\VideoAsset;
use App\Services\AiServiceClient;
use Database\Seeders\ModelVersionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ModelVersionSeeder::class);
    $this->admin = User::whereHas('roles', fn ($q) => $q->where('name', 'system_admin'))->first();
    Storage::fake('local');
});

function awMakePendingJob($admin): AnalysisJob
{
    $session = ExamSession::create(['name' => 'AW-'.uniqid(), 'status' => 'pending', 'created_by' => $admin->id]);
    $stored = 'aw-'.Str::uuid().'.mp4';
    Storage::disk('local')->put('video_assets/'.$stored, str_repeat('x', 1000));
    $asset = VideoAsset::create([
        'exam_session_id' => $session->id,
        'original_filename' => 'aw-video.mp4',
        'stored_filename' => $stored,
        'mime_type' => 'video/mp4',
        'size_bytes' => 1000,
        'validation_status' => 'valid',
        'uploaded_by' => $admin->id,
    ]);
    $model = ModelVersion::active()->first();

    return AnalysisJob::create([
        'exam_session_id' => $session->id,
        'source_type' => 'recorded_video',
        'video_asset_id' => $asset->id,
        'model_version_id' => $model->id,
        'status' => 'pending',
        'config' => [],
        'created_by' => $admin->id,
        'correlation_id' => 'corr-async-1',
    ]);
}

test('fresh submission that is still processing remotely stays processing instead of syncing a partial result', function () {
    $job = awMakePendingJob($this->admin);

    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('createRecordedJob')
            ->once()
            ->andReturn(['job_id' => 'remote-async-1', 'remote_job_id' => 'remote-async-1', 'status' => 'queued', 'progress_percent' => 0]);
        $mock->shouldReceive('getJob')->andReturn(['status' => 'processing', 'progress_percent' => 40]);
        $mock->shouldNotReceive('getEvents');
        $mock->shouldNotReceive('getMetrics');
        $mock->shouldNotReceive('getEvidence');
    });

    (new ProcessAnalysisJob($job->id, 'corr-async-1'))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('processing')
        ->and($fresh->remote_job_id)->toBe('remote-async-1')
        ->and($fresh->submission_status)->toBe(AnalysisJob::SUBMISSION_SUBMITTED)
        ->and((int) $fresh->progress_percent)->toBe(40)
        ->and(DetectionEvent::where('analysis_job_id', $job->id)->count())->toBe(0)
        ->and(AuditLog::where('action', 'job_submission_waiting')->where('target_id', (string) $job->id)->exists())->toBeTrue();
});

test('fresh submission that completes remotely still syncs and completes locally', function () {
    $job = awMakePendingJob($this->admin);

    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('createRecordedJob')
            ->once()
            ->andReturn(['job_id' => 'remote-async-2', 'remote_job_id' => 'remote-async-2', 'status' => 'queued', 'progress_percent' => 0]);
        $mock->shouldReceive('getJob')->andReturn(['status' => 'completed', 'progress_percent' => 100, 'output_metadata' => []]);
        $mock->shouldReceive('getEvents')->andReturn(['data' => []]);
        $mock->shouldReceive('getMetrics')->andReturn(['metrics' => []]);
        $mock->shouldReceive('getEvidence')->andReturn(['data' => []]);
    });

    (new ProcessAnalysisJob($job->id, 'corr-async-1'))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('completed')
        ->and($fresh->remote_job_id)->toBe('remote-async-2')
        ->and((int) $fresh->progress_percent)->toBe(100);
});
