<?php

use App\Jobs\ProcessAnalysisJob;
use App\Models\AnalysisJob;
use App\Models\AuditLog;
use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\User;
use App\Models\VideoAsset;
use App\Services\AiServiceClient;
use App\Services\AiServiceException;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::whereHas('roles', fn ($q) => $q->where('name', 'system_admin'))->first();
    Storage::fake('local');
});

function sjMakeJob($admin, array $overrides = []): AnalysisJob
{
    $room = ExamRoom::create(['name' => 'SJ'.uniqid(), 'capacity' => 30]);
    $session = ExamSession::create(['name' => 'SJ-'.uniqid(), 'status' => 'pending', 'created_by' => $admin->id, 'exam_room_id' => $room->id]);
    $model = ModelVersion::firstOrCreate(
        ['checksum_sha256' => str_repeat('b', 64)],
        ['name' => 'yolo11n.pt', 'version' => 'sj1', 'weight_filename' => 'yolo11n.pt', 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']
    );
    $asset = VideoAsset::create([
        'exam_session_id' => $session->id,
        'original_filename' => 'sj-video.mp4',
        'stored_filename' => 'sj-'.uniqid().'.mp4',
        'mime_type' => 'video/mp4',
        'size_bytes' => 1000,
        'validation_status' => 'valid',
        'uploaded_by' => $admin->id,
    ]);
    Storage::disk('local')->put('video_assets/'.$asset->stored_filename, str_repeat('x', 1000));

    return AnalysisJob::create(array_merge([
        'exam_session_id' => $session->id,
        'source_type' => 'recorded_video',
        'video_asset_id' => $asset->id,
        'model_version_id' => $model->id,
        'status' => 'pending',
        'remote_job_id' => null,
        'config' => [],
        'created_by' => $admin->id,
        'correlation_id' => (string) Str::uuid(),
    ], $overrides));
}

test('successful submission marks SUBMITTED only after the remote acknowledgement', function () {
    $job = sjMakeJob($this->admin);
    $duringSubmit = null;
    $this->mock(AiServiceClient::class, function ($mock) use ($job, &$duringSubmit) {
        $mock->shouldReceive('createRecordedJob')->once()->andReturnUsing(function () use ($job, &$duringSubmit) {
            $row = AnalysisJob::find($job->id);
            $duringSubmit = ['submission_status' => $row->submission_status, 'remote_status' => $row->remote_status, 'remote_job_id' => $row->remote_job_id];

            return ['job_id' => 'remote-sj-1', 'status' => 'processing', 'progress_percent' => 10];
        });
        $mock->shouldReceive('getJob')->andReturn(['status' => 'completed', 'progress_percent' => 100, 'output_metadata' => []]);
        $mock->shouldReceive('getEvents')->andReturn(['data' => []]);
        $mock->shouldReceive('getMetrics')->andReturn(['metrics' => []]);
        $mock->shouldReceive('getEvidence')->andReturn(['data' => []]);
    });

    (new ProcessAnalysisJob($job->id, $job->correlation_id))->handle(app(AiServiceClient::class));

    // While the (synchronous) submission was in flight the row must not
    // claim SUBMITTED/PROCESSING remotely or carry a remote id.
    expect($duringSubmit['submission_status'])->toBe('SUBMITTING')
        ->and($duringSubmit['remote_status'])->toBe('SUBMITTING')
        ->and($duringSubmit['remote_job_id'])->toBeNull();
    $fresh = $job->fresh();
    expect($fresh->status)->toBe('completed')
        ->and($fresh->remote_job_id)->toBe('remote-sj-1')
        ->and($fresh->submissionStatus())->toBe('SUBMITTED')
        ->and((int) $fresh->submission_attempts)->toBe(1)
        ->and($fresh->last_submission_attempt_at)->not->toBeNull();
});

test('AI service unavailable during submission leaves outcome unknown, not failed', function () {
    $job = sjMakeJob($this->admin);
    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('createRecordedJob')->once()->andThrow(new AiServiceException('AI service unavailable during upload', 503));
        $mock->shouldNotReceive('getJobByCorrelation');
    });

    (new ProcessAnalysisJob($job->id, $job->correlation_id))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('processing')
        ->and($fresh->submissionStatus())->toBe('SUBMISSION_UNKNOWN')
        ->and($fresh->remote_status)->toBe('SUBMISSION_UNKNOWN')
        ->and($fresh->remote_job_id)->toBeNull()
        ->and($fresh->failure_reason)->toContain('outcome unknown')
        ->and($fresh->canRetrySubmission())->toBeFalse()
        ->and(AuditLog::where('action', 'job_submission_unknown')->where('target_id', (string) $job->id)->exists())->toBeTrue();
});

test('HTTP timeout during submission is treated as unknown outcome', function () {
    $job = sjMakeJob($this->admin);
    $this->mock(AiServiceClient::class, function ($mock) {
        // The client maps a cURL timeout on the long synchronous POST to 503.
        $mock->shouldReceive('createRecordedJob')->once()->andThrow(new AiServiceException('AI service unavailable during upload', 503));
    });

    (new ProcessAnalysisJob($job->id, $job->correlation_id))->handle(app(AiServiceClient::class));

    expect($job->fresh()->submissionStatus())->toBe('SUBMISSION_UNKNOWN')
        ->and($job->fresh()->status)->not->toBe('failed');
});

test('invalid submission response without a remote job id is unknown, not a confirmed failure', function () {
    $job = sjMakeJob($this->admin);
    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('createRecordedJob')->once()->andReturn(['status' => 'processing']);
    });

    (new ProcessAnalysisJob($job->id, $job->correlation_id))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->submissionStatus())->toBe('SUBMISSION_UNKNOWN')
        ->and($fresh->remote_job_id)->toBeNull()
        ->and($fresh->status)->toBe('processing');
});

test('definitive rejection by the AI service is a confirmed submission failure safe to retry', function () {
    $job = sjMakeJob($this->admin);
    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('createRecordedJob')->once()->andThrow(new AiServiceException('Invalid video: unreadable', 422));
    });

    (new ProcessAnalysisJob($job->id, $job->correlation_id))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('failed')
        ->and($fresh->submissionStatus())->toBe('FAILED')
        ->and($fresh->remote_status)->toBe('FAILED')
        ->and($fresh->canRetrySubmission())->toBeTrue();
});

test('a fresh SUBMITTING row is owned by a concurrent worker and never double-submitted', function () {
    $job = sjMakeJob($this->admin, [
        'status' => 'queued',
        'submission_status' => AnalysisJob::SUBMISSION_SUBMITTING,
        'remote_status' => 'SUBMITTING',
        'last_submission_attempt_at' => now(),
        'submission_attempts' => 1,
    ]);
    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldNotReceive('createRecordedJob');
        $mock->shouldNotReceive('getJobByCorrelation');
    });

    (new ProcessAnalysisJob($job->id, $job->correlation_id))->handle(app(AiServiceClient::class));

    expect($job->fresh()->submissionStatus())->toBe('SUBMITTING')
        ->and($job->fresh()->remote_job_id)->toBeNull();
});

test('worker death mid-submission is reconciled by correlation instead of blind resubmission', function () {
    // tries=1 worker died during the long POST: row stuck SUBMITTING.
    $corr = (string) Str::uuid();
    $job = sjMakeJob($this->admin, [
        'status' => 'queued',
        'submission_status' => AnalysisJob::SUBMISSION_SUBMITTING,
        'remote_status' => 'SUBMITTING',
        'last_submission_attempt_at' => now()->subSeconds(AnalysisJob::SUBMISSION_STALE_SECONDS + 60),
        'submission_attempts' => 1,
        'correlation_id' => $corr,
    ]);
    $this->mock(AiServiceClient::class, function ($mock) use ($corr) {
        $mock->shouldReceive('getJobByCorrelation')->once()->with($corr, $corr)
            ->andThrow(new AiServiceException('Job not found', 404));
        $mock->shouldReceive('createRecordedJob')->once()->andReturn(['job_id' => 'remote-stale-1', 'status' => 'processing', 'progress_percent' => 10]);
        $mock->shouldReceive('getJob')->andReturn(['status' => 'completed', 'progress_percent' => 100, 'output_metadata' => []]);
        $mock->shouldReceive('getEvents')->andReturn(['data' => []]);
        $mock->shouldReceive('getMetrics')->andReturn(['metrics' => []]);
        $mock->shouldReceive('getEvidence')->andReturn(['data' => []]);
    });

    (new ProcessAnalysisJob($job->id, $corr))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('completed')
        ->and($fresh->remote_job_id)->toBe('remote-stale-1')
        ->and($fresh->correlation_id)->toBe($corr);
});

test('response lost after remote acceptance is recovered by reconciliation without resubmitting', function () {
    $corr = (string) Str::uuid();
    $job = sjMakeJob($this->admin, [
        'status' => 'processing',
        'submission_status' => AnalysisJob::SUBMISSION_UNKNOWN,
        'remote_status' => 'SUBMISSION_UNKNOWN',
        'correlation_id' => $corr,
        'failure_reason' => 'AI submission outcome unknown — the request may have been accepted remotely.',
    ]);
    $this->mock(AiServiceClient::class, function ($mock) use ($corr) {
        $mock->shouldReceive('getJobByCorrelation')->once()->with($corr, $corr)
            ->andReturn(['job_id' => 'remote-lost-1', 'status' => 'completed', 'progress_percent' => 100]);
        $mock->shouldNotReceive('createRecordedJob');
        $mock->shouldReceive('getJob')->andReturn(['status' => 'completed', 'progress_percent' => 100, 'output_metadata' => []]);
        $mock->shouldReceive('getEvents')->andReturn(['data' => []]);
        $mock->shouldReceive('getMetrics')->andReturn(['metrics' => []]);
        $mock->shouldReceive('getEvidence')->andReturn(['data' => []]);
    });

    (new ProcessAnalysisJob($job->id, $corr))->handle(app(AiServiceClient::class));

    $fresh = $job->fresh();
    expect($fresh->status)->toBe('completed')
        ->and($fresh->remote_job_id)->toBe('remote-lost-1')
        ->and($fresh->submissionStatus())->toBe('SUBMITTED');
});

test('legacy stuck row (processing + SUBMITTED + no remote id) derives SUBMISSION_UNKNOWN', function () {
    $job = sjMakeJob($this->admin, [
        'status' => 'processing',
        'remote_status' => 'SUBMITTED',
        'remote_job_id' => null,
        'submission_status' => null,
    ]);

    expect($job->fresh()->submissionStatus())->toBe('SUBMISSION_UNKNOWN')
        ->and($job->fresh()->canReconcileSubmission())->toBeTrue()
        ->and($job->fresh()->canRetrySubmission())->toBeFalse();
});

test('sync during an in-flight submission does not overwrite state with SYNC_ERROR', function () {
    $job = sjMakeJob($this->admin, [
        'status' => 'queued',
        'submission_status' => AnalysisJob::SUBMISSION_SUBMITTING,
        'remote_status' => 'SUBMITTING',
        'last_submission_attempt_at' => now(),
    ]);
    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldNotReceive('getJob');
        $mock->shouldNotReceive('getJobByCorrelation');
    });

    $this->actingAs($this->admin)->post(route('analysis-jobs.sync', $job))
        ->assertSessionHasErrors('job');

    $fresh = $job->fresh();
    expect($fresh->remote_status)->toBe('SUBMITTING')
        ->and($fresh->submissionStatus())->toBe('SUBMITTING')
        ->and($fresh->last_sync_attempt_at)->not->toBeNull();
});

test('sync with unknown outcome and unavailable AI service preserves SUBMISSION_UNKNOWN', function () {
    $job = sjMakeJob($this->admin, [
        'status' => 'processing',
        'submission_status' => AnalysisJob::SUBMISSION_UNKNOWN,
        'remote_status' => 'SUBMISSION_UNKNOWN',
    ]);
    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('getJobByCorrelation')->once()->andThrow(new AiServiceException('AI service unavailable', 503));
    });

    $this->actingAs($this->admin)->post(route('analysis-jobs.sync', $job))
        ->assertSessionHasErrors('job');

    $fresh = $job->fresh();
    expect($fresh->remote_status)->toBe('SUBMISSION_UNKNOWN')
        ->and($fresh->submissionStatus())->toBe('SUBMISSION_UNKNOWN')
        ->and($fresh->remote_status)->not->toBe('SYNC_ERROR');
});

test('sync reconciles a lost acknowledgement and resumes synchronization', function () {
    Queue::fake();
    $corr = (string) Str::uuid();
    $job = sjMakeJob($this->admin, [
        'status' => 'processing',
        'submission_status' => AnalysisJob::SUBMISSION_UNKNOWN,
        'remote_status' => 'SUBMISSION_UNKNOWN',
        'correlation_id' => $corr,
    ]);
    $this->mock(AiServiceClient::class, function ($mock) use ($corr) {
        $mock->shouldReceive('getJobByCorrelation')->once()->with($corr, $corr)
            ->andReturn(['job_id' => 'remote-sync-1', 'status' => 'processing', 'progress_percent' => 20]);
    });

    $this->actingAs($this->admin)->post(route('analysis-jobs.sync', $job))
        ->assertSessionHas('success');

    $fresh = $job->fresh();
    expect($fresh->remote_job_id)->toBe('remote-sync-1')
        ->and($fresh->submissionStatus())->toBe('SUBMITTED');
    Queue::assertPushed(ProcessAnalysisJob::class, fn ($queued) => $queued->analysisJobId === $job->id && $queued->correlationId === $corr);
});

test('reconcile action confirms absence and enables safe in-place retry', function () {
    Queue::fake();
    $job = sjMakeJob($this->admin, [
        'status' => 'processing',
        'submission_status' => AnalysisJob::SUBMISSION_UNKNOWN,
        'remote_status' => 'SUBMISSION_UNKNOWN',
        'failure_reason' => 'AI submission outcome unknown.',
    ]);
    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('getJobByCorrelation')->once()->andThrow(new AiServiceException('Job not found', 404));
    });

    $this->actingAs($this->admin)->post(route('analysis-jobs.reconcile', $job))
        ->assertSessionHasErrors('job');

    $fresh = $job->fresh();
    expect($fresh->submissionStatus())->toBe('FAILED')
        ->and($fresh->status)->toBe('failed')
        ->and($fresh->failure_reason)->toContain('outcome unknown')
        ->and($fresh->canRetrySubmission())->toBeTrue();
    Queue::assertNotPushed(ProcessAnalysisJob::class);
});

test('successful synchronization updates remote status and records last sync', function () {
    $job = sjMakeJob($this->admin, [
        'status' => 'processing',
        'remote_job_id' => 'remote-ok-1',
        'remote_status' => 'PROCESSING',
        'submission_status' => AnalysisJob::SUBMISSION_SUBMITTED,
    ]);
    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldReceive('getJob')->once()->andReturn(['status' => 'processing', 'progress_percent' => 40]);
    });

    $this->actingAs($this->admin)->post(route('analysis-jobs.sync', $job))
        ->assertSessionHas('success');

    $fresh = $job->fresh();
    expect($fresh->remote_status)->toBe('processing')
        ->and((int) $fresh->remote_progress)->toBe(40)
        ->and($fresh->last_sync_attempt_at)->not->toBeNull();
});

test('retry submission reuses the same local job and correlation and is not duplicable', function () {
    Queue::fake();
    $corr = (string) Str::uuid();
    $job = sjMakeJob($this->admin, [
        'status' => 'failed',
        'submission_status' => AnalysisJob::SUBMISSION_FAILED,
        'remote_status' => 'FAILED',
        'remote_job_id' => null,
        'failure_reason' => 'Invalid video',
        'failed_at' => now(),
        'correlation_id' => $corr,
    ]);
    $countBefore = AnalysisJob::count();

    $this->actingAs($this->admin)->post(route('analysis-jobs.retry-submission', $job))
        ->assertRedirect(route('analysis-jobs.show', $job));

    $fresh = $job->fresh();
    expect(AnalysisJob::count())->toBe($countBefore)
        ->and($fresh->status)->toBe('pending')
        ->and($fresh->submissionStatus())->toBe('QUEUED')
        ->and($fresh->failure_reason)->toBeNull()
        ->and($fresh->correlation_id)->toBe($corr);
    Queue::assertPushed(ProcessAnalysisJob::class, fn ($queued) => $queued->analysisJobId === $job->id && $queued->correlationId === $corr);

    // Concurrent second click: state no longer FAILED, policy blocks it.
    $this->actingAs($this->admin)->post(route('analysis-jobs.retry-submission', $fresh))
        ->assertForbidden();
    expect(AnalysisJob::count())->toBe($countBefore);
});

test('retry submission and reconcile enforce authorization', function () {
    $auditor = User::whereHas('roles', fn ($q) => $q->where('name', 'auditor'))->first();
    $reviewer = User::whereHas('roles', fn ($q) => $q->where('name', 'reviewer'))->first();
    $failed = sjMakeJob($this->admin, [
        'status' => 'failed',
        'submission_status' => AnalysisJob::SUBMISSION_FAILED,
        'remote_status' => 'FAILED',
    ]);
    $unknown = sjMakeJob($this->admin, [
        'status' => 'processing',
        'submission_status' => AnalysisJob::SUBMISSION_UNKNOWN,
        'remote_status' => 'SUBMISSION_UNKNOWN',
    ]);

    $this->actingAs($auditor)->post(route('analysis-jobs.retry-submission', $failed))->assertForbidden();
    $this->actingAs($reviewer)->post(route('analysis-jobs.reconcile', $unknown))->assertForbidden();
});

test('job detail shows submission state and only safe actions', function () {
    $unknown = sjMakeJob($this->admin, [
        'status' => 'processing',
        'submission_status' => AnalysisJob::SUBMISSION_UNKNOWN,
        'remote_status' => 'SUBMISSION_UNKNOWN',
        'failure_reason' => 'AI submission outcome unknown.',
    ]);
    $this->actingAs($this->admin)->get(route('analysis-jobs.show', $unknown))
        ->assertOk()
        ->assertSee('SUBMISSION_UNKNOWN')
        ->assertSee('Reconcile Remote Job')
        ->assertDontSee('Retry Submission');

    $failed = sjMakeJob($this->admin, [
        'status' => 'failed',
        'submission_status' => AnalysisJob::SUBMISSION_FAILED,
        'remote_status' => 'FAILED',
        'failure_reason' => 'Invalid video',
        'failed_at' => now(),
    ]);
    $this->actingAs($this->admin)->get(route('analysis-jobs.show', $failed))
        ->assertOk()
        ->assertSee('FAILED')
        ->assertSee('Retry Submission')
        ->assertDontSee('Reconcile Remote Job');
});

test('existing completed jobs remain compatible and untouched', function () {
    $job = sjMakeJob($this->admin, [
        'status' => 'completed',
        'remote_job_id' => 'remote-legacy-1',
        'remote_status' => 'completed',
        'submission_status' => null,
    ]);
    expect($job->fresh()->submissionStatus())->toBe('SUBMITTED');

    $this->mock(AiServiceClient::class, function ($mock) {
        $mock->shouldNotReceive('createRecordedJob');
        $mock->shouldNotReceive('getJob');
        $mock->shouldNotReceive('getJobByCorrelation');
    });

    (new ProcessAnalysisJob($job->id, $job->correlation_id))->handle(app(AiServiceClient::class));

    expect($job->fresh()->status)->toBe('completed')
        ->and($job->fresh()->remote_job_id)->toBe('remote-legacy-1');
});
